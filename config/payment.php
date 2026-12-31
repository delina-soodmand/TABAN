<?php

/*
|--------------------------------------------------------------------------
| TABAN payment gateway configuration (Phase 2 — patient online payments)
|--------------------------------------------------------------------------
| No secret is hard-coded here. Put real values in .env:
|
|   PAYMENT_GATEWAY=zarinpal
|   PAYMENT_SANDBOX=true        # only honoured when APP_ENV is local/testing
|   ZARINPAL_MERCHANT_ID=xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx
|   ZARINPAL_BASE_URL=https://payment.zarinpal.com
|
| In local/testing with PAYMENT_SANDBOX=true the app uses the built-in
| simulator page (/panel/payments/sandbox/{payment}) and never calls the real
| gateway. In production the manager talks to the Zarinpal v4 REST API.
*/

return [

    'default_gateway' => env('PAYMENT_GATEWAY', 'zarinpal'),

    'sandbox' => filter_var(env('PAYMENT_SANDBOX', env('APP_ENV', 'production') !== 'production'), FILTER_VALIDATE_BOOL),

    'zarinpal' => [
        'merchant_id' => env('ZARINPAL_MERCHANT_ID'),
        'base_url' => env('ZARINPAL_BASE_URL', 'https://payment.zarinpal.com'),
        'timeout_seconds' => (int) env('ZARINPAL_TIMEOUT', 20),
    ],

];
