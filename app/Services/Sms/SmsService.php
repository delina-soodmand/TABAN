<?php

namespace App\Services\Sms;

use App\Support\JalaliDate;
use Illuminate\Support\Facades\Log;

/**
 * TABAN SMS gateway abstraction.
 *
 * Driver is read from config('services.sms.driver') with a safe fallback to
 * env('SMS_DRIVER', 'log').
 *
 * Honesty rule:
 *   - local/testing + "log": writes the OTP to storage/logs/laravel.log so the
 *     login flow can be tested on WAMP, and returns ok=true.
 *   - production + "log"/empty/unconfigured: NEVER pretends the SMS was sent.
 *     Logs a warning and returns ok=false with a clear Persian error.
 *   - kavenegar / melipayamak / ghasedak: clean plug-in stubs. Add the clinic's
 *     API key later and implement the HTTP call in the matching sendVia*()
 *     method (10-minute change).
 *
 * Every public method returns the same structured array:
 *   ['ok' => bool, 'driver' => string, 'provider_message_id' => ?string, 'error' => ?string]
 */
class SmsService
{
    public const DRIVER_LOG = 'log';
    public const DRIVER_KAVENEGAR = 'kavenegar';
    public const DRIVER_MELIPAYAMAK = 'melipayamak';
    public const DRIVER_GHASEDAK = 'ghasedak';

    /** The 4 real clinic SMS scenarios. */
    public const SCENARIOS = [
        'otp_login',
        'appointment_confirmed',
        'appointment_reminder_24h',
        'result_ready',
    ];

    public const OTP_TTL_MINUTES = 2;

    public const ERROR_NOT_CONFIGURED = 'سامانه پیامکی واقعی پیکربندی نشده است.';

    /**
     * Resolved driver name (lower-case). Never returns an empty string.
     */
    public function driver(): string
    {
        $configured = config('services.sms.driver');

        if (! is_string($configured) || trim($configured) === '') {
            $configured = env('SMS_DRIVER', self::DRIVER_LOG);
        }

        $driver = strtolower(trim((string) $configured));

        return $driver === '' ? self::DRIVER_LOG : $driver;
    }

    /**
     * Honest check: is a REAL clinic SMS provider configured and wired?
     *
     * The local/testing "log" driver is only a development transport and is
     * deliberately NOT counted as a configured clinic gateway, so result-ready
     * notifications never pretend an SMS was sent when no provider exists.
     */
    public function isConfigured(): bool
    {
        $driver = $this->driver();

        $value = match ($driver) {
            self::DRIVER_KAVENEGAR => config('services.sms.kavenegar.api_key'),
            self::DRIVER_MELIPAYAMAK => config('services.sms.melipayamak.api_key')
                ?? config('services.sms.melipayamak.password'),
            self::DRIVER_GHASEDAK => config('services.sms.ghasedak.api_key'),
            default => null,
        };

        return is_string($value) && trim($value) !== '';
    }

    /**
     * Sends the 6-digit login OTP. Code is only written to logs in local/testing
     * with the "log" driver; in production it is never logged.
     *
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    public function sendOtp(string $phone, string $code): array
    {
        $message = 'کد تأیید ورود شما به پنل بیماران تابان: ' . $code
            . ' (اعتبار ' . self::OTP_TTL_MINUTES . ' دقیقه)';

        return $this->sendScenario('otp_login', $phone, $message, ['code' => $code]);
    }

    /**
     * Sends one of the 4 real clinic SMS scenarios:
     *   otp_login, appointment_confirmed, appointment_reminder_24h, result_ready
     *
     * @param  array<string, mixed>  $context
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    public function sendScenario(string $scenario, string $phone, string $message, array $context = []): array
    {
        $driver = $this->driver();

        if (! in_array($scenario, self::SCENARIOS, true)) {
            Log::warning('Unknown SMS scenario requested.', [
                'scenario' => $scenario,
                'driver' => $driver,
            ]);

            return $this->result(false, $driver, null, 'سناریوی پیامکی ناشناخته است: ' . $scenario);
        }

        return match ($driver) {
            self::DRIVER_LOG => $this->sendViaLog($scenario, $phone, $message, $context),
            self::DRIVER_KAVENEGAR => $this->sendViaKavenegar($scenario, $phone, $message, $context),
            self::DRIVER_MELIPAYAMAK => $this->sendViaMelipayamak($scenario, $phone, $message, $context),
            self::DRIVER_GHASEDAK => $this->sendViaGhasedak($scenario, $phone, $message, $context),
            default => $this->unconfiguredDriver($driver, $scenario, $phone),
        };
    }

    /**
     * Local/testing development driver: writes a clear log entry and reports success.
     * In production the log driver is NOT a real gateway and must fail honestly.
     *
     * @param  array<string, mixed>  $context
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    private function sendViaLog(string $scenario, string $phone, string $message, array $context): array
    {
        if (app()->environment('production')) {
            Log::warning('SMS gateway is not configured in production; message was NOT sent.', [
                'driver' => self::DRIVER_LOG,
                'scenario' => $scenario,
                'phone_masked' => JalaliDate::maskPhone($phone),
            ]);

            return $this->result(false, self::DRIVER_LOG, null, self::ERROR_NOT_CONFIGURED);
        }

        if ($scenario === 'otp_login') {
            Log::info('[TABAN][LOCAL OTP] کد ورود پنل بیمار (فقط محیط local/testing)', [
                'phone' => $phone,
                'code' => $context['code'] ?? null,
                'expires_in_minutes' => self::OTP_TTL_MINUTES,
                'scenario' => $scenario,
            ]);
        } else {
            Log::info('[TABAN][LOCAL SMS] پیام محلی (فقط محیط local/testing)', [
                'scenario' => $scenario,
                'phone' => $phone,
                'message' => $message,
            ]);
        }

        return $this->result(true, self::DRIVER_LOG, null, null);
    }

    /**
     * Kavenegar plug-in stub.
     *
     * To finish integration:
     *   1) Put KAVENEGAR_API_KEY (and optional KAVENEGAR_SENDER) in .env
     *   2) Set SMS_DRIVER=kavenegar
     *   3) Replace the stub body with:
     *      Http::asForm()->post("https://api.kavenegar.com/v1/{$apiKey}/sms/send.json", [
     *          'receptor' => $phone,
     *          'sender' => $sender,
     *          'message' => $message,
     *      ]);
     *   4) Return ok=true + provider_message_id from entries[0].messageid, or ok=false + error on failure.
     *
     * @param  array<string, mixed>  $context
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    private function sendViaKavenegar(string $scenario, string $phone, string $message, array $context): array
    {
        $apiKey = config('services.sms.kavenegar.api_key') ?? env('KAVENEGAR_API_KEY');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            return $this->missingCredentials(self::DRIVER_KAVENEGAR, $scenario, $phone);
        }

        return $this->stubNotImplemented(self::DRIVER_KAVENEGAR, $scenario, $phone);
    }

    /**
     * Melipayamak plug-in stub.
     *
     * To finish integration:
     *   1) Put MELIPAYAMAK_USERNAME / MELIPAYAMAK_PASSWORD in .env
     *   2) Set SMS_DRIVER=melipayamak
     *   3) Replace the stub body with a call to:
     *      POST https://console.melipayamak.com/api/send/simple/{API_KEY}
     *      body: ['from' => $sender, 'to' => $phone, 'text' => $message]
     *   4) Return ok=true + provider_message_id from recId, or ok=false + error on failure.
     *
     * @param  array<string, mixed>  $context
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    private function sendViaMelipayamak(string $scenario, string $phone, string $message, array $context): array
    {
        $apiKey = config('services.sms.melipayamak.api_key')
            ?? config('services.sms.melipayamak.password')
            ?? env('MELIPAYAMAK_API_KEY');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            return $this->missingCredentials(self::DRIVER_MELIPAYAMAK, $scenario, $phone);
        }

        return $this->stubNotImplemented(self::DRIVER_MELIPAYAMAK, $scenario, $phone);
    }

    /**
     * Ghasedak plug-in stub.
     *
     * To finish integration:
     *   1) Put GHASEDAK_API_KEY (and optional GHASEDAK_SENDER) in .env
     *   2) Set SMS_DRIVER=ghasedak
     *   3) Replace the stub body with:
     *      Http::withHeaders(['apikey' => $apiKey])->asForm()
     *          ->post('https://api.ghasedak.me/v2/sms/send/simple', [
     *              'receptor' => $phone,
     *              'sender' => $sender,
     *              'message' => $message,
     *          ]);
     *   4) Return ok=true + provider_message_id from items[0].messageid, or ok=false + error on failure.
     *
     * @param  array<string, mixed>  $context
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    private function sendViaGhasedak(string $scenario, string $phone, string $message, array $context): array
    {
        $apiKey = config('services.sms.ghasedak.api_key') ?? env('GHASEDAK_API_KEY');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            return $this->missingCredentials(self::DRIVER_GHASEDAK, $scenario, $phone);
        }

        return $this->stubNotImplemented(self::DRIVER_GHASEDAK, $scenario, $phone);
    }

    /**
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    private function unconfiguredDriver(string $driver, string $scenario, string $phone): array
    {
        Log::warning('SMS driver is not configured/recognised; message was NOT sent.', [
            'driver' => $driver,
            'scenario' => $scenario,
            'phone_masked' => JalaliDate::maskPhone($phone),
        ]);

        return $this->result(false, $driver, null, self::ERROR_NOT_CONFIGURED);
    }

    /**
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    private function missingCredentials(string $driver, string $scenario, string $phone): array
    {
        Log::warning('SMS provider credentials are missing; message was NOT sent.', [
            'driver' => $driver,
            'scenario' => $scenario,
            'phone_masked' => JalaliDate::maskPhone($phone),
        ]);

        return $this->result(false, $driver, null, 'کلید API سامانه پیامکی (' . $driver . ') پیکربندی نشده است.');
    }

    /**
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    private function stubNotImplemented(string $driver, string $scenario, string $phone): array
    {
        Log::warning('SMS provider stub is not implemented yet; message was NOT sent.', [
            'driver' => $driver,
            'scenario' => $scenario,
            'phone_masked' => JalaliDate::maskPhone($phone),
        ]);

        return $this->result(
            false,
            $driver,
            null,
            'اتصال سامانه پیامکی «' . $driver . '» هنوز پیاده‌سازی نشده است؛ کلید API موجود است اما ارسال واقعی فعال نیست.',
        );
    }

    /**
     * @return array{ok: bool, driver: string, provider_message_id: ?string, error: ?string}
     */
    private function result(bool $ok, string $driver, ?string $providerMessageId, ?string $error): array
    {
        return [
            'ok' => $ok,
            'driver' => $driver,
            'provider_message_id' => $providerMessageId,
            'error' => $error,
        ];
    }
}
