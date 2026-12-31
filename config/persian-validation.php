<?php

/*
 * Configuration for sadegh19b/laravel-persian-validation (v2.1.x).
 * This package is ALREADY installed in TABAN's composer.json ("^2.1"),
 * so no `composer require` is needed — just replace this config file and run
 * `php artisan config:clear`.
 */
return [
    /*
     * Whether to register the Persian validation rules in Laravel's validation container.
     * With this enabled the v2.1 string rules are available in $request->validate([...]):
     *   'persian_alpha'   — Persian letters, diacritics, spaces and ZWNJ (rejects Latin/digits)
     *   'ir_mobile:zero'  — Iranian mobile in 09xxxxxxxxx format
     *   'ir_phone:true'   — Iranian landline WITH area code, e.g. 01133032510
     *   'ir_national_id'  — Iranian national ID (10 digits + check digit)
     */
    'register_rules' => true,

    /*
     * Whether the package's numeric rules also accept Persian/Arabic digits (۰-۹, ٠-٩).
     * The app additionally converts Persian/Arabic digits to Latin in
     * App\Support\PersianDigits before validation, so rules still pass even if this is off.
     *
     * Note: the package README mentions "accept_persian_numbers", but v2.1.0's
     * Sadegh19b\LaravelPersianValidation\Support\Helper::globalConvertPersianNumbers()
     * reads THIS key name: "convert_persian_numbers".
     */
    'convert_persian_numbers' => true,
];
