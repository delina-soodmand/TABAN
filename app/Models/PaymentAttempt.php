<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One gateway payment attempt (C-01 / C-02 / J-04).
 *
 * Every call to the payment gateway creates an `initiating` row BEFORE the
 * HTTP request (committed outside the transaction), then moves it to
 * `pending` with the gateway authority, and finally to a terminal state
 * (`paid`, `failed`, `expired`) or `unknown` when the gateway outcome is
 * ambiguous and must be reconciled later.
 *
 * @property int $id
 * @property int $payment_id
 * @property string|null $idempotency_key
 * @property string|null $gateway
 * @property string|null $authority
 * @property string $amount
 * @property string $status
 * @property Carbon|null $expires_at
 * @property array|null $gateway_response
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property Payment $payment
 */
class PaymentAttempt extends Model
{
    public const STATUS_INITIATING = 'initiating';
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_FAILED = 'failed';
    public const STATUS_UNKNOWN = 'unknown';
    public const STATUS_EXPIRED = 'expired';

    /** Statuses that still may go through the gateway to completion. */
    public const ACTIVE_STATUSES = [
        self::STATUS_INITIATING,
        self::STATUS_PENDING,
    ];

    protected $table = 'payment_attempts';

    protected $casts = [
        'payment_id' => 'int',
        'amount' => 'decimal:0',
        'expires_at' => 'datetime',
        'gateway_response' => 'json',
    ];

    protected $fillable = [
        'payment_id',
        'idempotency_key',
        'gateway',
        'authority',
        'amount',
        'status',
        'expires_at',
        'gateway_response',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function isActive(): bool
    {
        if (! in_array((string) $this->status, self::ACTIVE_STATUSES, true)) {
            return false;
        }

        return $this->expires_at === null || $this->expires_at->isFuture();
    }

    public function statusValue(): string
    {
        $status = $this->status;

        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }
}
