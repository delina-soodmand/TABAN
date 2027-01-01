<?php

namespace App\Services\Booking;

use App\Models\Appointment;
use App\Models\CancellationPolicy;
use App\Models\Service;
use App\Support\ClinicSettings;
use App\Support\JalaliDate;
use App\Support\Money;
use Carbon\Carbon;

/**
 * Turns Appointment models into the exact view-model objects the
 * patient/*.blade.php templates read (see README-PATIENT.md §2).
 */
class AppointmentPresenter
{
    public function __construct(private readonly SlotAvailability $availability)
    {
    }

    public function cancellationDeadlineHours(Appointment $appointment): int
    {
        $service = $appointment->service;

        if ($service !== null && $service->cancellation_deadline_hours !== null) {
            return max(0, (int) $service->cancellation_deadline_hours);
        }

        $policy = $appointment->cancellation_policy ?: CancellationPolicy::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($policy !== null) {
            return max(0, (int) $policy->free_cancellation_before_hours);
        }

        return 24;
    }

    public function statusValue(Appointment $appointment): string
    {
        $status = $appointment->status;

        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }

    /**
     * Common view object for appointment cards (dashboard + appointments index).
     */
    public function common(Appointment $appointment): object
    {
        $appointment->loadMissing([
            'service' => static fn ($q) => $q->withTrashed(),
            'clinic_branch',
            'doctor_profile.staff_user',
            'cancellation_policy',
        ]);

        $statusValue = $this->statusValue($appointment);
        $deadlineHours = $this->cancellationDeadlineHours($appointment);
        $service = $appointment->service;

        return (object) [
            'id' => $appointment->id,
            'booking_code' => $appointment->booking_code,
            'service_name' => $service->name ?? 'خدمت تصویربرداری',
            'date_label' => JalaliDate::label($appointment->starts_at, 'l j F Y'),
            'time_label' => JalaliDate::time($appointment->starts_at) . ' تا ' . JalaliDate::time($appointment->ends_at),
            'branch_name' => $appointment->clinic_branch->name ?? 'شعبه مرکزی تابان',
            'doctor_name' => $appointment->doctor_profile?->staff_user?->name,
            'status' => $appointment->status,
            'referral_tracking_code' => $appointment->referral_tracking_code,
            'referring_doctor_name' => $appointment->referring_doctor_name,
            'can_cancel' => $this->canCancel($appointment, $statusValue, $deadlineHours),
            'cancel_policy' => $this->cancelPolicyText($appointment, $statusValue, $deadlineHours),
            'has_result' => (int) ($appointment->published_records_count ?? 0) > 0,
        ];
    }

    /**
     * Dashboard "next appointment" card (adds countdown, date tile and prep list).
     */
    public function forDashboard(Appointment $appointment): object
    {
        $appointment->loadMissing(['device', 'service' => static fn ($q) => $q->withTrashed(), 'service.service_category']);
        $base = $this->common($appointment);
        $service = $appointment->service;

        $durationMinutes = (int) ($service->duration_minutes ?? 0);
        $serviceNote = 'مدت تقریبی: ' . Money::toPersianDigits($durationMinutes) . ' دقیقه';

        if ($appointment->device !== null && $appointment->device->name) {
            $serviceNote .= ' · ' . $appointment->device->name;
        }

        $prepItems = $this->prepItems($service);

        $base->service_note = $serviceNote;
        $base->day_number = function_exists('verta')
            ? Money::toPersianDigits(verta($appointment->starts_at)->format('j'))
            : Money::toPersianDigits($appointment->starts_at->format('d'));
        $base->month_label = function_exists('verta')
            ? (string) verta($appointment->starts_at)->format('F')
            : $appointment->starts_at->format('m');
        $base->countdown = $this->countdown($appointment->starts_at);
        $base->requires_referral = (bool) ($service->requires_referral ?? false);
        $base->requires_form = (bool) ($service->requires_extra_info_form ?? false);
        $base->prep_items = $prepItems;
        $base->prep_note = $this->isMri($service)
            ? 'اگر باردار هستید یا امکان بارداری دارید، قبل از ورود به اتاق MRI به پذیرش اطلاع دهید.'
            : null;

        return $base;
    }

    /**
     * Small card for a secondary "awaiting_call" request on the dashboard.
     */
    public function forAwaitingCall(Appointment $appointment): object
    {
        $base = $this->common($appointment);

        $base->phone_note = 'پذیرش تابان تا پایان امروز برای تأیید جزئیات و آمادگی این نوبت با شما تماس میگیرد.';

        return $base;
    }

    /**
     * @return array<int, string>
     */
    public function prepItems(?Service $service): array
    {
        $raw = trim((string) ($service->prep_instructions ?? ''));

        if ($raw !== '') {
            $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
            $items = array_values(array_filter(array_map('trim', $lines), static fn (string $line): bool => $line !== ''));

            if ($items !== []) {
                return $items;
            }
        }

        return [
            'لطفاً ۱۵ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.',
            'کارت ملی و در صورت وجود، برگه نسخه / ارجاع پزشک را همراه داشته باشید.',
            'لباس بدون فلز (زیپ، دکمه فلزی یا آینه) بپوشید؛ جواهرات و ساعت را در خانه بگذارید.',
            'اگر سابقه جراحی، پروتز یا پیچ فلزی دارید، حتماً به تکنسین اطلاع دهید.',
            'داروهای جاری خود را طبق معمول مصرف کنید و در صورت نیاز به ناشتایی با پذیرش هماهنگ کنید.',
        ];
    }

    private function canCancel(Appointment $appointment, string $status, int $deadlineHours): bool
    {
        // Real clinic rule: online cancellation/refund is disabled for patients;
        // they must call reception (allow_patient_cancellation = false by default).
        if (! ClinicSettings::allowPatientCancellation()) {
            return false;
        }

        if (! in_array($status, ['pending', 'awaiting_call', 'confirmed'], true)) {
            return false;
        }

        if ($appointment->starts_at === null || $appointment->starts_at->isPast()) {
            return false;
        }

        if ($status === 'pending' && $appointment->hold_expires_at !== null && $appointment->hold_expires_at->isPast()) {
            return false;
        }

        if (in_array($status, ['pending', 'awaiting_call'], true)) {
            return true;
        }

        return now()->lte($appointment->starts_at->copy()->subHours($deadlineHours));
    }

    private function cancelPolicyText(Appointment $appointment, string $status, int $deadlineHours): string
    {
        if (! ClinicSettings::allowPatientCancellation()) {
            return 'لغو نوبت و استرداد وجه به‌صورت آنلاین فعال نیست؛ برای هماهنگی با پذیرش کلینیک به شماره '
                . ClinicSettings::clinicPhonePersian() . ' تماس بگیرید.';
        }

        if (in_array($status, ['pending', 'awaiting_call'], true)) {
            return 'این درخواست هنوز نهایی نشده و لغو آن رایگان است.';
        }

        if ($appointment->starts_at === null) {
            return '';
        }

        $deadline = $appointment->starts_at->copy()->subHours($deadlineHours);

        return 'لغو رایگان تا ' . Money::toPersianDigits($deadlineHours) . ' ساعت قبل از نوبت (تا '
            . JalaliDate::label($deadline, 'l j F') . '، ساعت ' . JalaliDate::time($deadline) . ').';
    }

    private function countdown(Carbon $startsAt): string
    {
        $today = now()->startOfDay();
        $target = $startsAt->copy()->startOfDay();
        $diff = (int) $today->diffInDays($target, false);

        if ($diff <= 0) {
            return 'امروز';
        }

        if ($diff === 1) {
            return 'فردا';
        }

        return Money::toPersianDigits($diff) . ' روز دیگر';
    }

    private function isMri(?Service $service): bool
    {
        if ($service === null) {
            return false;
        }

        $haystack = mb_strtolower((string) $service->name . ' ' . (string) $service->code);

        return str_contains($haystack, 'ام‌آر‌آی')
            || str_contains($haystack, 'ام آر آی')
            || str_contains($haystack, 'mri');
    }
}
