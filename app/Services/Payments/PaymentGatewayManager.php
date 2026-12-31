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
 * payments.amount from the database row.
 */
class PaymentGatewayManager
{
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
     * @return array{ok: bool, authority: ?string, redirect_url: ?string, error: ?string, raw: array<string, mixed>}
     */
    public function request(Payment $payment, string $callbackUrl): array
    {
        if ($this->isSandbox()) {
            $authority = 'SBX-' . Str::upper(Str::random(24));

            return [
                'ok' => true,
                'authority' => $authority,
                'redirect_url' => route('patient.payments.sandbox', ['payment' => $payment->id]),
                'error' => null,
                'raw' => ['mode' => 'sandbox', 'authority' => $authority],
            ];
        }

        return $this->zarinpalRequest($payment, $callbackUrl);
    }

    /**
     * @param  array<string, mixed>  $callback  e.g. ['Authority' => '...', 'Status' => 'OK']
     * @return array{ok: bool, ref_id: ?string, verified_amount: ?float, error: ?string, raw: array<string, mixed>}
     */
    public function verify(Payment $payment, array $callback = []): array
    {
        if ($this->isSandbox()) {
            $status = strtoupper(trim((string) ($callback['Status'] ?? '')));

            if ($status !== 'OK') {
                return [
                    'ok' => false,
                    'ref_id' => null,
                    'verified_amount' => null,
                    'error' => 'sandbox_status_not_ok',
                    'raw' => ['mode' => 'sandbox', 'status' => $status],
                ];
            }

            $refId = 'SBX' . Str::upper(Str::random(10));

            return [
                'ok' => true,
                'ref_id' => $refId,
                'verified_amount' => (float) $payment->amount,
                'error' => null,
                'raw' => ['mode' => 'sandbox', 'status' => 'OK', 'ref_id' => $refId],
            ];
        }

        return $this->zarinpalVerify($payment);
    }

    private function timeout(): int
    {
        $timeout = (int) config('payment.zarinpal.timeout_seconds', 20);

        return $timeout > 0 ? $timeout : 20;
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
     * @return array{ok: bool, authority: ?string, redirect_url: ?string, error: ?string, raw: array<string, mixed>}
     */
    private function zarinpalRequest(Payment $payment, string $callbackUrl): array
    {
        $merchantId = $this->merchantId();

        if ($merchantId === '') {
            Log::warning('ZARINPAL_MERCHANT_ID is not configured; live payment request aborted.');

            return [
                'ok' => false,
                'authority' => null,
                'redirect_url' => null,
                'error' => 'درگاه پرداخت آنلاین هنوز پیکربندی نشده است؛ لطفاً با پذیرش تابان تماس بگیرید.',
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
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->asJson()
                ->post($this->baseUrl() . '/pg/v4/payment/request.json', [
                    'merchant_id' => $merchantId,
                    'amount' => (int) round((float) $payment->amount),
                    'currency' => 'IRR',
                    'callback_url' => $callbackUrl,
                    'description' => 'پرداخت نوبت آنلاین تابان — ' . ($appointment?->booking_code ?? ('#' . $payment->id)),
                    'metadata' => ['mobile' => $mobile],
                ]);

            $json = $response->json();
            $jsonArray = is_array($json) ? $json : [];
            $data = is_array($jsonArray['data'] ?? null) ? $jsonArray['data'] : [];
            $code = isset($data['code']) ? (int) $data['code'] : null;
            $authority = isset($data['authority']) && is_string($data['authority']) ? $data['authority'] : null;

            if ($code === 100 && $authority !== null && $authority !== '') {
                return [
                    'ok' => true,
                    'authority' => $authority,
                    'redirect_url' => $this->baseUrl() . '/pg/StartPay/' . $authority,
                    'error' => null,
                    'raw' => $jsonArray,
                ];
            }

            return [
                'ok' => false,
                'authority' => null,
                'redirect_url' => null,
                'error' => 'درگاه پرداخت درخواست را نپذیرفت (کد ' . (string) $code . ').',
                'raw' => $jsonArray,
            ];
        } catch (Throwable $exception) {
            Log::warning('Zarinpal payment request failed', ['message' => $exception->getMessage()]);

            return [
                'ok' => false,
                'authority' => null,
                'redirect_url' => null,
                'error' => 'ارتباط با درگاه پرداخت برقرار نشد؛ لطفاً دوباره تلاش کنید.',
                'raw' => [],
            ];
        }
    }

    /**
     * @return array{ok: bool, ref_id: ?string, verified_amount: ?float, error: ?string, raw: array<string, mixed>}
     */
    private function zarinpalVerify(Payment $payment): array
    {
        $merchantId = $this->merchantId();

        if ($merchantId === '') {
            return [
                'ok' => false,
                'ref_id' => null,
                'verified_amount' => null,
                'error' => 'merchant_not_configured',
                'raw' => [],
            ];
        }

        $authority = (string) $payment->authority;

        if ($authority === '') {
            return [
                'ok' => false,
                'ref_id' => null,
                'verified_amount' => null,
                'error' => 'missing_authority',
                'raw' => [],
            ];
        }

        try {
            $response = Http::timeout($this->timeout())
                ->acceptJson()
                ->asJson()
                ->post($this->baseUrl() . '/pg/v4/payment/verify.json', [
                    'merchant_id' => $merchantId,
                    'amount' => (int) round((float) $payment->amount),
                    'authority' => $authority,
                ]);

            $json = $response->json();
            $jsonArray = is_array($json) ? $json : [];
            $data = is_array($jsonArray['data'] ?? null) ? $jsonArray['data'] : [];
            $code = isset($data['code']) ? (int) $data['code'] : null;

            // 100 = verified, 101 = already verified
            if (in_array($code, [100, 101], true)) {
                return [
                    'ok' => true,
                    'ref_id' => isset($data['ref_id']) ? (string) $data['ref_id'] : null,
                    'verified_amount' => isset($data['amount']) && is_numeric($data['amount'])
                        ? (float) $data['amount']
                        : (float) $payment->amount,
                    'error' => null,
                    'raw' => $jsonArray,
                ];
            }

            return [
                'ok' => false,
                'ref_id' => null,
                'verified_amount' => null,
                'error' => 'verify_failed_code_' . (string) $code,
                'raw' => $jsonArray,
            ];
        } catch (Throwable $exception) {
            Log::warning('Zarinpal verify failed', ['message' => $exception->getMessage()]);

            return [
                'ok' => false,
                'ref_id' => null,
                'verified_amount' => null,
                'error' => 'gateway_unreachable',
                'raw' => [],
            ];
        }
    }
}
