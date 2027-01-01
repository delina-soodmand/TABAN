<?php

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Payment gateway adapter for the TABAN patient panel.
 *
 * - Sandbox mode (config payment.sandbox = true AND APP_ENV local/testing):
 *   no external HTTP call is made. request() returns a fake authority and a
 *   redirect to the local simulator page patient.payments.sandbox; verify()
 *   trusts the simulator's Status=OK/NOK round-trip.
 * - Live mode: Zarinpal v4 REST API (request.json / verify.json). The merchant
 *   ID comes ONLY from config/payment.php (ZARINPAL_MERCHANT_ID in .env).
 *
 * The browser never sends an amount: request()/verify() always read
 * payments.amount from the database row and verify() NEVER falls back to the
 * local amount when the gateway response omits or corrupts it.
 *
 * verify() returns a structured status:
 *   - verified : gateway confirmed + verified amount matches payments.amount exactly
 *   - failed   : definite gateway decline / cancellation (money was not taken)
 *   - unknown  : timeout / network error / HTTP 5xx / invalid JSON / missing or
 *                mismatched verified amount -> needs retry or reconciliation;
 *                callers must NOT mark the payment failed or cancel the slot.
 *
 * Hardening notes (v2 Track 1):
 *   - C-04: every outgoing HTTP call uses an explicit connectTimeout() + timeout().
 *   - C-05: stored gateway_response payloads are sanitized to a small whitelist
 *           of bounded scalar fields (see sanitizeResponse()).
 *   - C-06: logs never contain request headers, merchant_id, mobile numbers or
 *           raw exception bodies — only correlation_id, payment_id, status and
 *           an error code.
 */
class PaymentGatewayManager
{
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_FAILED = 'failed';
    public const STATUS_UNKNOWN = 'unknown';

    /**
     * Whitelist of gateway response fields that may ever be persisted (C-05).
     */
    public const SAFE_RESPONSE_KEYS = [
        'code',
        'message',
        'ref_id',
        'card_pan',
        'fee',
        'amount',
        'status',
        'authority',
    ];

    private const MAX_SAFE_PAYLOAD_BYTES = 1200;

    public function gatewayName(): string
    {
        $name = trim((string) config('payment.default_gateway', 'zarinpal'));

        return $name !== '' ? $name : 'zarinpal';
    }

    public function isSandbox(): bool
    {
        return (bool) config('payment.sandbox', false) && app()->environment(['local', 'testing']);
    }

    /**
     * Public start-pay URL for an authority (used when reusing an active attempt).
     */
    public function startPayUrl(Payment $payment, string $authority): string
    {
        if ($this->isSandbox()) {
            return route('patient.payments.sandbox', ['payment' => $payment->id]);
        }

        return $this->baseUrl() . '/pg/StartPay/' . rawurlencode($authority);
    }

    /**
     * @return array{ok: bool, authority: ?string, redirect_url: ?string, error: ?string, error_code: ?string, correlation_id: string, raw: array<string, mixed>}
     */
    public function request(Payment $payment, string $callbackUrl): array
    {
        $correlationId = (string) Str::uuid();

        if ($this->isSandbox()) {
            $authority = 'SBX-' . Str::upper(Str::random(24));

            return [
                'ok' => true,
                'authority' => $authority,
                'redirect_url' => route('patient.payments.sandbox', ['payment' => $payment->id]),
                'error' => null,
                'error_code' => null,
                'correlation_id' => $correlationId,
                'raw' => $this->sanitizeResponse([
                    'status' => 'request_ok',
                    'authority' => $authority,
                ]),
            ];
        }

        return $this->zarinpalRequest($payment, $callbackUrl, $correlationId);
    }

    /**
     * @param  array<string, mixed>  $callback  e.g. ['Authority' => '...', 'Status' => 'OK']
     * @return array{status: string, ok: bool, ref_id: ?string, verified_amount: ?float, error: ?string, correlation_id: string, raw: array<string, mixed>}
     */
    public function verify(Payment $payment, array $callback = []): array
    {
        $correlationId = (string) Str::uuid();
        $authorityOverride = isset($callback['Authority']) ? trim((string) $callback['Authority']) : null;

        if ($this->isSandbox()) {
            $status = strtoupper(trim((string) ($callback['Status'] ?? '')));

            if (trim((string) $payment->authority) === '' && ($authorityOverride === null || $authorityOverride === '')) {
                return $this->result(self::STATUS_UNKNOWN, null, null, 'missing_authority', [
                    'status' => $status !== '' ? $status : 'missing_authority',
                ], $correlationId);
            }

            if ($status === 'OK') {
                $expectedAmount = $this->paymentAmountRial($payment);

                if ($expectedAmount === null) {
                    return $this->result(self::STATUS_UNKNOWN, null, null, 'invalid_payment_amount', [
                        'status' => $status,
                    ], $correlationId);
                }

                $refId = 'SBX' . Str::upper(Str::random(10));

                return $this->result(self::STATUS_VERIFIED, $refId, (float) $expectedAmount, null, [
                    'status' => 'OK',
                    'ref_id' => $refId,
                    'amount' => $expectedAmount,
                ], $correlationId);
            }

            if ($status === 'NOK') {
                // The local simulator explicitly reports a cancelled/failed payment.
                return $this->result(self::STATUS_FAILED, null, null, 'sandbox_status_not_ok', [
                    'status' => $status,
                ], $correlationId);
            }

            return $this->result(self::STATUS_UNKNOWN, null, null, 'sandbox_status_unexpected', [
                'status' => $status !== '' ? $status : 'missing',
            ], $correlationId);
        }

        return $this->zarinpalVerify($payment, $authorityOverride ?: null, $correlationId);
    }

    private function timeout(): int
    {
        $timeout = (int) config('payment.zarinpal.timeout_seconds', 20);

        return $timeout > 0 ? $timeout : 20;
    }

    private function connectTimeout(): int
    {
        $connect = (int) config('payment.zarinpal.connect_timeout_seconds', 5);

        if ($connect <= 0) {
            $connect = 5;
        }

        return min($connect, $this->timeout());
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('payment.zarinpal.base_url', 'https://payment.zarinpal.com'), '/');
    }

    private function merchantId(): string
    {
        return trim((string) config('payment.zarinpal.merchant_id', ''));
    }

    /**
     * Integer Rial amount stored on the payment row, or null when it is not a
     * valid positive number (never invent/fallback to another value).
     */
    private function paymentAmountRial(Payment $payment): ?int
    {
        $raw = $payment->amount;

        if (! is_numeric($raw)) {
            return null;
        }

        $rial = (int) round((float) $raw);

        return $rial > 0 ? $rial : null;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{status: string, ok: bool, ref_id: ?string, verified_amount: ?float, error: ?string, correlation_id: string, raw: array<string, mixed>}
     */
    private function result(string $status, ?string $refId, ?float $verifiedAmount, ?string $error, array $raw, string $correlationId): array
    {
        return [
            'status' => $status,
            'ok' => $status === self::STATUS_VERIFIED,
            'ref_id' => $refId,
            'verified_amount' => $verifiedAmount,
            'error' => $error,
            'correlation_id' => $correlationId,
            'raw' => $this->sanitizeResponse($raw),
        ];
    }

    /**
     * C-05: reduce any gateway payload to a bounded, flat whitelist of scalar
     * fields. Giant raw bodies, HTML, headers, tokens and any unknown keys are
     * dropped. Strings are tag-stripped and truncated; the final JSON payload
     * is bounded to roughly MAX_SAFE_PAYLOAD_BYTES.
     *
     * @param  array<string, mixed>  $extra  trusted values from our own flow (e.g. callback Authority/Status)
     * @return array<string, scalar|null>
     */
    public function sanitizeResponse(mixed $raw, array $extra = []): array
    {
        $raw = is_array($raw) ? $raw : [];
        $data = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $errors = is_array($raw['errors'] ?? null) ? $raw['errors'] : [];

        $candidate = static function (string $key) use ($data, $raw, $errors): mixed {
            if (array_key_exists($key, $data)) {
                return $data[$key];
            }

            if (array_key_exists($key, $raw)) {
                return $raw[$key];
            }

            if (array_key_exists($key, $errors)) {
                return $errors[$key];
            }

            return null;
        };

        $out = [];

        $code = $candidate('code');
        if ($code === null) {
            $code = $candidate('error_code');
        }
        if (is_int($code) || (is_string($code) && preg_match('/^-?\d+$/', $code) === 1)) {
            $out['code'] = (int) $code;
        } elseif (is_float($code)) {
            $out['code'] = (int) $code;
        }

        $message = $candidate('message');
        if ($message === null) {
            $message = $candidate('Message');
        }
        if (is_scalar($message) && trim((string) $message) !== '') {
            $out['message'] = $this->safeText((string) $message, 240);
        }

        $authority = $candidate('authority');
        if ($authority === null) {
            $authority = $candidate('Authority');
        }
        if (is_scalar($authority) && trim((string) $authority) !== '') {
            $out['authority'] = $this->safeText((string) $authority, 100);
        }

        $status = $candidate('status');
        if ($status === null) {
            $status = $candidate('Status');
        }
        if (is_scalar($status) && trim((string) $status) !== '') {
            $out['status'] = $this->safeText((string) $status, 24);
        }

        $refId = $candidate('ref_id');
        if ($refId !== null && (is_string($refId) || is_numeric($refId))) {
            $out['ref_id'] = $this->safeText((string) $refId, 64);
        }

        $cardPan = $candidate('card_pan');
        if ($cardPan !== null && (is_string($cardPan) || is_numeric($cardPan))) {
            $out['card_pan'] = $this->safeText((string) $cardPan, 32);
        }

        foreach (['fee', 'amount'] as $numericKey) {
            $value = $candidate($numericKey);

            if (is_numeric($value)) {
                $number = (float) $value;
                $out[$numericKey] = floor($number) === $number ? (int) $number : $number;
            }
        }

        // Trusted values from our own flow override/supply missing fields.
        foreach ($extra as $key => $value) {
            if (! in_array($key, self::SAFE_RESPONSE_KEYS, true) || $value === null) {
                continue;
            }

            if ($key === 'message') {
                $out[$key] = $this->safeText((string) $value, 240);
            } elseif ($key === 'authority') {
                $out[$key] = $this->safeText((string) $value, 100);
            } elseif ($key === 'status') {
                $out[$key] = $this->safeText((string) $value, 24);
            } elseif ($key === 'ref_id') {
                $out[$key] = $this->safeText((string) $value, 64);
            } elseif (in_array($key, ['code', 'fee', 'amount'], true) && is_numeric($value)) {
                $out[$key] = (int) $value;
            }
        }

        $out = array_intersect_key($out, array_flip(self::SAFE_RESPONSE_KEYS));

        // Final hard bound: drop/truncate message if the encoded payload is too large.
        $encoded = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($encoded !== false && strlen($encoded) > self::MAX_SAFE_PAYLOAD_BYTES) {
            unset($out['message']);
        }

        return $out;
    }

    private function safeText(string $value, int $maxLength): string
    {
        $plain = strip_tags($value);
        $plain = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $plain) ?? $plain;
        $plain = preg_replace('/\s+/u', ' ', $plain) ?? $plain;

        return mb_substr(trim($plain), 0, $maxLength);
    }

    /**
     * C-06: safe logging — only correlation id, payment id, status and error code.
     *
     * @param  array{correlation_id?: string, payment_id?: int|null, status?: string, error_code?: string}  $context
     */
    private function logGateway(string $level, string $message, array $context): void
    {
        $safe = [
            'correlation_id' => isset($context['correlation_id']) ? (string) $context['correlation_id'] : null,
            'payment_id' => isset($context['payment_id']) ? (int) $context['payment_id'] : null,
            'status' => isset($context['status']) ? (string) $context['status'] : null,
            'error_code' => isset($context['error_code']) ? (string) $context['error_code'] : null,
        ];

        Log::log($level, $message, $safe);
    }

    /**
     * @return array{ok: bool, authority: ?string, redirect_url: ?string, error: ?string, error_code: ?string, correlation_id: string, raw: array<string, mixed>}
     */
    private function zarinpalRequest(Payment $payment, string $callbackUrl, string $correlationId): array
    {
        $merchantId = $this->merchantId();

        if ($merchantId === '') {
            $this->logGateway('warning', 'payment.gateway.request_aborted', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
                'status' => 'failed',
                'error_code' => 'merchant_not_configured',
            ]);

            return [
                'ok' => false,
                'authority' => null,
                'redirect_url' => null,
                'error' => 'درگاه پرداخت آنلاین هنوز پیکربندی نشده است؛ لطفاً با پذیرش تابان تماس بگیرید.',
                'error_code' => 'merchant_not_configured',
                'correlation_id' => $correlationId,
                'raw' => [],
            ];
        }

        $amountRial = $this->paymentAmountRial($payment);

        if ($amountRial === null) {
            $this->logGateway('warning', 'payment.gateway.request_aborted', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
                'status' => 'failed',
                'error_code' => 'invalid_payment_amount',
            ]);

            return [
                'ok' => false,
                'authority' => null,
                'redirect_url' => null,
                'error' => 'مبلغ پرداخت معتبر نیست؛ لطفاً با پذیرش تابان تماس بگیرید.',
                'error_code' => 'invalid_payment_amount',
                'correlation_id' => $correlationId,
                'raw' => [],
            ];
        }

        $appointment = $payment->appointment;
        $mobile = '';

        try {
            $mobile = (string) ($appointment?->patient?->phone ?? '');
        } catch (Throwable) {
            $mobile = '';
        }

        try {
            $response = Http::connectTimeout($this->connectTimeout())
                ->timeout($this->timeout())
                ->acceptJson()
                ->asJson()
                ->post($this->baseUrl() . '/pg/v4/payment/request.json', [
                    'merchant_id' => $merchantId,
                    'amount' => $amountRial,
                    'currency' => 'IRR',
                    'callback_url' => $callbackUrl,
                    'description' => 'پرداخت نوبت آنلاین تابان — ' . ($appointment?->booking_code ?? ('#' . $payment->id)),
                    'metadata' => ['mobile' => $mobile],
                ]);

            $json = $response->json();
            $jsonArray = is_array($json) ? $json : [];
            $sanitized = $this->sanitizeResponse($jsonArray);
            $data = is_array($jsonArray['data'] ?? null) ? $jsonArray['data'] : [];
            $code = isset($data['code']) && is_numeric($data['code']) ? (int) $data['code'] : null;
            $authority = isset($data['authority']) && is_string($data['authority']) ? $data['authority'] : null;

            if ($code === 100 && $authority !== null && $authority !== '') {
                return [
                    'ok' => true,
                    'authority' => $authority,
                    'redirect_url' => $this->baseUrl() . '/pg/StartPay/' . rawurlencode($authority),
                    'error' => null,
                    'error_code' => null,
                    'correlation_id' => $correlationId,
                    'raw' => $sanitized,
                ];
            }

            $this->logGateway('warning', 'payment.gateway.request_rejected', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
                'status' => 'failed',
                'error_code' => 'gateway_code_' . (string) $code,
            ]);

            return [
                'ok' => false,
                'authority' => null,
                'redirect_url' => null,
                'error' => 'درگاه پرداخت درخواست را نپذیرفت (کد ' . (string) $code . ').',
                'error_code' => 'gateway_code_' . (string) $code,
                'correlation_id' => $correlationId,
                'raw' => $sanitized,
            ];
        } catch (Throwable) {
            $this->logGateway('warning', 'payment.gateway.request_failed', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
                'status' => 'failed',
                'error_code' => 'transport_error',
            ]);

            return [
                'ok' => false,
                'authority' => null,
                'redirect_url' => null,
                'error' => 'ارتباط با درگاه پرداخت برقرار نشد؛ لطفاً دوباره تلاش کنید.',
                'error_code' => 'transport_error',
                'correlation_id' => $correlationId,
                'raw' => [],
            ];
        }
    }

    /**
     * Verify a payment with Zarinpal and return a structured result.
     *
     * @return array{status: string, ok: bool, ref_id: ?string, verified_amount: ?float, error: ?string, correlation_id: string, raw: array<string, mixed>}
     */
    private function zarinpalVerify(Payment $payment, ?string $authorityOverride, string $correlationId): array
    {
        $merchantId = $this->merchantId();

        if ($merchantId === '') {
            // We cannot tell whether the money was taken; needs reconciliation, not a failure.
            return $this->result(self::STATUS_UNKNOWN, null, null, 'merchant_not_configured', [
                'status' => 'merchant_not_configured',
            ], $correlationId);
        }

        $authority = trim((string) ($authorityOverride ?? $payment->authority));

        if ($authority === '') {
            // C-03: missing authority is ambiguous, never a definitive failure.
            return $this->result(self::STATUS_UNKNOWN, null, null, 'missing_authority', [
                'status' => 'missing_authority',
            ], $correlationId);
        }

        $expectedAmount = $this->paymentAmountRial($payment);

        if ($expectedAmount === null) {
            return $this->result(self::STATUS_UNKNOWN, null, null, 'invalid_payment_amount', [
                'status' => 'invalid_payment_amount',
            ], $correlationId);
        }

        try {
            $response = Http::connectTimeout($this->connectTimeout())
                ->timeout($this->timeout())
                ->acceptJson()
                ->asJson()
                ->post($this->baseUrl() . '/pg/v4/payment/verify.json', [
                    'merchant_id' => $merchantId,
                    'amount' => $expectedAmount,
                    'authority' => $authority,
                ]);
        } catch (Throwable) {
            $this->logGateway('warning', 'payment.gateway.verify_failed', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
                'status' => self::STATUS_UNKNOWN,
                'error_code' => 'transport_error',
            ]);

            return $this->result(self::STATUS_UNKNOWN, null, null, 'gateway_unreachable', [
                'status' => 'gateway_unreachable',
            ], $correlationId);
        }

        // 5xx: the gateway may or may not have verified the payment. Never treat as failed.
        if ($response->serverError()) {
            $this->logGateway('warning', 'payment.gateway.verify_http_error', [
                'correlation_id' => $correlationId,
                'payment_id' => $payment->id,
                'status' => self::STATUS_UNKNOWN,
                'error_code' => 'gateway_http_' . $response->status(),
            ]);

            return $this->result(self::STATUS_UNKNOWN, null, null, 'gateway_http_' . $response->status(), [
                'status' => 'http_' . $response->status(),
            ], $correlationId);
        }

        $json = $response->json();

        if (! is_array($json)) {
            return $this->result(self::STATUS_UNKNOWN, null, null, 'invalid_gateway_response', [
                'status' => 'invalid_json',
            ], $correlationId);
        }

        $sanitized = $this->sanitizeResponse($json, ['authority' => $authority]);
        $data = is_array($json['data'] ?? null) ? $json['data'] : [];
        $code = isset($data['code']) && is_numeric($data['code']) ? (int) $data['code'] : null;

        // 100 = verified, 101 = already verified
        if (in_array($code, [100, 101], true)) {
            $refId = isset($data['ref_id']) && (is_string($data['ref_id']) || is_numeric($data['ref_id']))
                ? (string) $data['ref_id']
                : null;

            // Hardening: NEVER fall back to the local payment amount when the
            // gateway response omits/breaks the verified amount.
            if (! array_key_exists('amount', $data) || ! is_numeric($data['amount'])) {
                return $this->result(self::STATUS_UNKNOWN, $refId, null, 'verified_amount_missing', $sanitized, $correlationId);
            }

            $verifiedAmount = (float) $data['amount'];

            if (abs($verifiedAmount - (float) $expectedAmount) > 0.01) {
                return $this->result(self::STATUS_UNKNOWN, $refId, $verifiedAmount, 'amount_mismatch', $sanitized, $correlationId);
            }

            return $this->result(self::STATUS_VERIFIED, $refId, $verifiedAmount, null, $sanitized, $correlationId);
        }

        // Definite gateway decline: Zarinpal sends HTTP 4xx (or an errors object)
        // with a negative numeric error code, e.g. -51 (payment not found).
        if ($code !== null && $code !== 0) {
            return $this->result(self::STATUS_FAILED, null, null, 'verify_failed_code_' . $code, $sanitized, $correlationId);
        }

        $errorCode = null;

        if (is_array($json['errors'] ?? null)) {
            $errors = $json['errors'];

            if (isset($errors['code']) && is_numeric($errors['code'])) {
                $errorCode = (int) $errors['code'];
            } elseif (isset($errors['error_code']) && is_numeric($errors['error_code'])) {
                $errorCode = (int) $errors['error_code'];
            }
        }

        // 408 (timeout) / 429 (rate limit) are transient, not a definitive failure.
        if (in_array($response->status(), [408, 429], true)) {
            return $this->result(self::STATUS_UNKNOWN, null, null, 'gateway_http_' . $response->status(), $sanitized, $correlationId);
        }

        if ($response->clientError() || $errorCode !== null) {
            return $this->result(
                self::STATUS_FAILED,
                null,
                null,
                'verify_failed' . ($errorCode !== null ? '_code_' . $errorCode : ''),
                $sanitized,
                $correlationId
            );
        }

        if (! $response->successful()) {
            return $this->result(self::STATUS_UNKNOWN, null, null, 'gateway_http_' . $response->status(), $sanitized, $correlationId);
        }

        return $this->result(self::STATUS_UNKNOWN, null, null, 'unexpected_gateway_response', $sanitized, $correlationId);
    }
}
