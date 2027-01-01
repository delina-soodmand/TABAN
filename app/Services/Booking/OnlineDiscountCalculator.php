<?php

namespace App\Services\Booking;

use App\Models\Appointment;
use App\Models\Discount;
use App\Models\DiscountRedemption;
use App\Models\Patient;
use App\Models\Service;
use App\Support\ClinicSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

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
     * @return array{percent: float, amount: float, final: float, rule: Discount|null, deposit_only: bool}
     */
    public function calculate(Service $service, ?Patient $patient = null): array
    {
        // Real clinic rule (payment_mode = deposit_only): the online patient only
        // pays the fixed booking deposit. No online discount is calculated, shown
        // or recorded, so the payable amount is exactly services.deposit_amount.
        if (ClinicSettings::isDepositOnly()) {
            return [
                'percent' => 0.0,
                'amount' => 0.0,
                'final' => max(0.0, (float) $service->deposit_amount),
                'rule' => null,
                'deposit_only' => true,
            ];
        }

        $percent = $this->availability->onlineDiscountPercent($service);
        $base = max(0.0, (float) $service->price);

        $rule = $this->matchingRule($service);

        // Atomic quota check: when we are inside a DB transaction (booking flow),
        // lock the discount row FIRST so two concurrent bookings can never both
        // read usage_count < usage_limit and oversubscribe the quota. Locking the
        // rule row serializes every usage_limit / per_patient_limit check for that
        // discount until the appointment + redemption row are committed.
        if ($rule !== null) {
            if (DB::transactionLevel() > 0) {
                $lockedRule = Discount::query()->whereKey($rule->id)->lockForUpdate()->first();

                if ($lockedRule === null || ! $lockedRule->is_active) {
                    $rule = null;
                } else {
                    $rule = $lockedRule;
                }
            }
        }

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
            'deposit_only' => false,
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
     *
     * The appointments table has no discount_id snapshot column, so the rule is
     * resolved from the appointment's discount_source / discount_percent and the
     * service scope. If the rule has since been deactivated or expired we still
     * record the redemption against the historical rule (graceful fallback) and
     * never crash the payment callback. (A discount_id snapshot on appointments
     * is documented as a future schema enhancement in the hardening README.)
     */
    public function ensureRecordedForAppointment(Appointment $appointment): void
    {
        try {
            if ($appointment->discount_source !== 'online_booking' || (float) $appointment->discount_amount <= 0.0) {
                return;
            }

            $exists = DiscountRedemption::query()
                ->where('appointment_id', $appointment->id)
                ->exists();

            if ($exists) {
                return;
            }

            $service = $appointment->service;

            if ($service === null && $appointment->service_id !== null) {
                $service = Service::withTrashed()->whereKey($appointment->service_id)->first();
            }

            if ($service === null) {
                return;
            }

            $patient = $appointment->patient;

            if ($patient === null && $appointment->patient_id !== null) {
                $patient = Patient::withTrashed()->whereKey($appointment->patient_id)->first();
            }

            if ($patient === null) {
                return;
            }

            $rule = $this->matchingRule($service) ?? $this->matchingHistoricalRule($service, $appointment);

            if ($rule === null) {
                return;
            }

            $this->record($rule, $appointment, $patient);
        } catch (Throwable $exception) {
            // Recording the redemption is secondary to the payment itself; never
            // fail the callback because of a stale/removed discount rule.
            Log::warning('Online discount redemption could not be recorded', [
                'appointment_id' => $appointment->id ?? null,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Fallback lookup when the rule is no longer active / in window: match the
     * historical rule by scope (service/category) and, when possible, by its
     * percentage value equal to the appointment's discount_percent snapshot.
     */
    private function matchingHistoricalRule(Service $service, Appointment $appointment): ?Discount
    {
        $candidates = Discount::query()
            ->where('applies_to', 'online_booking')
            ->whereNull('code')
            ->where(function (Builder $q) use ($service): void {
                $q->whereNull('service_id')->orWhere('service_id', $service->id);
            })
            ->where(function (Builder $q) use ($service): void {
                $q->whereNull('service_category_id')
                    ->orWhere('service_category_id', $service->service_category_id);
            })
            ->orderByDesc('is_active')
            ->orderByDesc('id')
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $snapshotPercent = (float) ($appointment->discount_percent ?? 0.0);

        if ($snapshotPercent > 0.0) {
            $matched = $candidates->first(static function (Discount $candidate) use ($snapshotPercent): bool {
                return $candidate->discount_type === 'percentage'
                    && abs((float) $candidate->value - $snapshotPercent) <= 0.01;
            });

            if ($matched !== null) {
                return $matched;
            }
        }

        return $candidates->first();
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
