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
use App\Models\FormQuestion;
use App\Models\FormTemplate;
use App\Models\Patient;
use App\Models\PatientInsurance;
use App\Models\Payment;
use App\Models\Service;
use App\Services\Booking\AppointmentCancellationService;
use App\Services\Booking\BookingDomainException;
use App\Services\Booking\BookingLockHelper;
use App\Services\Booking\OnlineDiscountCalculator;
use App\Services\Booking\SlotAvailability;
use App\Support\BookingCode;
use App\Support\ClinicSettings;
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
        private readonly BookingLockHelper $locks,
        private readonly AppointmentCancellationService $cancellations,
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

        $showPrices = ClinicSettings::showServicePrices();
        $depositOnly = ClinicSettings::isDepositOnly();
        $displayDiscount = $showPrices && ! $depositOnly;

        $services = $serviceModels->map(function (Service $service) use ($showPrices, $depositOnly, $displayDiscount): object {
            $percent = $displayDiscount ? $this->availability->onlineDiscountPercent($service) : 0.0;
            $base = max(0.0, (float) $service->price);
            $discount = round($base * $percent / 100);
            $final = max(0.0, $base - $discount);
            $deposit = max(0.0, (float) $service->deposit_amount);

            return (object) [
                'id' => $service->id,
                'code' => $service->code,
                'name' => $service->name,
                'description' => $service->description
                    ?: ('مدت ' . Money::toPersianDigits((int) $service->duration_minutes) . ' دقیقه'),
                // Full service price / online discount labels are ONLY filled when the
                // clinic allows showing prices to patients; otherwise they stay null so
                // no full tariff ever reaches the patient-facing HTML.
                'price_original_label' => $showPrices ? Money::tomanLabel($base) : null,
                'price_discounted_label' => $showPrices ? Money::tomanLabel($final) : null,
                'price_saving_label' => $showPrices && $discount > 0 ? Money::tomanLabel($discount) : null,
                'discount_percent' => $displayDiscount ? (int) round($percent) : 0,
                'deposit_amount' => $deposit,
                'deposit_label' => Money::tomanLabel($deposit),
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

        $onlineDiscountPercent = $displayDiscount
            ? (int) round($this->availability->onlineDiscountPercent(null))
            : 0;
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
            'showPrices' => $showPrices,
            'depositOnly' => $depositOnly,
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

        $device = $this->availability->defaultDeviceFor($service, $branch);

        try {
            $result = DB::transaction(function () use ($patient, $service, $branch, $startsAt, $device): array {
                // -----------------------------------------------------------------
                // Race-condition guard: canonical lock order shared by every booking
                // flow -> patient -> service -> device -> doctor -> appointments.
                // D-05/D-06: the helper returns the FRESHLY LOCKED models and every
                // duration / ends_at / pricing value is computed from them.
                // -----------------------------------------------------------------
                $locked = $this->locks->lockBookingResources(
                    (int) $patient->id,
                    (int) $service->id,
                    $device?->id,
                    null
                );

                /** @var Service $lockedService */
                $lockedService = $locked['service'];
                $lockedPatient = $locked['patient'] ?? $patient;
                $lockedDevice = $device?->id !== null ? ($locked['devices'][$device->id] ?? null) : null;

                if (! $lockedService->online_booking_enabled) {
                    return ['error' => 'خدمت انتخاب‌شده برای رزرو آنلاین در دسترس نیست.'];
                }

                // D-06: recompute duration/ends_at from the locked Service row.
                $endsAt = $startsAt->copy()->addMinutes(max(5, (int) $lockedService->duration_minutes));

                $error = $this->assertSlotBookable($lockedService, $branch, $startsAt, $endsAt, null, $lockedDevice?->id, null, (int) $patient->id, true);

                if ($error !== null) {
                    return ['error' => $error];
                }

                // Release this patient's own unfinished online holds so they never block themselves.
                $this->releaseOwnPendingHolds((int) $patient->id);

                $appointment = $this->createPendingAppointment($lockedPatient, $lockedService, $branch, $startsAt, $endsAt, null, $lockedDevice?->id, $lockedDevice);

                return ['appointment' => $appointment];
            });
        } catch (BookingDomainException $exception) {
            return $this->holdError($request, $exception->field(), $exception->getMessage());
        }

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

        // D-02: optional idempotency key (Idempotency-Key header or form field).
        $idempotencyKey = trim((string) ($request->header('Idempotency-Key') ?? $request->input('idempotency_key', '')));
        $idempotencyKey = $idempotencyKey === '' ? null : $idempotencyKey;

        if ($idempotencyKey !== null && mb_strlen($idempotencyKey) > 100) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'کلید یکتایی درخواست حداکثر ۱۰۰ کاراکتر است.',
            ]);
        }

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

        $device = $this->availability->defaultDeviceFor($service, $branch);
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

        // D-02: fast-path replay BEFORE touching the disk (no duplicate upload,
        // no releaseOwnPendingHolds() cancelling the appointment just created).
        if ($idempotencyKey !== null) {
            $existingAppointment = Appointment::query()
                ->where('patient_id', $patient->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingAppointment !== null) {
                return $this->idempotentReplayResponse($existingAppointment);
            }
        }

        $referralPath = null;
        $uploadedFile = $request->file('referral_file');
        $hasReferralFile = $uploadedFile !== null && $uploadedFile->isValid();
        $hasReferralCode = trim((string) ($validated['referral_tracking_code'] ?? '')) !== '';

        // Real clinic rule: a referral prescription is mandatory ONLY when the
        // patient chooses insurance (insured booking). Free (آزاد) bookings do
        // not need a prescription. The patient must provide either the electronic
        // prescription tracking code OR an image/PDF of the prescription.
        if ($insuranceId !== null && ! $hasReferralCode && ! $hasReferralFile) {
            $referralMessage = 'برای استفاده از بیمه، کد رهگیری نسخهٔ الکترونیک یا تصویر نسخه اجباری است.';

            throw ValidationException::withMessages([
                'referral_tracking_code' => $referralMessage,
                'referral_file' => $referralMessage,
            ]);
        }

        if ($hasReferralFile) {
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
                $device,
                $insuranceId,
                $referralPath,
                $validated,
                $idempotencyKey,
                $request
            ): array {
                // D-02: re-check inside the transaction for concurrent duplicate submits.
                if ($idempotencyKey !== null) {
                    $existingAppointment = Appointment::query()
                        ->where('patient_id', $patient->id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->lockForUpdate()
                        ->first();

                    if ($existingAppointment !== null) {
                        $existingPayment = Payment::query()
                            ->where('appointment_id', $existingAppointment->id)
                            ->where('status', PaymentStatus::PENDING->value)
                            ->latest('id')
                            ->first();

                        return [
                            'appointment' => $existingAppointment,
                            'payment' => $existingPayment,
                            'replay' => true,
                        ];
                    }
                }

                // Canonical lock order (patient -> service -> device -> doctor ->
                // appointment) shared with hold(), admin store() and reschedule().
                // D-05/D-06/D-07: returns fresh locked models; throws a clean domain
                // error if a locked resource vanished or is inactive.
                $locked = $this->locks->lockBookingResources(
                    (int) $patient->id,
                    (int) $service->id,
                    $device?->id,
                    null
                );

                /** @var Service $lockedService */
                $lockedService = $locked['service'];
                $lockedPatient = $locked['patient'] ?? $patient;
                $lockedDevice = $device?->id !== null ? ($locked['devices'][$device->id] ?? null) : null;

                if (! $lockedService->online_booking_enabled) {
                    return ['error' => 'خدمت انتخاب‌شده برای رزرو آنلاین در دسترس نیست.'];
                }

                // D-06: duration/ends_at MUST come from the freshly locked Service, not
                // the pre-lock object (a concurrent duration edit must be respected).
                $endsAt = $startsAt->copy()->addMinutes(max(5, (int) $lockedService->duration_minutes));

                $error = $this->assertSlotBookable($lockedService, $branch, $startsAt, $endsAt, null, $lockedDevice?->id, null, (int) $patient->id, true);

                if ($error !== null) {
                    return ['error' => $error];
                }

                $this->releaseOwnPendingHolds((int) $patient->id);

                $appointment = $this->createPendingAppointment($lockedPatient, $lockedService, $branch, $startsAt, $endsAt, null, $lockedDevice?->id, $lockedDevice);

                $appointment->patient_insurance_id = $insuranceId;
                $appointment->referral_tracking_code = $validated['referral_tracking_code'] ?? null;
                $appointment->referring_doctor_name = $validated['referring_doctor_name'] ?? null;
                $appointment->referral_file_path = $referralPath;
                $appointment->idempotency_key = $idempotencyKey;
                $appointment->save();

                $this->storeSafetyAnswers($appointment, [
                    'safety_pregnant' => (string) $validated['safety_pregnant'],
                    'safety_metal' => (string) $validated['safety_metal'],
                    'safety_contrast' => (string) $validated['safety_contrast'],
                ]);

                // D-01: the booking audit log is written INSIDE the same DB transaction
                // so a committed appointment can never exist without its audit trail
                // (and a rolled-back booking leaves no phantom audit row).
                $auditNewValues = [
                    'booking_code' => $appointment->booking_code,
                    'status' => $this->appointmentStatusValue($appointment),
                    'service_id' => $appointment->service_id,
                    'clinic_branch_id' => $appointment->clinic_branch_id,
                    'starts_at' => $appointment->starts_at?->toDateTimeString(),
                    'service_price_snapshot' => (float) $appointment->service_price_snapshot,
                    'discount_percent' => (float) $appointment->discount_percent,
                    'discount_amount' => (float) $appointment->discount_amount,
                    'final_price_snapshot' => (float) $appointment->final_price_snapshot,
                    'deposit_snapshot' => (float) $appointment->deposit_snapshot,
                    'currency' => $appointment->currency,
                    'payment_mode' => ClinicSettings::paymentMode(),
                    'referral_uploaded' => $referralPath !== null,
                    'idempotency_key' => $idempotencyKey,
                ];

                if ($lockedService->requires_phone_call) {
                    $appointment->status = AppointmentStatus::AWAITING_CALL;
                    $appointment->phone_call_completed = false;
                    $appointment->hold_expires_at = null;
                    $appointment->confirmed_at = null;
                    $appointment->save();

                    $auditNewValues['status'] = AppointmentStatus::AWAITING_CALL->value;

                    AppointmentStatusHistory::query()->create([
                        'appointment_id' => $appointment->id,
                        'old_status' => AppointmentStatus::PENDING->value,
                        'new_status' => AppointmentStatus::AWAITING_CALL->value,
                        'changed_by_staff_user_id' => null,
                        'note' => 'خدمت نیازمند تماس پذیرش است؛ نوبت به‌صورت در انتظار تماس ثبت شد',
                    ]);

                    $this->writeBookingAuditLog($request, $patient, $appointment, $auditNewValues);

                    return ['appointment' => $appointment, 'payment' => null, 'requires_phone_call' => true];
                }

                if ((float) $appointment->final_price_snapshot <= 0.0) {
                    $appointment->status = AppointmentStatus::CONFIRMED;
                    $appointment->confirmed_at = now();
                    $appointment->hold_expires_at = null;
                    $appointment->save();

                    $auditNewValues['status'] = AppointmentStatus::CONFIRMED->value;

                    AppointmentStatusHistory::query()->create([
                        'appointment_id' => $appointment->id,
                        'old_status' => AppointmentStatus::PENDING->value,
                        'new_status' => AppointmentStatus::CONFIRMED->value,
                        'changed_by_staff_user_id' => null,
                        'note' => 'رزرو آنلاین با مبلغ نهایی صفر — تأیید خودکار',
                    ]);

                    $this->writeBookingAuditLog($request, $patient, $appointment, $auditNewValues);

                    return ['appointment' => $appointment, 'payment' => null, 'requires_phone_call' => false];
                }

                $payment = Payment::query()->firstOrCreate(
                    ['idempotency_key' => hash(
                        'sha256',
                        $appointment->id . '|' . $appointment->final_price_snapshot . '|' . $appointment->currency
                    )],
                    [
                        'appointment_id' => $appointment->id,
                        'gateway' => (string) config('payment.default_gateway', 'zarinpal'),
                        'amount' => (float) $appointment->final_price_snapshot,
                        'currency' => 'IRR',
                        'type' => ClinicSettings::isDepositOnly() ? 'deposit' : 'full',
                        'payment_method' => 'gateway',
                        'status' => PaymentStatus::PENDING->value,
                    ]
                );

                $this->writeBookingAuditLog($request, $patient, $appointment, $auditNewValues);

                return ['appointment' => $appointment, 'payment' => $payment, 'requires_phone_call' => false];
            });
        } catch (BookingDomainException $exception) {
            if ($referralPath !== null) {
                Storage::disk('private')->delete($referralPath);
            }

            throw ValidationException::withMessages([$exception->field() => $exception->getMessage()]);
        } catch (Throwable $exception) {
            // D-02 concurrency race: another identical request won the UNIQUE
            // idempotency_key constraint -> return the already-created appointment.
            if ($idempotencyKey !== null && $exception instanceof \Illuminate\Database\QueryException) {
                $existingAppointment = Appointment::query()
                    ->where('patient_id', $patient->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingAppointment !== null) {
                    if ($referralPath !== null) {
                        Storage::disk('private')->delete($referralPath);
                    }

                    return $this->idempotentReplayResponse($existingAppointment);
                }
            }

            if ($referralPath !== null) {
                Storage::disk('private')->delete($referralPath);
            }

            throw $exception;
        }

        /** @var Appointment $appointment */
        $appointment = $result['appointment'];

        if (($result['replay'] ?? false) === true) {
            if ($referralPath !== null) {
                Storage::disk('private')->delete($referralPath);
            }

            return $this->idempotentReplayResponse($appointment);
        }

        if (isset($result['error'])) {
            if ($referralPath !== null) {
                Storage::disk('private')->delete($referralPath);
            }

            return back()->withInput()->with('error', (string) $result['error']);
        }

        /** @var Payment|null $payment */
        $payment = $result['payment'] ?? null;

        if (($result['requires_phone_call'] ?? false) === true) {
            return redirect()->route('patient.appointments.index')
                ->with('success', 'درخواست نوبت شما ثبت شد. پذیرش تابان برای تأیید جزئیات و آمادگی اسکن با شما تماس می‌گیرد.');
        }

        if ($payment === null) {
            return redirect()->route('patient.appointments.index')
                ->with('success', 'نوبت شما با کد ' . $appointment->booking_code . ' ثبت و تأیید شد.');
        }

        // The pay endpoint is now POST-only (CSRF-protected form), so after
        // booking we send the patient to the payments list where the
        // «ادامه پرداخت» button submits the POST form.
        return redirect()->route('patient.payments.index')
            ->with('success', 'زمان انتخابی به مدت ' . Money::toPersianDigits($this->availability->holdMinutes())
                . ' دقیقه برای شما نگه داشته شد؛ برای تکمیل پرداخت روی دکمه «ادامه پرداخت» بزنید.');
    }

    /**
     * D-01: single place that writes the booking audit row (called from INSIDE
     * the booking DB::transaction).
     *
     * @param  array<string, mixed>  $newValues
     */
    private function writeBookingAuditLog(Request $request, Patient $patient, Appointment $appointment, array $newValues): void
    {
        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => $patient->id,
            'action' => 'appointment.booked_online',
            'auditable_type' => Appointment::class,
            'auditable_id' => $appointment->id,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'old_values' => null,
            'new_values' => $newValues,
        ]);
    }

    /**
     * D-02: a duplicate submission with the same idempotency_key returns the
     * already-created appointment instead of creating a second one.
     */
    private function idempotentReplayResponse(Appointment $appointment): RedirectResponse
    {
        $status = $this->appointmentStatusValue($appointment);

        $pendingPayment = Payment::query()
            ->where('appointment_id', $appointment->id)
            ->where('status', PaymentStatus::PENDING->value)
            ->latest('id')
            ->first();

        if ($status === AppointmentStatus::AWAITING_CALL->value) {
            return redirect()->route('patient.appointments.index')
                ->with('success', 'این درخواست قبلاً ثبت شده است (کد ' . $appointment->booking_code . '). پذیرش تابان برای تأیید جزئیات با شما تماس می‌گیرد.');
        }

        if ($pendingPayment !== null) {
            return redirect()->route('patient.payments.index')
                ->with('success', 'این نوبت قبلاً ثبت شده است (کد ' . $appointment->booking_code . ')؛ برای تکمیل پرداخت روی دکمه «ادامه پرداخت» بزنید.');
        }

        return redirect()->route('patient.appointments.index')
            ->with('success', 'این نوبت قبلاً با کد ' . $appointment->booking_code . ' ثبت شده است.');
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

        $device = $deviceId !== null
            ? \App\Models\Device::query()->whereKey($deviceId)->where('is_active', true)->first()
            : $this->availability->defaultDeviceFor($service, $branch);

        $dayInfo = $this->availability->rangesFor($service, $branch, $startsAt->copy()->startOfDay(), $doctorProfileId, $device?->id);

        if ($dayInfo['closed']) {
            return 'این روز تعطیل است؛ لطفاً روز دیگری را انتخاب کنید.';
        }

        if (! $this->availability->isWithinWorkingHours($service, $branch, $startsAt, $endsAt, $doctorProfileId, $device?->id)) {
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
     * website source) through the central cancellation service so pending
     * payments are cancelled, the discount quota is freed and the canonical
     * lock order is respected.
     */
    private function releaseOwnPendingHolds(int $patientId): void
    {
        $holds = Appointment::query()
            ->where('patient_id', $patientId)
            ->where('status', AppointmentStatus::PENDING->value)
            ->where('booking_source', 'website')
            ->get();

        foreach ($holds as $hold) {
            $this->cancellations->cancel($hold, [
                'staff_user_id' => null,
                'reason' => 'hold_replaced',
                'note' => 'رزرو جدید جایگزین درخواست ناتمام قبلی شد',
                'allowed_from' => [AppointmentStatus::PENDING->value],
                'audit_action' => 'appointment.cancelled',
                'patient_id' => $patientId,
                'delete_discount_redemptions' => true,
            ]);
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
        ?int $deviceId,
        ?\App\Models\Device $lockedDevice = null
    ): Appointment {
        $device = $lockedDevice ?? ($deviceId !== null
            ? \App\Models\Device::query()->whereKey($deviceId)->where('is_active', true)->first()
            : $this->availability->defaultDeviceFor($service, $branch));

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
