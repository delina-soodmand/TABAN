<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | TABAN SMS gateway (App\Services\Sms\SmsService)
    |--------------------------------------------------------------------------
    | Driver: log (local/testing only), kavenegar, melipayamak, ghasedak.
    | In production the "log" driver is rejected honestly and never pretends
    | that an SMS was sent.
    */
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'sender' => env('SMS_FROM'),
        'kavenegar' => [
            'api_key' => env('KAVENEGAR_API_KEY'),
            'sender' => env('KAVENEGAR_SENDER', env('SMS_FROM')),
        ],
        'melipayamak' => [
            'username' => env('MELIPAYAMAK_USERNAME'),
            'password' => env('MELIPAYAMAK_PASSWORD'),
            'api_key' => env('MELIPAYAMAK_API_KEY'),
            'sender' => env('MELIPAYAMAK_SENDER', env('SMS_FROM')),
        ],
        'ghasedak' => [
            'api_key' => env('GHASEDAK_API_KEY'),
            'sender' => env('GHASEDAK_SENDER', env('SMS_FROM')),
        ],
    ],

];
