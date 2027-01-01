<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AppointmentStatus;
use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\CancellationPolicy;
use App\Models\ClinicBranch;
use App\Models\ClinicSetting;
use App\Models\Device;
use App\Models\Discount;
use App\Models\DoctorProfile;
use App\Models\Patient;
use App\Models\PatientInsurance;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\Booking\AppointmentCancellationService;
use App\Services\Booking\AppointmentStateMachine;
use App\Services\Booking\BookingDomainException;
use App\Services\Booking\BookingLockHelper;
use App\Services\Booking\OnlineDiscountCalculator;
use App\Services\Booking\SlotAvailability;
use App\Support\BookingCode;
use App\Support\ClinicSettings;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Appointments for the TABAN admin panel.
 *
 * Phase 2 additions: create() / store() — the manual "New Appointment" flow
 * behind the "+ ثبت نوبت جدید" button (admin.appointments.create / .store).
 * All Phase 1 methods (index, show, confirmCall, updateStatus, cancel) are kept
 * intact with identical behaviour.
 *
 * Queue page contract:
 *
 * Variable contract expected by resources/views/admin/pages/appointments/index.blade.php:
 *   $appointments (LengthAwarePaginator withQueryString), $categories (id, name),
 *   $branches (id, name)
 * plus the shared layout variables ($activeBranch, $awaitingCallCount).
 *
 * filters supported on index:
 *   ?status=pending|awaiting_call|confirmed|checked_in|in_progress|completed|cancelled|no_show
 *   ?category_id=..&branch_id=..
 *   ?q=...            (booking code, referral tracking code, patient name/phone/national code/patient code)
 *   ?date_from=YYYY-MM-DD&date_to=YYYY-MM-DD
 *   ?awaiting_call=1  or  ?filter=awaiting_call   (shortcut for the phone-call queue)
 */
class AppointmentController extends Controller
{
    use InteractsWithAdminPanel;

    /** Booking source labels (exact values of appointments.booking_source enum). */
    private const BOOKING_SOURCES = ['staff', 'phone', 'website', 'api'];

    /** Initial statuses allowed when staff create an appointment manually. */
    private const INITIAL_STATUSES = ['confirmed', 'pending', 'awaiting_call'];

    public function __construct(
        private readonly SlotAvailability $slotAvailability,
        private readonly OnlineDiscountCalculator $discounts,
        private readonly BookingLockHelper $locks,
        private readonly AppointmentCancellationService $cancellations,
    ) {
    }

    /**
     * GET /admin/appointments/create — "+ ثبت نوبت جدید" form.
     *
     * Expected view variables:
     *   $patientCandidates (patients matching ?q=), $selectedPatient, $patientInsurances,
     *   $branches, $services, $doctors, $devices, $bookingSources, $initialStatuses,
     *   $policies, plus the shared admin layout variables.
     */
    public function create(Request $request): View|\Illuminate\Http\Response
    {
        $search = trim((string) $request->query('q', ''));
        $searchTerms = $this->searchTerms($search);

        $patientQuery = Patient::query();

        if ($searchTerms !== []) {
            foreach ($searchTerms as $term) {
                $like = '%' . $term . '%';

                $patientQuery->where(function (Builder $q) use ($like): void {
                    $q->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('national_code', 'like', $like)
                        ->orWhere('patient_code', 'like', $like);
                });
            }
        }

        $patientCandidates = (clone $patientQuery)
            ->orderByDesc('id')
            ->limit(30)
            ->get(['id', 'patient_code', 'first_name', 'last_name', 'phone', 'national_code']);

        $selectedPatientId = $this->positiveIntOrNull($request->query('patient_id')) ?? $this->positiveIntOrNull(old('patient_id'));
        $selectedPatient = $selectedPatientId !== null ? Patient::query()->find($selectedPatientId) : null;

        if ($selectedPatient !== null && ! $patientCandidates->contains('id', $selectedPatient->id)) {
            $patientCandidates = $patientCandidates->prepend($selectedPatient);
        }

        $patientInsurances = collect();

        if ($selectedPatient !== null) {
            $patientInsurances = PatientInsurance::query()
                ->where('patient_id', $selectedPatient->id)
                ->with('insurance_company')
                ->orderByDesc('is_primary')
                ->orderByDesc('id')
                ->get();
        }

        $onlineDiscountPercent = ClinicSetting::query()
            ->where('key', 'online_booking_discount_percent')
            ->value('value');
        $depositOnly = ClinicSettings::isDepositOnly();

        $view = view('admin.pages.appointments.create', array_merge([
            'search' => $search,
            'patientCandidates' => $patientCandidates,
            'selectedPatient' => $selectedPatient,
            'patientInsurances' => $patientInsurances,
            'branches' => ClinicBranch::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'address']),
            'services' => Service::query()
                ->where('is_active', true)
                ->with('service_category')
                ->orderBy('name')
                ->get(['id', 'service_category_id', 'code', 'name', 'duration_minutes', 'price', 'deposit_amount', 'requires_phone_call', 'requires_referral', 'capacity_per_slot']),
            'doctors' => DoctorProfile::query()
                ->where('is_bookable', true)
                ->with('staff_user:id,name')
                ->orderBy('id')
                ->get(['id', 'staff_user_id', 'specialty']),
            'devices' => Device::query()->where('is_active', true)->orderBy('name')->get(['id', 'clinic_branch_id', 'name', 'type', 'capacity_per_slot']),
            'policies' => CancellationPolicy::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'free_cancellation_before_hours']),
            'bookingSources' => [
                'staff' => 'پذیرش (ثبت حضوری/دستی)',
                'phone' => 'تماس تلفنی',
                'website' => 'وب‌سایت (رزرو آنلاین)',
                'api' => 'سرویس بیرونی (API)',
            ],
            'initialStatuses' => [
                'confirmed' => 'تأیید شده (پیش‌فرض)',
                'pending' => 'در انتظار ثبت / پرداخت',
                'awaiting_call' => 'در انتظار تماس پذیرش',
            ],
            'defaultOnlineDiscountPercent' => $depositOnly
                ? 0.0
                : (($onlineDiscountPercent !== null && is_numeric($onlineDiscountPercent)) ? (float) $onlineDiscountPercent : 20.0),
            'depositOnly' => $depositOnly,
            'emergencySlotsPerDay' => ClinicSettings::emergencySlotsPerDay(),
        ], $this->adminLayoutData()));

        // Pre-fill from query params ("+ ثبت نوبت برای این بیمار" button on the patient
        // page and free calendar cells both link here with branch/date/time/resource
        // query params). create.blade.php reads old(), so the resolved prefill is
        // flashed for this single render and then removed again so it can never leak
        // into a later form. Values already present in old() (a validation redirect)
        // always win over the query string.
        $prefill = $this->createPrefill($request);

        if ($prefill === []) {
            return $view;
        }

        $session = $request->session();
        $existingOld = $session->getOldInput();
        $session->flashInput(array_merge($prefill, is_array($existingOld) ? $existingOld : []));

        $html = $view->render();

        $session->forget('_old_input');

        return response()->make($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Resolves the pre-fill query params accepted by create():
     *   patient_id, clinic_branch_id, service_id, doctor_profile_id, device_id,
     *   booking_date (YYYY-MM-DD), booking_date_jalali (1405/10/11), start_time (HH:MM)
     * Only values that exist and are active are kept, so a stale link can never
     * select a deleted branch/service/device or an unknown patient.
     *
     * @return array<string, string>
     */
    private function createPrefill(Request $request): array
    {
        $prefill = [];

        $patientId = $this->positiveIntOrNull(PersianDigits::toLatin(trim((string) $request->query('patient_id', ''))));

        if ($patientId !== null && Patient::query()->whereKey($patientId)->exists()) {
            $prefill['patient_id'] = (string) $patientId;
        }

        $branchId = $this->positiveIntOrNull(PersianDigits::toLatin(trim((string) $request->query('clinic_branch_id', ''))));

        if ($branchId !== null && ClinicBranch::query()->where('is_active', true)->whereKey($branchId)->exists()) {
            $prefill['clinic_branch_id'] = (string) $branchId;
        }

        $serviceId = $this->positiveIntOrNull(PersianDigits::toLatin(trim((string) $request->query('service_id', ''))));

        if ($serviceId !== null && Service::query()->whereNull('deleted_at')->where('is_active', true)->whereKey($serviceId)->exists()) {
            $prefill['service_id'] = (string) $serviceId;
        }

        $doctorId = $this->positiveIntOrNull(PersianDigits::toLatin(trim((string) $request->query('doctor_profile_id', ''))));

        if ($doctorId !== null && DoctorProfile::query()->where('is_bookable', true)->whereKey($doctorId)->exists()) {
            $prefill['doctor_profile_id'] = (string) $doctorId;
        }

        $deviceId = $this->positiveIntOrNull(PersianDigits::toLatin(trim((string) $request->query('device_id', ''))));

        if ($deviceId !== null && Device::query()->where('is_active', true)->whereKey($deviceId)->exists()) {
            $prefill['device_id'] = (string) $deviceId;
        }

        $rawBookingDate = trim(PersianDigits::toLatin((string) $request->query('booking_date', '')));
        $rawBookingDateJalali = trim(PersianDigits::toLatin((string) $request->query('booking_date_jalali', '')));

        $resolvedDate = null;

        if ($rawBookingDate !== '') {
            $resolvedDate = JalaliDate::parseInput($rawBookingDate);
        }

        if ($resolvedDate === null && $rawBookingDateJalali !== '') {
            $resolvedDate = JalaliDate::parseInput($rawBookingDateJalali);
        }

        if ($resolvedDate !== null) {
            $prefill['booking_date'] = $resolvedDate->toDateString();
            $prefill['booking_date_jalali'] = ($rawBookingDateJalali !== '' && JalaliDate::looksLikeJalali($rawBookingDateJalali))
                ? $rawBookingDateJalali
                : JalaliDate::toJalaliString($resolvedDate, 'Y/m/d');
        }

        $rawStartTime = trim(PersianDigits::toLatin((string) $request->query('start_time', '')));

        if ($rawStartTime !== '' && preg_match('/^(\d{1,2}):(\d{2})/', $rawStartTime, $matches) === 1) {
            $hour = (int) $matches[1];
            $minute = (int) $matches[2];

            if ($hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59) {
                $prefill['start_time'] = sprintf('%02d:%02d', $hour, $minute);
            }
        }

        return $prefill;
    }

    /**
     * POST /admin/appointments — manual appointment creation (reception / phone).
     *
     * - slot conflicts checked inside DB::transaction with lockForUpdate, using
     *   the SAME SlotAvailability engine as the patient online booking flow
     * - the patient, service, device and doctor rows are locked first via
     *   BookingLockHelper in the canonical order (patient -> service -> device ->
     *   doctor -> appointment) so concurrent/double-clicked submissions serialize
     *   instead of racing — including two services sharing the same device_id
     * - hasPatientOverlap(): one patient can never hold two active overlapping
     *   appointments (across all branches and services)
     * - the date may be posted as Jalali (booking_date_jalali: 1405/10/11) or
     *   Gregorian (booking_date: 2027-01-01); both are accepted and normalised
     * - service_price_snapshot / discount_amount / final_price_snapshot / currency
     *   are computed server-side (online_booking discount only when the
     *   booking_source is "website"; phone/staff/api bookings get 0 discount)
     * - writes an appointment_status_histories row + an audit_logs row
     */
    public function store(Request $request): RedirectResponse
    {
        $nullableInt = static function (mixed $value): ?string {
            $normalized = PersianDigits::toLatin(trim((string) $value));

            return $normalized === '' ? null : $normalized;
        };

        // Date input: the Jalali picker writes the visible Jalali date into
        // booking_date_jalali and the synced Gregorian YYYY-MM-DD into the hidden
        // booking_date. Either field may arrive alone, and a Jalali value typed
        // straight into booking_date is accepted too.
        $rawJalaliDate = trim(PersianDigits::toLatin(trim((string) $request->input('booking_date_jalali', ''))));
        $rawBookingDate = trim(PersianDigits::toLatin(trim((string) $request->input('booking_date', ''))));

        $resolvedBookingDate = null;

        if ($rawJalaliDate !== '' && JalaliDate::looksLikeJalali($rawJalaliDate)) {
            $resolvedBookingDate = JalaliDate::parseInput($rawJalaliDate)?->toDateString();
        }

        if ($resolvedBookingDate === null && $rawBookingDate !== '') {
            $resolvedBookingDate = JalaliDate::parseInput($rawBookingDate)?->toDateString();
        }

        if ($resolvedBookingDate === null && $rawJalaliDate !== '') {
            throw ValidationException::withMessages([
                'booking_date' => 'تاریخ نوبت شمسی معتبر نیست؛ لطفاً از تقویم انتخاب کنید یا به شکل ۱۴۰۵/۱۰/۱۱ بنویسید.',
                'booking_date_jalali' => 'تاریخ نوبت شمسی معتبر نیست؛ لطفاً از تقویم انتخاب کنید یا به شکل ۱۴۰۵/۱۰/۱۱ بنویسید.',
            ]);
        }

        $request->merge([
            'patient_id' => PersianDigits::toLatin(trim((string) $request->input('patient_id', ''))),
            'service_id' => PersianDigits::toLatin(trim((string) $request->input('service_id', ''))),
            'clinic_branch_id' => PersianDigits::toLatin(trim((string) $request->input('clinic_branch_id', ''))),
            'doctor_profile_id' => $nullableInt($request->input('doctor_profile_id')),
            'device_id' => $nullableInt($request->input('device_id')),
            'patient_insurance_id' => $nullableInt($request->input('patient_insurance_id')),
            'cancellation_policy_id' => $nullableInt($request->input('cancellation_policy_id')),
            'booking_date' => $resolvedBookingDate,
            'booking_date_jalali' => $rawJalaliDate !== '' ? $rawJalaliDate : null,
            'start_time' => substr(PersianDigits::toLatin(trim((string) $request->input('start_time', ''))), 0, 5),
            'referral_tracking_code' => trim((string) $request->input('referral_tracking_code', '')) ?: null,
            'referring_doctor_name' => trim((string) $request->input('referring_doctor_name', '')) ?: null,
            'is_emergency_slot' => $request->boolean('is_emergency_slot') ? 1 : 0,
        ]);

        $validated = $request->validate([
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')->whereNull('deleted_at')],
            'service_id' => ['required', 'integer', Rule::exists('services', 'id')->whereNull('deleted_at')],
            'clinic_branch_id' => ['required', 'integer', Rule::exists('clinic_branches', 'id')],
            'doctor_profile_id' => ['nullable', 'integer', Rule::exists('doctor_profiles', 'id')],
            'device_id' => ['nullable', 'integer', Rule::exists('devices', 'id')->whereNull('deleted_at')],
            'patient_insurance_id' => ['nullable', 'integer'],
            'cancellation_policy_id' => ['nullable', 'integer', Rule::exists('cancellation_policies', 'id')],
            'booking_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'booking_source' => ['required', Rule::in(self::BOOKING_SOURCES)],
            'initial_status' => ['required', Rule::in(self::INITIAL_STATUSES)],
            'priority' => ['nullable', Rule::in(['normal', 'urgent', 'emergency'])],
            'is_emergency_slot' => ['nullable', 'boolean'],
            'referring_doctor_name' => ['nullable', 'string', 'max:190'],
            'referral_tracking_code' => ['nullable', 'string', 'max:64'],
            'patient_note' => ['nullable', 'string', 'max:1000'],
            'staff_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'patient_id.required' => 'بیمار را انتخاب کنید.',
            'patient_id.exists' => 'بیمار انتخاب‌شده در سامانه وجود ندارد.',
            'service_id.required' => 'خدمت تصویربرداری را انتخاب کنید.',
            'service_id.exists' => 'خدمت انتخاب‌شده معتبر نیست.',
            'clinic_branch_id.required' => 'شعبه را انتخاب کنید.',
            'clinic_branch_id.exists' => 'شعبه انتخاب‌شده معتبر نیست.',
            'doctor_profile_id.exists' => 'پزشک انتخاب‌شده معتبر نیست.',
            'device_id.exists' => 'دستگاه انتخاب‌شده معتبر نیست.',
            'cancellation_policy_id.exists' => 'قانون لغو انتخاب‌شده معتبر نیست.',
            'booking_date.required' => 'تاریخ نوبت را وارد کنید.',
            'booking_date.date_format' => 'تاریخ نوبت معتبر نیست؛ لطفاً از تقویم شمسی انتخاب کنید.',
            'start_time.required' => 'ساعت شروع نوبت را وارد کنید.',
            'start_time.date_format' => 'ساعت شروع باید به قالب HH:MM باشد.',
            'booking_source.required' => 'منبع ثبت نوبت را انتخاب کنید.',
            'booking_source.in' => 'منبع ثبت نوبت معتبر نیست.',
            'initial_status.required' => 'وضعیت اولیه نوبت را انتخاب کنید.',
            'initial_status.in' => 'وضعیت اولیه انتخاب‌شده معتبر نیست.',
            'priority.in' => 'اولویت انتخاب‌شده معتبر نیست.',
            'is_emergency_slot.boolean' => 'گزینه نوبت اورژانسی معتبر نیست.',
        ]);

        $service = Service::query()->whereNull('deleted_at')->whereKey($validated['service_id'])->first();

        if ($service === null || ! $service->is_active) {
            throw ValidationException::withMessages(['service_id' => 'خدمت انتخاب‌شده فعال نیست.']);
        }

        $branch = ClinicBranch::query()->whereKey($validated['clinic_branch_id'])->first();

        if ($branch === null || ! $branch->is_active) {
            throw ValidationException::withMessages(['clinic_branch_id' => 'شعبه انتخاب‌شده فعال نیست.']);
        }

        $patient = Patient::query()->whereKey($validated['patient_id'])->first();

        if ($patient === null) {
            throw ValidationException::withMessages(['patient_id' => 'بیمار انتخاب‌شده در سامانه وجود ندارد.']);
        }

        $insuranceId = isset($validated['patient_insurance_id']) && $validated['patient_insurance_id'] !== ''
            ? (int) $validated['patient_insurance_id']
            : null;

        if ($insuranceId !== null) {
            $ownsInsurance = PatientInsurance::query()
                ->where('patient_id', $patient->id)
                ->whereKey($insuranceId)
                ->exists();

            if (! $ownsInsurance) {
                throw ValidationException::withMessages(['patient_insurance_id' => 'بیمه انتخاب‌شده متعلق به این بیمار نیست.']);
            }

            // Real clinic rule: referral prescription is mandatory for insured
            // bookings. Reception may override it by writing the reason in the
            // internal staff_note (e.g. تصویر نسخه حضوری ارائه شد).
            $hasReferralCode = trim((string) ($validated['referral_tracking_code'] ?? '')) !== '';
            $hasStaffOverride = trim((string) ($validated['staff_note'] ?? '')) !== '';

            if (! $hasReferralCode && ! $hasStaffOverride) {
                throw ValidationException::withMessages([
                    'referral_tracking_code' => 'برای نوبت با بیمه، کد رهگیری نسخهٔ الکترونیک یا ثبت توضیح در یادداشت داخلی پرسنل (ثبت استثنا توسط پذیرش) الزامی است.',
                ]);
            }
        }

        $doctorProfileId = isset($validated['doctor_profile_id']) && $validated['doctor_profile_id'] !== ''
            ? (int) $validated['doctor_profile_id']
            : null;

        $deviceId = isset($validated['device_id']) && $validated['device_id'] !== ''
            ? (int) $validated['device_id']
            : null;

        try {
            $startsAt = Carbon::createFromFormat('Y-m-d H:i', $validated['booking_date'] . ' ' . $validated['start_time'], (string) config('app.timezone'));
        } catch (Throwable) {
            $startsAt = null;
        }

        if ($startsAt === null || $startsAt === false) {
            throw ValidationException::withMessages(['booking_date' => 'تاریخ یا ساعت نوبت معتبر نیست.']);
        }

        $startsAt = $startsAt->setSeconds(0);

        if ($startsAt->isPast()) {
            throw ValidationException::withMessages(['booking_date' => 'زمان نوبت نمی‌تواند در گذشته باشد.']);
        }

        // D-06: ends_at is (re)computed INSIDE the transaction from the freshly
        // locked Service row — never from the pre-lock object above.
        $bookingSource = (string) $validated['booking_source'];
        $initialStatus = (string) $validated['initial_status'];
        $priority = (string) ($validated['priority'] ?? 'normal');
        // Resolve the device: an explicitly chosen device must be active; when the
        // reception leaves it empty we fall back to the service's default device in
        // the branch (same as the patient online flow) so device capacity can never
        // be silently bypassed by a device-less booking.
        $device = null;

        if ($deviceId !== null) {
            $device = Device::query()->where('is_active', true)->whereKey($deviceId)->first();

            if ($device === null) {
                throw ValidationException::withMessages(['device_id' => 'دستگاه انتخاب‌شده فعال نیست.']);
            }
        } else {
            $device = $this->slotAvailability->defaultDeviceFor($service, $branch);
        }

        $policyId = isset($validated['cancellation_policy_id']) && $validated['cancellation_policy_id'] !== ''
            ? (int) $validated['cancellation_policy_id']
            : null;

        if ($policyId === null) {
            $policyId = CancellationPolicy::query()->where('is_active', true)->orderBy('id')->value('id');
        }

        $staffId = auth('staff')->id();

        try {
            $appointment = DB::transaction(function () use (
                $request,
                $patient,
                $service,
                $branch,
                $device,
                $doctorProfileId,
                $insuranceId,
                $policyId,
                $startsAt,
                $bookingSource,
                $initialStatus,
                $priority,
                $validated,
                $staffId
            ): Appointment {
                // -----------------------------------------------------------------
                // Race-condition guard (BUG 2): canonical lock order shared by every
                // booking/reschedule/cancel flow -> patient -> service -> device ->
                // doctor -> appointments. Locking the device row too closes the race
                // where two services share the same device_id.
                // -----------------------------------------------------------------
                // D-05/D-06/D-07: lockResources() returns the fresh locked models and
                // throws BookingDomainException if a resource vanished or is inactive.
                $lockedResources = $this->locks->lockResources(
                    (int) $patient->id,
                    (int) $service->id,
                    $device?->id,
                    $doctorProfileId,
                    true
                );

                /** @var \App\Models\Patient $lockedPatient */
                $lockedPatient = $lockedResources['patient'] ?? $patient;
                /** @var \App\Models\Service $lockedService */
                $lockedService = $lockedResources['service'];
                $lockedDevice = $device?->id !== null ? ($lockedResources['devices'][$device->id] ?? null) : null;

                if (! $lockedService->is_active) {
                    throw ValidationException::withMessages(['service_id' => 'خدمت انتخاب‌شده فعال نیست.']);
                }

                if ($device !== null && $lockedDevice === null) {
                    throw ValidationException::withMessages(['device_id' => 'دستگاه انتخاب‌شده فعال نیست.']);
                }

                // D-06: recompute duration/ends_at from the freshly locked Service.
                $endsAt = $startsAt->copy()->addMinutes(max(5, (int) $lockedService->duration_minutes));

                // A single patient can never hold two active overlapping appointments
                // (across ALL branches and ALL services).
                $patientBusy = $this->slotAvailability->hasPatientOverlap($lockedPatient->id, $startsAt, $endsAt, [
                    'lock' => true,
                ]);

                if ($patientBusy) {
                    throw ValidationException::withMessages([
                        'booking_date' => 'این بیمار در همین بازه زمانی از قبل یک نوبت فعال دارد و امکان ثبت هم‌زمان نوبت دوم وجود ندارد.',
                    ]);
                }

                // Lock overlapping active rows (same engine as patient online booking).
                $free = $this->slotAvailability->isSlotFree($startsAt, $endsAt, [
                    'branch_id' => $branch->id,
                    'service_id' => $lockedService->id,
                    'device_id' => $lockedDevice?->id,
                    'device_capacity' => (int) ($lockedDevice->capacity_per_slot ?? $lockedService->capacity_per_slot ?? 1),
                    'service_capacity' => (int) $lockedService->capacity_per_slot,
                    'buffer_before' => (int) $lockedService->buffer_before_minutes,
                    'buffer_after' => (int) $lockedService->buffer_after_minutes,
                    'doctor_profile_id' => $doctorProfileId,
                    'lock' => true,
                ]);

                if (! $free) {
                    throw ValidationException::withMessages([
                        'booking_date' => 'در این زمان نوبت هم‌پوشان برای دستگاه/پزشک/خدمت انتخاب‌شده وجود دارد؛ لطفاً زمان دیگری انتخاب کنید.',
                    ]);
                }

                // Pricing — server-side only. Phone / in-person (staff/api) get NO online discount.
                // In deposit_only mode the online payable amount is exactly the service deposit
                // (OnlineDiscountCalculator returns final = deposit_amount with no discount).
                $isOnlineSource = $bookingSource === 'website';
                $percent = 0.0;
                $discountAmount = 0.0;
                $rule = null;
                $finalOverride = null;

                if ($isOnlineSource) {
                    $pricing = $this->discounts->calculate($lockedService, $lockedPatient);
                    $percent = (float) $pricing['percent'];
                    $discountAmount = (float) $pricing['amount'];
                    $finalOverride = (float) $pricing['final'];
                    /** @var Discount|null $rule */
                    $rule = $pricing['rule'];
                }

                $base = max(0.0, (float) $lockedService->price);
                $final = $finalOverride !== null ? max(0.0, $finalOverride) : max(0.0, $base - $discountAmount);

                // requires_phone_call awareness: an online "confirmed" booking for such a service stays awaiting_call.
                $statusValue = $initialStatus;

                if ($lockedService->requires_phone_call && $statusValue === AppointmentStatus::CONFIRMED->value) {
                    $statusValue = AppointmentStatus::AWAITING_CALL->value;
                }

                $appointment = new Appointment();
                $appointment->booking_code = BookingCode::generate();
                $appointment->patient_id = $lockedPatient->id;
                $appointment->patient_insurance_id = $insuranceId;
                $appointment->service_id = $lockedService->id;
                $appointment->clinic_branch_id = $branch->id;
                $appointment->doctor_profile_id = $doctorProfileId;
                $appointment->device_id = $lockedDevice?->id;
                $appointment->cancellation_policy_id = $policyId;
                $appointment->starts_at = $startsAt;
                $appointment->ends_at = $endsAt;
                $isEmergency = (bool) ($validated['is_emergency_slot'] ?? false);

                if ($isEmergency) {
                    // Reception emergency slots are always prioritized as «فوری».
                    $priority = 'urgent';
                }

                $appointment->status = AppointmentStatus::from($statusValue);
                $appointment->priority = $priority;
                $appointment->is_emergency_slot = $isEmergency;
                $appointment->booking_source = $bookingSource;
                $appointment->phone_call_completed = false;
                $appointment->service_price_snapshot = $base;
                $appointment->discount_percent = $percent;
                $appointment->discount_amount = $discountAmount;
                $appointment->discount_source = $discountAmount > 0 ? 'online_booking' : null;
                $appointment->insurance_share_amount = 0.0;
                $appointment->final_price_snapshot = $final;
                $appointment->currency = 'IRR';
                $appointment->deposit_snapshot = (float) $lockedService->deposit_amount;
                $appointment->patient_note = $validated['patient_note'] ?? null;
                $appointment->staff_note = $validated['staff_note'] ?? null;
                $appointment->referral_tracking_code = $validated['referral_tracking_code'] ?? null;
                $appointment->referring_doctor_name = $validated['referring_doctor_name'] ?? null;
                $appointment->confirmed_at = $statusValue === AppointmentStatus::CONFIRMED->value ? now() : null;
                $appointment->hold_expires_at = null; // manual appointments never auto-expire
                $appointment->save();

                if ($rule !== null && $discountAmount > 0) {
                    $this->discounts->record($rule, $appointment, $lockedPatient);
                }

                AppointmentStatusHistory::query()->create([
                    'appointment_id' => $appointment->id,
                    'old_status' => null,
                    'new_status' => $statusValue,
                    'changed_by_staff_user_id' => $staffId,
                    'note' => 'ثبت نوبت دستی توسط پذیرش (' . $bookingSource . ')',
                ]);

                $this->writeAuditLog(
                    $request,
                    'appointment.created',
                    $appointment,
                    $appointment->patient_id,
                    [],
                    [
                        'booking_code' => $appointment->booking_code,
                        'status' => $statusValue,
                        'service_id' => $appointment->service_id,
                        'clinic_branch_id' => $appointment->clinic_branch_id,
                        'doctor_profile_id' => $appointment->doctor_profile_id,
                        'device_id' => $appointment->device_id,
                        'starts_at' => $appointment->starts_at?->toDateTimeString(),
                        'ends_at' => $appointment->ends_at?->toDateTimeString(),
                        'booking_source' => $appointment->booking_source,
                        'priority' => $appointment->priority,
                        'is_emergency_slot' => (bool) $appointment->is_emergency_slot,
                        'service_price_snapshot' => (float) $appointment->service_price_snapshot,
                        'discount_amount' => (float) $appointment->discount_amount,
                        'final_price_snapshot' => (float) $appointment->final_price_snapshot,
                        'currency' => $appointment->currency,
                    ],
                );

                return $appointment;
            });

        } catch (BookingDomainException $exception) {
            throw ValidationException::withMessages([$exception->field() => $exception->getMessage()]);
        }

        $note = '';

        if ($service->requires_phone_call && $initialStatus === AppointmentStatus::CONFIRMED->value) {
            $note = ' چون این خدمت نیازمند تماس پذیرش است، وضعیت نوبت «در انتظار تماس پذیرش» ثبت شد.';
        }

        return redirect()
            ->route('admin.appointments.show', $appointment)
            ->with('success', 'نوبت جدید با کد ' . $appointment->booking_code . ' ثبت شد.' . $note);
    }

    public function index(Request $request): View
    {
        $statusValues = array_map(
            static fn (AppointmentStatus $case): string => $case->value,
            AppointmentStatus::cases()
        );

        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        if (! in_array($status, $statusValues, true)) {
            $status = '';
        }

        $categoryId = $this->positiveIntOrNull($request->query('category_id'));
        $branchId = $this->positiveIntOrNull($request->query('branch_id'));

        $awaitingCallOnly = $request->boolean('awaiting_call')
            || $request->query('filter') === 'awaiting_call';

        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        $query = Appointment::query()->with([
            'patient' => static fn ($q) => $q->withTrashed(),
            'service' => static fn ($q) => $q->withTrashed(),
            'doctor_profile.staff_user',
            'device' => static fn ($q) => $q->withTrashed(),
        ]);

        if ($awaitingCallOnly) {
            $query->where('status', AppointmentStatus::AWAITING_CALL->value);
        } elseif ($status !== '') {
            $query->where('status', $status);
        }

        if ($categoryId !== null) {
            $query->whereHas('service', static function (Builder $serviceQuery) use ($categoryId): void {
                $serviceQuery->where('service_category_id', $categoryId);
            });
        }

        if ($branchId !== null) {
            $query->where('clinic_branch_id', $branchId);
        }

        if ($dateFrom !== null) {
            $query->whereDate('starts_at', '>=', $dateFrom->toDateString());
        }

        if ($dateTo !== null) {
            $query->whereDate('starts_at', '<=', $dateTo->toDateString());
        }

        if ($search !== '') {
            $this->applySearch($query, $search);
        }

        $appointments = $query
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.pages.appointments.index', array_merge([
            'appointments' => $appointments,
            'categories' => ServiceCategory::query()->orderBy('name')->get(['id', 'name']),
            'branches' => ClinicBranch::query()->orderBy('name')->get(['id', 'name']),
        ], $this->adminLayoutData()));
    }

    public function show(Appointment $appointment): View
    {
        $appointment->load([
            'patient' => static fn ($q) => $q->withTrashed(),
            'service' => static fn ($q) => $q->withTrashed()->with('service_category'),
            'device' => static fn ($q) => $q->withTrashed(),
            'clinic_branch',
            'doctor_profile.staff_user',
            'staff_user',
            'payments' => static fn ($q) => $q->orderByDesc('id'),
            'appointment_status_histories' => static fn ($q) => $q->orderByDesc('id')->with('staff_user'),
        ]);

        return view('admin.pages.appointments.show', array_merge([
            'appointment' => $appointment,
            'statusLabels' => $this->statusLabels(),
            'rescheduleDoctors' => DoctorProfile::query()
                ->where('is_bookable', true)
                ->with('staff_user:id,name')
                ->orderBy('id')
                ->get(['id', 'staff_user_id', 'specialty']),
            'rescheduleDevices' => Device::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'clinic_branch_id', 'name', 'type']),
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/appointments/{appointment}/confirm-call
     * Marks the admission phone call as done and moves awaiting_call -> confirmed.
     */
    public function confirmCall(Request $request, Appointment $appointment): RedirectResponse
    {
        $status = $appointment->status;

        if (in_array($status, [
            AppointmentStatus::CANCELLED,
            AppointmentStatus::COMPLETED,
            AppointmentStatus::NO_SHOW,
        ], true)) {
            return back()->with('error', 'برای نوبت لغو‌شده، تکمیل‌شده یا غایب نمی‌توان تماس پذیرش ثبت کرد.');
        }

        if ($appointment->phone_call_completed) {
            return back()->with('warning', 'تماس پذیرش برای این نوبت قبلاً ثبت شده است.');
        }

        $note = mb_substr(trim((string) $request->input('note', '')), 0, 500);
        $confirmedStatus = false;

        DB::transaction(function () use ($appointment, $request, $note, &$confirmedStatus): void {
            $oldStatus = $appointment->status;
            $oldValues = [
                'phone_call_completed' => (bool) $appointment->phone_call_completed,
                'status' => $oldStatus->value,
            ];

            $appointment->phone_call_completed = true;
            $appointment->phone_call_completed_at = now();

            if ($oldStatus === AppointmentStatus::AWAITING_CALL) {
                $appointment->status = AppointmentStatus::CONFIRMED;
                $appointment->confirmed_at = $appointment->confirmed_at ?? now();
                $confirmedStatus = true;

                AppointmentStatusHistory::query()->create([
                    'appointment_id' => $appointment->id,
                    'old_status' => $oldStatus->value,
                    'new_status' => AppointmentStatus::CONFIRMED->value,
                    'changed_by_staff_user_id' => auth('staff')->id(),
                    'note' => $note !== ''
                        ? 'تماس پذیرش تأیید شد — ' . $note
                        : 'تماس پذیرش تأیید شد',
                ]);
            }

            $appointment->save();

            $this->writeAuditLog(
                $request,
                'appointment.phone_call_confirmed',
                $appointment,
                $appointment->patient_id,
                $oldValues,
                [
                    'phone_call_completed' => true,
                    'phone_call_completed_at' => $appointment->phone_call_completed_at?->toDateTimeString(),
                    'status' => $appointment->status->value,
                ],
            );
        });

        $message = $confirmedStatus
            ? 'تماس پذیرش ثبت شد و نوبت تأیید شد.'
            : 'تماس پذیرش ثبت شد.';

        return back()->with('success', $message);
    }

    /**
     * PATCH /admin/appointments/{appointment}/status
     * Changes the status according to AppointmentStateMachine and records the
     * appointment_status_histories row + audit log inside one transaction.
     *
     * Row locks are acquired in the canonical order (patient -> service ->
     * device -> doctor -> appointment) and the transition is re-validated on
     * the freshly locked row so a concurrent cancellation cannot be overwritten.
     * Transitioning to cancelled is delegated to AppointmentCancellationService
     * so pending payments are cancelled, the discount quota is freed, and the
     * history + audit rows are written atomically.
     */
    public function updateStatus(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'status' => [
                'required',
                'string',
                Rule::in(array_map(
                    static fn (AppointmentStatus $case): string => $case->value,
                    AppointmentStatus::cases()
                )),
            ],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'status.required' => 'وضعیت جدید نوبت را انتخاب کنید.',
            'status.in' => 'وضعیت انتخاب‌شده معتبر نیست.',
            'note.max' => 'یادداشت حداکثر می‌تواند ۵۰۰ کاراکتر باشد.',
        ]);

        $newStatus = AppointmentStatus::from((string) $validated['status']);
        $note = trim((string) ($validated['note'] ?? ''));
        $staffId = auth('staff')->id();

        $outcome = DB::transaction(function () use ($request, $appointment, $newStatus, $note, $staffId): array {
            /** @var Appointment|null $locked */
            $locked = $this->locks->lockForAppointment($appointment);

            if ($locked === null) {
                return ['result' => 'missing'];
            }

            $oldStatus = $locked->status instanceof \BackedEnum
                ? (string) $locked->status->value
                : (string) $locked->status;

            if ($oldStatus === $newStatus->value) {
                return ['result' => 'same'];
            }

            if (! AppointmentStateMachine::canTransition($oldStatus, $newStatus)) {
                return [
                    'result' => 'invalid',
                    'message' => AppointmentStateMachine::transitionErrorMessage($oldStatus, $newStatus),
                ];
            }

            if ($newStatus === AppointmentStatus::CANCELLED) {
                $reason = $note !== '' ? mb_substr($note, 0, 255) : ($locked->cancellation_reason ?: null);

                $cancelOutcome = $this->cancellations->cancel($locked, [
                    'staff_user_id' => $staffId ? (int) $staffId : null,
                    'reason' => $reason,
                    'note' => $note !== '' ? $note : null,
                    'audit_action' => 'appointment.cancelled',
                    'patient_id' => (int) $locked->patient_id,
                    'ip_address' => $request->ip(),
                    'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                ]);

                if (! ($cancelOutcome['cancelled'] ?? false)) {
                    return [
                        'result' => 'invalid',
                        'message' => (string) ($cancelOutcome['message'] ?? 'امکان لغو این نوبت وجود ندارد.'),
                    ];
                }

                return ['result' => 'ok'];
            }

            $locked->status = $newStatus;

            if ($newStatus === AppointmentStatus::CONFIRMED && $locked->confirmed_at === null) {
                $locked->confirmed_at = now();
            }

            if ($newStatus === AppointmentStatus::CHECKED_IN && $locked->checked_in_at === null) {
                $locked->checked_in_at = now();
            }

            if ($newStatus === AppointmentStatus::COMPLETED && $locked->completed_at === null) {
                $locked->completed_at = now();
            }

            $locked->save();

            AppointmentStatusHistory::query()->create([
                'appointment_id' => $locked->id,
                'old_status' => $oldStatus,
                'new_status' => $newStatus->value,
                'changed_by_staff_user_id' => $staffId,
                'note' => $note !== '' ? $note : null,
            ]);

            $this->writeAuditLog(
                $request,
                'appointment.status_changed',
                $locked,
                (int) $locked->patient_id,
                ['status' => $oldStatus],
                ['status' => $newStatus->value, 'note' => $note !== '' ? $note : null],
            );

            return ['result' => 'ok'];
        });

        if ($outcome['result'] === 'missing') {
            return back()->with('error', 'این نوبت پیدا نشد؛ صفحه را دوباره باز کنید.');
        }

        if ($outcome['result'] === 'same') {
            return back()->with('warning', 'وضعیت این نوبت از قبل همین بوده است.');
        }

        if ($outcome['result'] === 'invalid') {
            return back()->with('error', (string) ($outcome['message'] ?? 'این تغییر وضعیت مجاز نیست.'));
        }

        $label = $this->statusLabels()[$newStatus->value] ?? $newStatus->value;

        return back()->with('success', 'وضعیت نوبت به «' . $label . '» تغییر کرد.');
    }

    /**
     * PATCH /admin/appointments/{appointment}/cancel
     * Cancels the appointment with a required reason through the central
     * AppointmentCancellationService (locks, pending payments cancelled,
     * discount quota freed, history + audit written atomically).
     */
    public function cancel(Request $request, Appointment $appointment): RedirectResponse
    {
        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'min:3', 'max:255'],
        ], [
            'cancellation_reason.required' => 'دلیل لغو نوبت را بنویسید.',
            'cancellation_reason.min' => 'دلیل لغو باید حداقل ۳ کاراکتر باشد.',
            'cancellation_reason.max' => 'دلیل لغو حداکثر ۲۵۵ کاراکتر است.',
        ]);

        $reason = trim((string) $validated['cancellation_reason']);
        $staffId = auth('staff')->id();

        $outcome = DB::transaction(function () use ($request, $appointment, $reason, $staffId): array {
            return $this->cancellations->cancel($appointment, [
                'staff_user_id' => $staffId ? (int) $staffId : null,
                'reason' => $reason,
                'note' => $reason,
                'audit_action' => 'appointment.cancelled',
                'patient_id' => (int) $appointment->patient_id,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            ]);
        });

        if ($outcome['already_cancelled'] ?? false) {
            return back()->with('warning', 'این نوبت از قبل لغو شده است.');
        }

        if (! ($outcome['cancelled'] ?? false)) {
            return back()->with('error', (string) ($outcome['message'] ?? 'امکان لغو این نوبت وجود ندارد.'));
        }

        return back()->with('success', 'نوبت لغو شد و دلیل آن ثبت گردید.');
    }

    /**
     * GET /admin/appointments/{appointment}/slip — standalone printable appointment slip.
     *
     * Loads everything the reception slip needs (patient, service + prep instructions,
     * branch address/phone, doctor, device, insurance, form answers) and renders
     * resources/views/admin/pages/appointments/slip.blade.php (A4 RTL, @media print).
     */
    public function slip(Appointment $appointment): View
    {
        $appointment->load([
            'patient' => static fn ($q) => $q->withTrashed(),
            'service' => static fn ($q) => $q->withTrashed()->with('service_category'),
            'device' => static fn ($q) => $q->withTrashed(),
            'clinic_branch',
            'doctor_profile.staff_user',
            'patient_insurance.insurance_company',
            'appointment_form_answers.form_question',
        ]);

        $service = $appointment->service;
        $rawPrep = trim((string) ($service->prep_instructions ?? ''));
        $prepItems = [];

        if ($rawPrep !== '') {
            $lines = preg_split('/\r\n|\r|\n/', $rawPrep) ?: [];
            $prepItems = array_values(array_filter(array_map('trim', $lines), static fn (string $line): bool => $line !== ''));
        }

        if ($prepItems === []) {
            $prepItems = [
                'لطفاً ۱۵ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.',
                'کارت ملی و در صورت وجود، برگه نسخه / ارجاع پزشک را همراه داشته باشید.',
                'لباس بدون فلز (زیپ، دکمه فلزی یا آینه) بپوشید؛ جواهرات و ساعت را در خانه بگذارید.',
                'اگر سابقه جراحی، پروتز یا پیچ فلزی دارید، حتماً به تکنسین اطلاع دهید.',
                'داروهای جاری خود را طبق معمول مصرف کنید و در صورت نیاز به ناشتایی با پذیرش هماهنگ کنید.',
            ];
        }

        $clinicName = ClinicSetting::query()->where('key', 'clinic_name')->value('value');
        $clinicName = is_string($clinicName) && trim($clinicName) !== ''
            ? trim($clinicName)
            : 'مرکز تصویربرداری پزشکی تابان';

        return view('admin.pages.appointments.slip', [
            'appointment' => $appointment,
            'prepItems' => $prepItems,
            'clinicName' => $clinicName,
            'statusLabels' => $this->statusLabels(),
        ]);
    }

    /**
     * PATCH /admin/appointments/{appointment}/reschedule
     * Moves an active appointment to a new date/time (Jalali or Gregorian date input).
     *
     * - keeps the appointment's original duration (starts_at → ends_at span)
     * - re-runs the shared SlotAvailability engine for BOTH resource overlap
     *   (branch/service/device/doctor capacity + buffers) and patient overlap,
     *   excluding the appointment itself via ignore_id
     * - runs inside DB::transaction with the canonical lock order shared by
     *   store() and the patient booking controller (via BookingLockHelper):
     *   patient -> service -> device(s) -> doctor_profile(s) -> appointment (FOR UPDATE)
     * - the appointment's status is re-checked on the freshly locked row so a
     *   concurrent cancellation can never be overwritten by a reschedule
     * - records an appointment_status_histories note + an audit_logs row
     */
    public function reschedule(Request $request, Appointment $appointment): RedirectResponse
    {
        $currentStatus = $appointment->status instanceof \BackedEnum
            ? (string) $appointment->status->value
            : (string) $appointment->status;

        if (in_array($currentStatus, [
            AppointmentStatus::CANCELLED->value,
            AppointmentStatus::COMPLETED->value,
            AppointmentStatus::NO_SHOW->value,
        ], true)) {
            return back()->with('error', 'نوبت لغو‌شده، تکمیل‌شده یا غایب را نمی‌توان جابه‌جا کرد.');
        }

        $rawJalaliDate = trim(PersianDigits::toLatin(trim((string) $request->input('booking_date_jalali', ''))));
        $rawBookingDate = trim(PersianDigits::toLatin(trim((string) $request->input('booking_date', ''))));

        $resolvedBookingDate = null;

        if ($rawJalaliDate !== '' && JalaliDate::looksLikeJalali($rawJalaliDate)) {
            $resolvedBookingDate = JalaliDate::parseInput($rawJalaliDate)?->toDateString();
        }

        if ($resolvedBookingDate === null && $rawBookingDate !== '') {
            $resolvedBookingDate = JalaliDate::parseInput($rawBookingDate)?->toDateString();
        }

        if ($resolvedBookingDate === null && $rawJalaliDate !== '') {
            throw ValidationException::withMessages([
                'booking_date' => 'تاریخ نوبت شمسی معتبر نیست؛ لطفاً از تقویم انتخاب کنید یا به شکل ۱۴۰۵/۱۰/۱۱ بنویسید.',
                'booking_date_jalali' => 'تاریخ نوبت شمسی معتبر نیست؛ لطفاً از تقویم انتخاب کنید یا به شکل ۱۴۰۵/۱۰/۱۱ بنویسید.',
            ]);
        }

        $rawDoctor = PersianDigits::toLatin(trim((string) $request->input('doctor_profile_id', '')));
        $rawDevice = PersianDigits::toLatin(trim((string) $request->input('device_id', '')));
        $rawTimeInput = PersianDigits::toLatin(trim((string) $request->input('start_time', '')));

        if (preg_match('/^(\d{1,2}):(\d{2})/', $rawTimeInput, $timeMatches) === 1) {
            $rawTimeInput = sprintf('%02d:%02d', (int) $timeMatches[1], (int) $timeMatches[2]);
        }

        $request->merge([
            'booking_date' => $resolvedBookingDate,
            'start_time' => $rawTimeInput,
            'doctor_profile_id' => $rawDoctor === '' ? null : $rawDoctor,
            'device_id' => $rawDevice === '' ? null : $rawDevice,
        ]);

        $validated = $request->validate([
            'booking_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'doctor_profile_id' => ['nullable', 'integer', Rule::exists('doctor_profiles', 'id')],
            'device_id' => ['nullable', 'integer', Rule::exists('devices', 'id')->whereNull('deleted_at')],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'booking_date.required' => 'تاریخ جدید نوبت را وارد کنید.',
            'booking_date.date_format' => 'تاریخ جدید نوبت معتبر نیست؛ لطفاً از تقویم شمسی انتخاب کنید.',
            'start_time.required' => 'ساعت شروع جدید نوبت را وارد کنید.',
            'start_time.date_format' => 'ساعت شروع باید به قالب HH:MM باشد.',
            'doctor_profile_id.exists' => 'پزشک انتخاب‌شده معتبر نیست.',
            'device_id.exists' => 'دستگاه انتخاب‌شده معتبر نیست.',
            'reason.max' => 'دلیل جابه‌جایی حداکثر می‌تواند ۵۰۰ کاراکتر باشد.',
        ]);

        try {
            $newStartsAt = Carbon::createFromFormat('Y-m-d H:i', $validated['booking_date'] . ' ' . $validated['start_time'], (string) config('app.timezone'));
        } catch (Throwable) {
            $newStartsAt = null;
        }

        if ($newStartsAt === null || $newStartsAt === false) {
            throw ValidationException::withMessages(['booking_date' => 'تاریخ یا ساعت جدید نوبت معتبر نیست.']);
        }

        $newStartsAt = $newStartsAt->setSeconds(0);

        if ($newStartsAt->isPast()) {
            throw ValidationException::withMessages(['booking_date' => 'زمان جدید نوبت نمی‌تواند در گذشته باشد.']);
        }

        $newDeviceId = isset($validated['device_id']) && $validated['device_id'] !== null && $validated['device_id'] !== ''
            ? (int) $validated['device_id']
            : null;
        $newDoctorId = isset($validated['doctor_profile_id']) && $validated['doctor_profile_id'] !== null && $validated['doctor_profile_id'] !== ''
            ? (int) $validated['doctor_profile_id']
            : null;
        $reason = trim((string) ($validated['reason'] ?? ''));

        $oldStartsAt = $appointment->starts_at?->copy();
        $oldEndsAt = $appointment->ends_at?->copy();
        $oldDeviceId = $appointment->device_id;
        $oldDoctorId = $appointment->doctor_profile_id;

        $durationMinutes = 0;

        if ($oldStartsAt !== null && $oldEndsAt !== null && $oldEndsAt->gt($oldStartsAt)) {
            $durationMinutes = (int) $oldStartsAt->diffInMinutes($oldEndsAt);
        }

        try {
            DB::transaction(function () use (
                $request,
                $appointment,
                $newStartsAt,
                $durationMinutes,
                $newDeviceId,
                $newDoctorId,
                $reason,
                $oldStartsAt,
                $oldEndsAt,
                $oldDeviceId,
                $oldDoctorId
            ): void {
                // Canonical lock order shared by EVERY booking flow:
                // patient -> service -> device(s) -> doctor_profile(s) -> appointment.
                // (The old appointment->patient->service order could deadlock with
                // store()/online booking; the union of old/new device+doctor ids is
                // locked in ascending order so two reschedules cannot deadlock either.)
                $currentSnapshot = Appointment::query()->whereKey($appointment->id)->first();

                if ($currentSnapshot === null) {
                    throw ValidationException::withMessages(['booking_date' => 'این نوبت پیدا نشد؛ صفحه را دوباره باز کنید.']);
                }

                $lockPatientId = (int) $appointment->patient_id;
                $lockServiceId = (int) $appointment->service_id;

                $lockedResources = $this->locks->lockResources(
                    $lockPatientId,
                    $lockServiceId,
                    array_filter([
                        $currentSnapshot->device_id,
                        $oldDeviceId,
                        $newDeviceId,
                    ]),
                    array_filter([
                        $currentSnapshot->doctor_profile_id,
                        $oldDoctorId,
                        $newDoctorId,
                    ]),
                );

                /** @var Appointment|null $locked */
                $locked = $this->locks->lockAppointment((int) $appointment->id);

                if ($locked === null) {
                    throw ValidationException::withMessages(['booking_date' => 'این نوبت پیدا نشد؛ صفحه را دوباره باز کنید.']);
                }

                if ((int) $locked->patient_id !== $lockPatientId || (int) $locked->service_id !== $lockServiceId) {
                    throw ValidationException::withMessages(['booking_date' => 'این نوبت هم‌زمان تغییر کرده است؛ لطفاً صفحه را دوباره باز کنید.']);
                }

                $lockedStatus = $locked->status instanceof \BackedEnum
                    ? (string) $locked->status->value
                    : (string) $locked->status;

                if (in_array($lockedStatus, [
                    AppointmentStatus::CANCELLED->value,
                    AppointmentStatus::COMPLETED->value,
                    AppointmentStatus::NO_SHOW->value,
                ], true)) {
                    throw ValidationException::withMessages(['booking_date' => 'نوبت لغو‌شده، تکمیل‌شده یا غایب را نمی‌توان جابه‌جا کرد.']);
                }

                $service = $lockedResources['service'] ?? Service::withTrashed()->whereKey($locked->service_id)->first();

                $resolvedDeviceId = $newDeviceId ?? $locked->device_id;
                $device = null;

                if ($resolvedDeviceId !== null) {
                    if ($newDeviceId !== null) {
                        // An explicitly chosen replacement device must be active.
                        $device = Device::query()->where('is_active', true)->whereKey($newDeviceId)->first();

                        if ($device === null) {
                            throw ValidationException::withMessages(['device_id' => 'دستگاه انتخاب‌شده فعال نیست.']);
                        }
                    } else {
                        // Keeping the appointment's current device is allowed even when
                        // that device was deactivated after the booking was made.
                        $device = Device::withTrashed()->whereKey($resolvedDeviceId)->first();
                    }
                }

                $resolvedDoctorId = $newDoctorId ?? $locked->doctor_profile_id;

                if ($newDoctorId !== null && ! DoctorProfile::query()->whereKey($newDoctorId)->exists()) {
                    throw ValidationException::withMessages(['doctor_profile_id' => 'پزشک انتخاب‌شده معتبر نیست.']);
                }

                $duration = $durationMinutes > 0 ? $durationMinutes : max(5, (int) ($service->duration_minutes ?? 5));
                $duration = max(5, $duration);
                $newEndsAt = $newStartsAt->copy()->addMinutes($duration);

                // A patient can never hold two active overlapping appointments
                // (across ALL branches/services) — ignoring this appointment itself.
                $patientBusy = $this->slotAvailability->hasPatientOverlap($locked->patient_id, $newStartsAt, $newEndsAt, [
                    'ignore_id' => $locked->id,
                    'lock' => true,
                ]);

                if ($patientBusy) {
                    throw ValidationException::withMessages([
                        'booking_date' => 'این بیمار در بازه زمانی انتخاب‌شده از قبل نوبت فعال دیگری دارد.',
                    ]);
                }

                $free = $this->slotAvailability->isSlotFree($newStartsAt, $newEndsAt, [
                    'branch_id' => $locked->clinic_branch_id,
                    'service_id' => $locked->service_id,
                    'device_id' => $device?->id,
                    'device_capacity' => (int) ($device->capacity_per_slot ?? $service->capacity_per_slot ?? 1),
                    'service_capacity' => (int) ($service->capacity_per_slot ?? 1),
                    'buffer_before' => (int) ($service->buffer_before_minutes ?? 0),
                    'buffer_after' => (int) ($service->buffer_after_minutes ?? 0),
                    'doctor_profile_id' => $resolvedDoctorId,
                    'ignore_id' => $locked->id,
                    'lock' => true,
                ]);

                if (! $free) {
                    throw ValidationException::withMessages([
                        'booking_date' => 'در این زمان نوبت هم‌پوشان برای دستگاه/پزشک/خدمت انتخاب‌شده وجود دارد؛ لطفاً زمان دیگری انتخاب کنید.',
                    ]);
                }

                $lockedStatus = $locked->status instanceof \BackedEnum
                    ? (string) $locked->status->value
                    : (string) $locked->status;

                $locked->starts_at = $newStartsAt->copy();
                $locked->ends_at = $newEndsAt->copy();
                $locked->device_id = $device?->id;
                $locked->doctor_profile_id = $resolvedDoctorId;
                $locked->save();

                $oldLabel = $oldStartsAt !== null
                    ? JalaliDate::label($oldStartsAt, 'l j F Y') . ' ساعت ' . JalaliDate::time($oldStartsAt)
                    : 'زمان قبلی';
                $newLabel = JalaliDate::label($newStartsAt, 'l j F Y') . ' ساعت ' . JalaliDate::time($newStartsAt);

                $note = 'جابه‌جایی نوبت از ' . $oldLabel . ' به ' . $newLabel;

                if ($reason !== '') {
                    $note .= ' — ' . $reason;
                }

                AppointmentStatusHistory::query()->create([
                    'appointment_id' => $locked->id,
                    'old_status' => $lockedStatus,
                    'new_status' => $lockedStatus,
                    'changed_by_staff_user_id' => auth('staff')->id(),
                    'note' => mb_substr($note, 0, 500),
                ]);

                $this->writeAuditLog(
                    $request,
                    'appointment.rescheduled',
                    $locked,
                    $locked->patient_id,
                    [
                        'starts_at' => $oldStartsAt?->toDateTimeString(),
                        'ends_at' => $oldEndsAt?->toDateTimeString(),
                        'device_id' => $oldDeviceId,
                        'doctor_profile_id' => $oldDoctorId,
                    ],
                    [
                        'starts_at' => $newStartsAt->toDateTimeString(),
                        'ends_at' => $newEndsAt->toDateTimeString(),
                        'device_id' => $locked->device_id,
                        'doctor_profile_id' => $locked->doctor_profile_id,
                        'reason' => $reason !== '' ? $reason : null,
                    ],
                );
            });
        } catch (BookingDomainException $exception) {
            throw ValidationException::withMessages([$exception->field() => $exception->getMessage()]);
        }

        $newLabel = JalaliDate::label($newStartsAt, 'l j F Y') . ' ساعت ' . JalaliDate::time($newStartsAt);

        return redirect()
            ->route('admin.appointments.show', $appointment)
            ->with('success', 'زمان نوبت به ' . $newLabel . ' جابه‌جا شد.');
    }

    /**
     * @return array<int, string>
     */
    private function searchTerms(string $search): array
    {
        $normalized = PersianDigits::toLatin(trim($search));
        $terms = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($terms, 0, 4);
    }

    /**
     * Token search: every whitespace-separated term must match at least one of
     * booking code, referral tracking code, or a patient field (first name,
     * last name, phone, national code, patient code). This lets staff type
     * "علی رضایی" as well as a phone or national code.
     */
    private function applySearch(Builder $query, string $search): void
    {
        $normalized = PersianDigits::toLatin($search);
        $terms = preg_split('/\s+/u', trim($normalized), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $terms = array_slice($terms, 0, 4);

        if ($terms === []) {
            return;
        }

        $query->where(function (Builder $outer) use ($terms): void {
            foreach ($terms as $term) {
                $like = '%' . $term . '%';

                $outer->where(function (Builder $inner) use ($like): void {
                    $inner->where('booking_code', 'like', $like)
                        ->orWhere('referral_tracking_code', 'like', $like)
                        ->orWhereHas('patient', function (Builder $patientQuery) use ($like): void {
                            $patientQuery->withTrashed()->where(function (Builder $patient) use ($like): void {
                                $patient->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhere('phone', 'like', $like)
                                    ->orWhere('national_code', 'like', $like)
                                    ->orWhere('patient_code', 'like', $like);
                            });
                        });
                });
            }
        });
    }

    /**
     * Persian label for every real AppointmentStatus case (all 8 values).
     *
     * @return array<string, string>
     */
    private function statusLabels(): array
    {
        $labels = [];

        foreach (AppointmentStatus::cases() as $case) {
            $labels[$case->value] = match ($case) {
                AppointmentStatus::PENDING => 'در انتظار ثبت',
                AppointmentStatus::AWAITING_CALL => 'در انتظار تماس پذیرش',
                AppointmentStatus::CONFIRMED => 'تأیید شده',
                AppointmentStatus::CHECKED_IN => 'پذیرش شده',
                AppointmentStatus::IN_PROGRESS => 'در حال تصویربرداری',
                AppointmentStatus::COMPLETED => 'تکمیل شده',
                AppointmentStatus::CANCELLED => 'لغو شده',
                AppointmentStatus::NO_SHOW => 'عدم مراجعه',
            };
        }

        return $labels;
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(PersianDigits::toLatin($value));

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
