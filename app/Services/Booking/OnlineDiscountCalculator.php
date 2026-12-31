<?php

namespace App\Services\Booking;

use App\Models\Appointment;
use App\Models\Discount;
use App\Models\DiscountRedemption;
use App\Models\Patient;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;

/**
 * 100% server-side pricing for online bookings.
 *
 * Sources (see README-PATIENT.md §6):
 *   1. services.online_discount_percent (per-service override, may be null)
 *   2. clinic_settings.online_booking_discount_percent (seeded 20)
 *   3. discounts row with code = null, applies_to = online_booking (seeded 20%)
 *      which may carry usage_limit / max_discount_amount / min_order_amount /
 *      per_patient_limit and is recorded in discount_redemptions.
 *
 * The browser never sends a price or a discount amount.
 */
class OnlineDiscountCalculator
{
    public function __construct(private readonly SlotAvailability $availability)
    {
    }

    /**
     * @return array{percent: float, amount: float, final: float, rule: Discount|null}
     */
    public function calculate(Service $service, ?Patient $patient = null): array
    {
        $percent = $this->availability->onlineDiscountPercent($service);
        $base = max(0.0, (float) $service->price);

        $rule = $this->matchingRule($service);

        if ($rule !== null) {
            if ($rule->discount_type === 'percentage' && $service->online_discount_percent === null) {
                $percent = max(0.0, min(100.0, (float) $rule->value));
            }

            if ($rule->usage_limit !== null) {
                $used = DiscountRedemption::query()->where('discount_id', $rule->id)->count();

                if ($used >= (int) $rule->usage_limit) {
                    $rule = null;
                }
            }

            if ($rule !== null && $patient !== null && $rule->per_patient_limit !== null) {
                $usedByPatient = DiscountRedemption::query()
                    ->where('discount_id', $rule->id)
                    ->where('patient_id', $patient->id)
                    ->count();

                if ($usedByPatient >= (int) $rule->per_patient_limit) {
                    $rule = null;
                }
            }
        }

        $amount = round($base * $percent / 100);

        if ($rule !== null) {
            if ($rule->min_order_amount !== null && $base < (float) $rule->min_order_amount) {
                $amount = 0.0;
            }

            if ($rule->max_discount_amount !== null) {
                $amount = min($amount, (float) $rule->max_discount_amount);
            }
        }

        $amount = max(0.0, min($base, (float) $amount));
        $final = max(0.0, $base - $amount);

        return [
            'percent' => $percent,
            'amount' => $amount,
            'final' => $final,
            'rule' => $rule,
        ];
    }

    /**
     * Records the discount redemption (idempotent on discount_id + appointment_id).
     */
    public function record(?Discount $rule, Appointment $appointment, Patient $patient): void
    {
        if ($rule === null || (float) $appointment->discount_amount <= 0.0) {
            return;
        }

        DiscountRedemption::query()->firstOrCreate(
            [
                'discount_id' => $rule->id,
                'appointment_id' => $appointment->id,
            ],
            [
                'patient_id' => $patient->id,
                'discount_amount' => (float) $appointment->discount_amount,
                'redeemed_at' => now(),
            ]
        );
    }

    /**
     * Makes sure a paid/confirmed online appointment has its redemption row.
     */
    public function ensureRecordedForAppointment(Appointment $appointment): void
    {
        if ($appointment->discount_source !== 'online_booking' || (float) $appointment->discount_amount <= 0.0) {
            return;
        }

        $service = $appointment->service;

        if ($service === null) {
            return;
        }

        $patient = $appointment->patient;

        if ($patient === null) {
            return;
        }

        $rule = $this->matchingRule($service);

        if ($rule === null) {
            return;
        }

        $exists = DiscountRedemption::query()
            ->where('appointment_id', $appointment->id)
            ->exists();

        if ($exists) {
            return;
        }

        $this->record($rule, $appointment, $patient);
    }

    private function matchingRule(Service $service): ?Discount
    {
        return Discount::query()
            ->where('applies_to', 'online_booking')
            ->whereNull('code')
            ->where('is_active', true)
            ->where(function (Builder $q): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function (Builder $q): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            })
            ->where(function (Builder $q) use ($service): void {
                $q->whereNull('service_id')->orWhere('service_id', $service->id);
            })
            ->where(function (Builder $q) use ($service): void {
                $q->whereNull('service_category_id')
                    ->orWhere('service_category_id', $service->service_category_id);
            })
            ->orderByDesc('id')
            ->first();
    }
}
