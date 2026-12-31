<?php

namespace App\Http\Controllers\Patient;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentFormAnswer;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditLog;
use App\Models\CancellationPolicy;
use App\Models\ClinicBranch;
use App\Models\Discount;
use App\Models\DiscountRedemption;
use App\Models\FormQuestion;
use App\Models\FormTemplate;
use App\Models\Patient;
use App\Models\PatientInsurance;
use App\Models\Payment;
use App\Models\Service;
use App\Services\Booking\OnlineDiscountCalculator;
use App\Services\Booking\SlotAvailability;
use App\Support\BookingCode;
use App\Support\JalaliDate;
use App\Support\Money;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * 4-step online booking engine for the patient panel.
 *
 * Flow:
 *   create  GET  /panel/appointments/create  — wizard data (branches, services, insurances, slots)
 *   hold    POST /panel/appointments/hold    — optional early slot lock (15 minutes, hold_expires_at)
 *   store   POST /panel/appointments         — creates the booking + pending gateway payment
 *
 * Pricing, hold expiry, slot conflicts and safety answers are all computed
 * server-side; nothing about price or discount is trusted from the browser.
 */
class AppointmentBookingController extends Controller
{
    public function __construct(
        private readonly SlotAvailability $availability,
        private readonly OnlineDiscountCalculator $discounts,
    ) {
    }

    public function create(Request $request): View
    {
        /** @var Patient $patient */
        $patient = Auth::guard('patient')->user();

        $branches = ClinicBranch::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'address']);

        $serviceModels = Service::query()
            ->where('is_active', true)
            ->where('online_booking_enabled', true)
            ->with('service_category')
            ->orderBy('name')
            ->get();

        $services = $serviceModels->map(function (Service $service): object {
            $percent = $this->availability->onlineDiscountPercent($service);
            $base = max(0.0, (float) $service->price);
            $discount = round($base * $percent / 100);
            $final = max(0.0, $base - $discount);

            return (object) [
                'id' => $service->id,
                'code' => $service->code,
                'name' => $service->name,
                'description' => $service->description
                    ?: ('مدت ' . Money::toPersianDigits((int) $service->duration_minutes) . ' دقیقه'),
                'price_original_label' => Money::tomanLabel($base),
                'price_discounted_label' => Money::tomanLabel($final),
                'price_saving_label' => Money::tomanLabel($discount),
                'discount_percent' => (int) round($percent),
                'requires_referral' => (bool) $service->requires_referral,
                'requires_form' => (bool) $service->requires_extra_info_form,
                'requires_phone_call' => (bool) $service->requires_phone_call,
            ];
        })->values();

        $savedInsurances = $patient->patient_insurances()
            ->with('insurance_company')
            ->orderByDesc('is_primary')
            ->orderByDesc('id')
            ->get()
            ->map(function (PatientInsurance $insurance): object {
                $company = $insurance->insurance_company->name ?? 'بیمه';
                $label = ($insurance->is_primary ? 'بیمه اصلی — ' : '') . $company;

                if ($insurance->policy_number) {
                    $label .= ' (' . $insurance->policy_number . ')';
                }

                if ($insurance->is_primary) {
                    $label .= ' — پیش‌فرض';
                }

                return (object) [
                    'id' => $insurance->id,
                    'label' => $label,
                    'is_primary' => (bool) $insurance->is_primary,
                ];
            })->values();

        $onlineDiscountPercent = (int) round($this->availability->onlineDiscountPercent(null));
        $holdMinutes = $this->availability->holdMinutes();

        $slotDays = [];

        if ($branches->isNotEmpty() && $serviceModels->isNotEmpty()) {
            // The grid previews slots for the first active branch/service; the
            // server re-validates the chosen service/branch/slot on submit.
            $slotDays = $this->availability->daysWithSlots(
                $serviceModels->first(),
                $branches->first(),
                null,
                null,
                (int) $patient->id
            );
        }

        return view('patient.appointments.create', [
            'branches' => $branches,
            'services' => $services,
            'savedInsurances' => $savedInsurances,
            'onlineDiscountPercent' => $onlineDiscountPercent,
            'holdMinutes' => $holdMinutes,
            'slotDays' => $slotDays,
        ]);
    }

    /**
     * POST /panel/appointments/hold — optional early lock of a slot.
     */
    public function hold(Request $request): JsonResponse|RedirectResponse
    {
        /** @var Patient $patient */
        $patient = Auth::guard('patient')->user();

        $request->merge([
            'selected_slot' => PersianDigits::toLatin(trim((string) $request->input('selected_slot', ''))),
        ]);

        $validated = $request->validate([
            'service_id' => ['required', 'integer'],
            'clinic_branch_id' => ['required', 'integer'],
            'selected_slot' => ['required', 'string', 'max:32'],
        ], [
            'service_id.required' => 'خدمت را انتخاب کنید.',
            'clinic_branch_id.required' => 'شعبه را انتخاب کنید.',
            'selected_slot.required' => 'زمان نوبت را انتخاب کنید.',
        ]);

        $service = Service::query()
            ->where('is_active', true)
            ->where('online_booking_enabled', true)
            ->whereKey($validated['service_id'])
            ->first();

        if ($service === null) {
            return $this->holdError($request, 'service_id', 'خدمت انتخاب‌شده برای رزرو آنلاین در دسترس نیست.');
        }

        $branch = ClinicBranch::query()
            ->where('is_active', true)
            ->whereKey($validated['clinic_branch_id'])
            ->first();

        if ($branch === null) {
            return $this->holdError($request, 'clinic_branch_id', 'شعبه انتخاب‌شده فعال نیست.');
        }

        $startsAt = $this->parseSlot((string) $validated['selected_slot']);

        if ($startsAt === null) {
            return $this->holdError($request, 'selected_slot', 'زمان انتخاب‌شده معتبر نیست؛ لطفاً یک زمان آزاد انتخاب کنید.');
        }

        $endsAt = $startsAt->copy()->addMinutes(max(5, (int) $service->duration_minutes));

        $result = DB::transaction(function () use ($patient, $service, $branch, $startsAt, $endsAt): array {
            // -----------------------------------------------------------------
            // Race-condition guard: lock the patient row and the service row
            // FIRST so two tabs / a rapid double-submit can never pass the
            // overlap check at the same time. Same lock order as the admin
            // controller: patient -> service -> appointments.
            // -----------------------------------------------------------------
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();
            Service::query()->whereKey($service->id)->lockForUpdate()->first();

            $error = $this->assertSlotBookable($service, $branch, $startsAt, $endsAt, null, null, null, (int) $patient->id, true);

            if ($error !== null) {
                return ['error' => $error];
            }

            // Release this patient's own unfinished online holds so they never block themselves.
            $this->releaseOwnPendingHolds((int) $patient->id);

            $appointment = $this->createPendingAppointment($patient, $service, $branch, $startsAt, $endsAt, null, null);

            return ['appointment' => $appointment];
        });

        if (isset($result['error'])) {
            return $this->holdError($request, 'selected_slot', (string) $result['error']);
        }

        /** @var Appointment $appointment */
        $appointment = $result['appointment'];
        $holdMinutes = $this->availability->holdMinutes();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'appointment_id' => $appointment->id,
                'booking_code' => $appointment->booking_code,
                'hold_minutes' => $holdMinutes,
                'hold_expires_at' => $appointment->hold_expires_at?->toIso8601String(),
            ]);
        }

        return redirect()->route('patient.appointments.create')
            ->with('success', 'زمان انتخابی به مدت ' . Money::toPersianDigits($holdMinutes) . ' دقیقه برای شما نگه داشته شد؛ لطفاً پرداخت را کامل کنید.');
    }

    /**
     * POST /panel/appointments — final booking submission (wizard step 4).
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var Patient $patient */
        $patient = Auth::guard('patient')->user();

        $request->merge([
            'selected_slot' => PersianDigits::toLatin(trim((string) $request->input('selected_slot', ''))),
            'referral_tracking_code' => trim((string) $request->input('referral_tracking_code', '')) ?: null,
            'referring_doctor_name' => trim((string) $request->input('referring_doctor_name', '')) ?: null,
        ]);

        $validated = $request->validate([
            'clinic_branch_id' => ['required', 'integer'],
            'service_id' => ['required', 'integer'],
            'selected_slot' => ['required', 'string', 'max:32'],
            'safety_pregnant' => ['required', Rule::in(['yes', 'no'])],
            'safety_metal' => ['required', Rule::in(['yes', 'no'])],
            'safety_contrast' => ['required', Rule::in(['yes', 'no'])],
            'referral_tracking_code' => ['nullable', 'string', 'max:64'],
            'referring_doctor_name' => ['nullable', 'string', 'max:190'],
            'referral_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'patient_insurance_id' => ['nullable', 'integer'],
            'terms' => ['accepted'],
        ], [
            'clinic_branch_id.required' => 'شعبه را انتخاب کنید.',
            'service_id.required' => 'خدمت تصویربرداری را انتخاب کنید.',
            'selected_slot.required' => 'زمان نوبت را در مرحله ۲ انتخاب کنید.',
            'safety_pregnant.required' => 'پاسخ پرسش بارداری را انتخاب کنید.',
            'safety_metal.required' => 'پاسخ پرسش فلز/پروتز در بدن را انتخاب کنید.',
            'safety_contrast.required' => 'پاسخ پرسش مشکل کلیوی/حساسیت به ماده حاجب را انتخاب کنید.',
            'referral_file.mimes' => 'فایل نسخه باید از نوع PDF یا JPG/PNG باشد.',
            'referral_file.max' => 'حجم فایل نسخه حداکثر ۵ مگابایت است.',
            'referral_file.file' => 'بارگذاری فایل نسخه ناموفق بود؛ دوباره تلاش کنید.',
            'terms.accepted' => 'برای ثبت نوبت باید قوانین لغو نوبت را بپذیرید.',
        ]);

        $service = Service::query()
            ->where('is_active', true)
            ->where('online_booking_enabled', true)
            ->whereKey($validated['service_id'])
            ->first();

        if ($service === null) {
            throw ValidationException::withMessages(['service_id' => 'خدمت انتخاب‌شده برای رزرو آنلاین در دسترس نیست.']);
        }

        $branch = ClinicBranch::query()
            ->where('is_active', true)
            ->whereKey($validated['clinic_branch_id'])
            ->first();

        if ($branch === null) {
            throw ValidationException::withMessages(['clinic_branch_id' => 'شعبه انتخاب‌شده فعال نیست.']);
        }

        $startsAt = $this->parseSlot((string) $validated['selected_slot']);

        if ($startsAt === null) {
            throw ValidationException::withMessages(['selected_slot' => 'زمان انتخاب‌شده معتبر نیست؛ لطفاً یک زمان آزاد انتخاب کنید.']);
        }

        $endsAt = $startsAt->copy()->addMinutes(max(5, (int) $service->duration_minutes));

        $insuranceId = isset($validated['patient_insurance_id']) ? (int) $validated['patient_insurance_id'] : null;

        if ($insuranceId !== null) {
            $ownsInsurance = PatientInsurance::query()
                ->where('patient_id', $patient->id)
                ->whereKey($insuranceId)
                ->exists();

            if (! $ownsInsurance) {
                throw ValidationException::withMessages(['patient_insurance_id' => 'بیمه انتخاب‌شده متعلق به پرونده شما نیست.']);
            }
        }

        $referralPath = null;
        $uploadedFile = $request->file('referral_file');

        if ($uploadedFile !== null && $uploadedFile->isValid()) {
            $extension = strtolower($uploadedFile->extension() ?: 'pdf');
            $extension = in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true) ? $extension : 'pdf';
            $fileName = (string) Str::uuid() . '.' . $extension;
            $stored = Storage::disk('private')->putFileAs('referrals/' . $patient->id, $uploadedFile, $fileName);
            $referralPath = $stored !== false ? $stored : null;
        }

        try {
            $result = DB::transaction(function () use (
                $patient,
                $service,
                $branch,
                $startsAt,
                $endsAt,
                $insuranceId,
                $referralPath,
                $validated
            ): array {
                // Lock the patient row and the service row FIRST (same order as
                // hold() and the admin controller) so a rapid double-submit or a
                // second tab can never slip past the overlap checks.
                Patient::query()->whereKey($patient->id)->lockForUpdate()->first();
                Service::query()->whereKey($service->id)->lockForUpdate()->first();

                $error = $this->assertSlotBookable($service, $branch, $startsAt, $endsAt, null, null, null, (int) $patient->id, true);

                if ($error !== null) {
                    return ['error' => $error];
                }

                $this->releaseOwnPendingHolds((int) $patient->id);

                $appointment = $this->createPendingAppointment($patient, $service, $branch, $startsAt, $endsAt, null, null);

                $appointment->patient_insurance_id = $insuranceId;
                $appointment->referral_tracking_code = $validated['referral_tracking_code'] ?? null;
                $appointment->referring_doctor_name = $validated['referring_doctor_name'] ?? null;
                $appointment->referral_file_path = $referralPath;
                $appointment->save();

                $this->storeSafetyAnswers($appointment, [
                    'safety_pregnant' => (string) $validated['safety_pregnant'],
                    'safety_metal' => (string) $validated['safety_metal'],
                    'safety_contrast' => (string) $validated['safety_contrast'],
                ]);

                if ($service->requires_phone_call) {
                    $appointment->status = AppointmentStatus::AWAITING_CALL;
                    $appointment->phone_call_completed = false;
                    $appointment->hold_expires_at = null;
                    $appointment->confirmed_at = null;
                    $appointment->save();

                    AppointmentStatusHistory::query()->create([
                        'appointment_id' => $appointment->id,
                        'old_status' => AppointmentStatus::PENDING->value,
                        'new_status' => AppointmentStatus::AWAITING_CALL->value,
                        'changed_by_staff_user_id' => null,
                        'note' => 'خدمت نیازمند تماس پذیرش است؛ نوبت به‌صورت در انتظار تماس ثبت شد',
                    ]);

                    return ['appointment' => $appointment, 'payment' => null];
                }

                if ((float) $appointment->final_price_snapshot <= 0.0) {
                    $appointment->status = AppointmentStatus::CONFIRMED;
                    $appointment->confirmed_at = now();
                    $appointment->hold_expires_at = null;
                    $appointment->save();

                    AppointmentStatusHistory::query()->create([
                        'appointment_id' => $appointment->id,
                        'old_status' => AppointmentStatus::PENDING->value,
                        'new_status' => AppointmentStatus::CONFIRMED->value,
                        'changed_by_staff_user_id' => null,
                        'note' => 'رزرو آنلاین با مبلغ نهایی صفر — تأیید خودکار',
                    ]);

                    return ['appointment' => $appointment, 'payment' => null];
                }

                $idempotencyKey = hash(
                    'sha256',
                    $appointment->id . '|' . $appointment->final_price_snapshot . '|' . $appointment->currency
                );

                $payment = Payment::query()->firstOrCreate(
                    ['idempotency_key' => $idempotencyKey],
                    [
                        'appointment_id' => $appointment->id,
                        'gateway' => (string) config('payment.default_gateway', 'zarinpal'),
                        'amount' => (float) $appointment->final_price_snapshot,
                        'currency' => 'IRR',
                        'type' => 'full',
                        'payment_method' => 'gateway',
                        'status' => PaymentStatus::PENDING->value,
                    ]
                );

                return ['appointment' => $appointment, 'payment' => $payment];
            });
        } catch (Throwable $exception) {
            if ($referralPath !== null) {
                Storage::disk('private')->delete($referralPath);
            }

            throw $exception;
        }

        if (isset($result['error'])) {
            if ($referralPath !== null) {
                Storage::disk('private')->delete($referralPath);
            }

            return back()->withInput()->with('error', (string) $result['error']);
        }

        /** @var Appointment $appointment */
        $appointment = $result['appointment'];
        /** @var Payment|null $payment */
        $payment = $result['payment'] ?? null;

        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => $patient->id,
            'action' => 'appointment.booked_online',
            'auditable_type' => Appointment::class,
            'auditable_id' => $appointment->id,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'old_values' => null,
            'new_values' => [
                'booking_code' => $appointment->booking_code,
                'status' => $this->appointmentStatusValue($appointment),
                'service_id' => $appointment->service_id,
                'clinic_branch_id' => $appointment->clinic_branch_id,
                'starts_at' => $appointment->starts_at?->toDateTimeString(),
                'service_price_snapshot' => (float) $appointment->service_price_snapshot,
                'discount_percent' => (float) $appointment->discount_percent,
                'discount_amount' => (float) $appointment->discount_amount,
                'final_price_snapshot' => (float) $appointment->final_price_snapshot,
                'currency' => $appointment->currency,
                'referral_uploaded' => $referralPath !== null,
            ],
        ]);

        if ($service->requires_phone_call) {
            return redirect()->route('patient.appointments.index')
                ->with('success', 'درخواست نوبت شما ثبت شد. پذیرش تابان برای تأیید جزئیات و آمادگی اسکن با شما تماس می‌گیرد.');
        }

        if ($payment === null) {
            return redirect()->route('patient.appointments.index')
                ->with('success', 'نوبت شما با کد ' . $appointment->booking_code . ' ثبت و تأیید شد.');
        }

        return redirect()->route('patient.payments.pay', $payment->id)
            ->with('success', 'زمان انتخابی به مدت ' . Money::toPersianDigits($this->availability->holdMinutes())
                . ' دقیقه برای شما نگه داشته شد؛ لطفاً پرداخت را کامل کنید.');
    }

    // ---------------------------------------------------------------------
    // Internal helpers
    // ---------------------------------------------------------------------

    private function holdError(Request $request, string $field, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'message' => $message, 'field' => $field], 422);
        }

        return back()->withInput()->withErrors([$field => $message]);
    }

    private function parseSlot(string $selectedSlot): ?Carbon
    {
        $value = trim(PersianDigits::toLatin($selectedSlot));
        $value = preg_replace('/\s+/', ' ', str_replace('T', ' ', $value)) ?? $value;

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$/', $value, $matches)) {
            return null;
        }

        try {
            return Carbon::create(
                (int) $matches[1],
                (int) $matches[2],
                (int) $matches[3],
                (int) $matches[4],
                (int) $matches[5],
                0,
                (string) config('app.timezone')
            ) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Returns a Persian error message, or null when the slot may be booked.
     */
    private function assertSlotBookable(
        Service $service,
        ClinicBranch $branch,
        Carbon $startsAt,
        Carbon $endsAt,
        ?int $doctorProfileId,
        ?int $deviceId,
        ?int $ignoreAppointmentId,
        ?int $excludePatientId,
        bool $lock
    ): ?string {
        $leadMinutes = max(0, (int) $service->booking_lead_time_minutes);

        if ($startsAt->lt(now()->addMinutes($leadMinutes))) {
            return 'زمان انتخاب‌شده زودتر از حد مجاز است؛ حداقل باید ' . Money::toPersianDigits($leadMinutes) . ' دقیقه بعد از اکنون باشد.';
        }

        $horizonDays = max(1, (int) config('booking.horizon_days', 7));

        if ($startsAt->gt(now()->addDays($horizonDays + 1)->endOfDay())) {
            return 'رزرو آنلاین فقط تا ' . Money::toPersianDigits($horizonDays) . ' روز آینده امکان‌پذیر است.';
        }

        $dayInfo = $this->availability->rangesFor($service, $branch, $startsAt->copy()->startOfDay());

        if ($dayInfo['closed']) {
            return 'این روز تعطیل است؛ لطفاً روز دیگری را انتخاب کنید.';
        }

        if (! $this->availability->isWithinWorkingHours($service, $branch, $startsAt, $endsAt)) {
            return 'زمان انتخاب‌شده خارج از ساعات کاری یا در بازه مسدود اعلام‌شده است؛ لطفاً زمان دیگری انتخاب کنید.';
        }

        // A single patient can never hold two active overlapping appointments,
        // across ALL branches and ALL services. Only their own unfinished
        // website holds are ignored so an unpaid hold can be replaced cleanly.
        if ($excludePatientId !== null && $this->availability->hasPatientOverlap($excludePatientId, $startsAt, $endsAt, [
            'exclude_own_pending_website' => true,
            'ignore_id' => $ignoreAppointmentId,
            'lock' => $lock,
        ])) {
            return 'شما در همین بازه زمانی یک نوبت فعال دارید و نمی‌توانید هم‌زمان نوبت دوم ثبت کنید.';
        }

        $device = $deviceId !== null
            ? \App\Models\Device::query()->whereKey($deviceId)->where('is_active', true)->first()
            : $this->availability->defaultDeviceFor($service, $branch);

        $free = $this->availability->isSlotFree($startsAt, $endsAt, [
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'device_id' => $device?->id,
            'device_capacity' => (int) ($device->capacity_per_slot ?? $service->capacity_per_slot ?? 1),
            'service_capacity' => (int) $service->capacity_per_slot,
            'buffer_before' => (int) $service->buffer_before_minutes,
            'buffer_after' => (int) $service->buffer_after_minutes,
            'doctor_profile_id' => $doctorProfileId,
            'ignore_id' => $ignoreAppointmentId,
            'exclude_own_pending_patient_id' => $excludePatientId,
            'lock' => $lock,
        ]);

        if (! $free) {
            return 'متأسفانه این زمان همین حالا توسط بیمار دیگری رزرو شد؛ لطفاً زمان دیگری انتخاب کنید.';
        }

        return null;
    }

    /**
     * Cancels the logged-in patient's own unfinished online holds (pending,
     * website source) with their pending payments, inside the active transaction.
     */
    private function releaseOwnPendingHolds(int $patientId): void
    {
        $holds = Appointment::query()
            ->where('patient_id', $patientId)
            ->where('status', AppointmentStatus::PENDING->value)
            ->where('booking_source', 'website')
            ->lockForUpdate()
            ->get();

        foreach ($holds as $hold) {
            $hold->status = AppointmentStatus::CANCELLED;
            $hold->cancelled_at = now();
            $hold->cancellation_reason = 'hold_replaced';
            $hold->hold_expires_at = null;
            $hold->save();

            AppointmentStatusHistory::query()->create([
                'appointment_id' => $hold->id,
                'old_status' => AppointmentStatus::PENDING->value,
                'new_status' => AppointmentStatus::CANCELLED->value,
                'changed_by_staff_user_id' => null,
                'note' => 'رزرو جدید جایگزین درخواست ناتمام قبلی شد',
            ]);

            Payment::query()
                ->where('appointment_id', $hold->id)
                ->where('status', PaymentStatus::PENDING->value)
                ->update(['status' => PaymentStatus::CANCELLED->value]);

            DiscountRedemption::query()->where('appointment_id', $hold->id)->delete();
        }
    }

    /**
     * Creates the pending appointment row with the full price/discount snapshot
     * and the hold_expires_at lock (server-side pricing only).
     */
    private function createPendingAppointment(
        Patient $patient,
        Service $service,
        ClinicBranch $branch,
        Carbon $startsAt,
        Carbon $endsAt,
        ?int $doctorProfileId,
        ?int $deviceId
    ): Appointment {
        $device = $deviceId !== null
            ? \App\Models\Device::query()->whereKey($deviceId)->where('is_active', true)->first()
            : $this->availability->defaultDeviceFor($service, $branch);

        $pricing = $this->discounts->calculate($service, $patient);
        $policy = CancellationPolicy::query()->where('is_active', true)->orderBy('id')->first();

        $appointment = new Appointment();
        $appointment->booking_code = BookingCode::generate();
        $appointment->patient_id = $patient->id;
        $appointment->service_id = $service->id;
        $appointment->clinic_branch_id = $branch->id;
        $appointment->doctor_profile_id = $doctorProfileId;
        $appointment->device_id = $device?->id;
        $appointment->cancellation_policy_id = $policy?->id;
        $appointment->starts_at = $startsAt;
        $appointment->ends_at = $endsAt;
        $appointment->status = AppointmentStatus::PENDING;
        $appointment->priority = 'normal';
        $appointment->booking_source = 'website';
        $appointment->phone_call_completed = false;
        $appointment->service_price_snapshot = (float) $service->price;
        $appointment->discount_percent = $pricing['percent'];
        $appointment->discount_amount = $pricing['amount'];
        $appointment->discount_source = $pricing['amount'] > 0 ? 'online_booking' : null;
        $appointment->insurance_share_amount = 0.0;
        $appointment->final_price_snapshot = $pricing['final'];
        $appointment->currency = 'IRR';
        $appointment->deposit_snapshot = (float) $service->deposit_amount;
        $appointment->hold_expires_at = now()->addMinutes($this->availability->holdMinutes());
        $appointment->save();

        /** @var Discount|null $rule */
        $rule = $pricing['rule'];
        $this->discounts->record($rule, $appointment, $patient);

        return $appointment;
    }

    /**
     * Safety screening answers are stored in appointment_form_answers using a
     * lazily created form template per service ("فرم غربالگری ایمنی تابان").
     *
     * @param  array<string, string>  $answers
     */
    private function storeSafetyAnswers(Appointment $appointment, array $answers): void
    {
        $template = FormTemplate::query()->firstOrCreate(
            [
                'service_id' => $appointment->service_id,
                'title' => 'فرم غربالگری ایمنی تابان',
            ],
            [
                'version' => 1,
                'is_active' => true,
            ]
        );

        $questionDefs = [
            'safety_pregnant' => '۱) آیا باردار هستید یا احتمال بارداری دارید؟',
            'safety_metal' => '۲) آیا در بدن خود فلز، پروتز، پیس‌میکر، استنت یا کلیپ جراحی دارید؟',
            'safety_contrast' => '۳) آیا مشکل کلیوی، دیابت، یا سابقه حساسیت به ماده حاجب / ید دارید؟',
        ];

        $sortOrder = 0;

        foreach ($questionDefs as $key => $label) {
            $question = FormQuestion::query()->firstOrCreate(
                [
                    'form_template_id' => $template->id,
                    'key' => $key,
                ],
                [
                    'label' => $label,
                    'type' => 'boolean',
                    'is_required' => false,
                    'sort_order' => $sortOrder,
                ]
            );

            $sortOrder++;

            AppointmentFormAnswer::query()->updateOrCreate(
                [
                    'appointment_id' => $appointment->id,
                    'form_question_id' => $question->id,
                ],
                [
                    'answer' => ($answers[$key] ?? 'no') === 'yes' ? 'بله' : 'خیر',
                    'filled_by_staff_user_id' => null,
                ]
            );
        }
    }

    private function appointmentStatusValue(Appointment $appointment): string
    {
        $status = $appointment->status;

        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }
}
