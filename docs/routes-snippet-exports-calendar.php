<?php

/*
|--------------------------------------------------------------------------
| TABAN — Routes snippet: CSV exports, appointment calendar, reschedule,
| printable appointment slip & printable payment receipt
|--------------------------------------------------------------------------
|
| این فایل یک «اسنیپت» است و به‌صورت خودکار بارگذاری نمی‌شود (routes/admin.php
| عمداً در این بسته تغییر نکرده است).
|
| نحوه استفاده:
|   ۱) کل بلوک پایین (از خط «Appointments calendar» تا آخر فایل) را کپی کنید.
|   ۲) در فایل routes/admin.php، داخل گروه احرازشدهٔ پرسنل قرار دهید:
|
|        Route::middleware(['auth:staff', 'staff.permission'])->group(function (): void {
|            ... سایر روت‌ها ...
|
|            // ← بلوک کپی‌شده را اینجا بچسبانید
|        });
|
|   ۳) روت appointments/calendar را قبل از روت /appointments/{appointment} بگذارید
|      (هرچند {appointment} محدودیت whereNumber دارد و تداخلی پیش نمی‌آید).
|   ۴) در بالای routes/admin.php این دو import را هم اضافه کنید (اختیاری است چون
|      روت‌های زیر از نام کامل کلاس استفاده می‌کنند):
|        use App\Http\Controllers\Admin\CalendarController;
|        use App\Http\Controllers\Admin\ExportController;
|
| نام روت‌ها و مجوزها (دقیقاً مطابق PermissionSeeder و middleware staff.permission):
|   GET    /admin/appointments/calendar              admin.appointments.calendar    appointments.view
|   PATCH  /admin/appointments/{appointment}/reschedule  admin.appointments.reschedule  appointments.manage
|   GET    /admin/appointments/{appointment}/slip    admin.appointments.slip        appointments.view
|   GET    /admin/payments/{payment}/receipt         admin.payments.receipt         payments.view
|   GET    /admin/exports/appointments               admin.exports.appointments     appointments.view
|   GET    /admin/exports/payments                   admin.exports.payments         payments.view
|   GET    /admin/exports/insurances                 admin.exports.insurances       insurances.manage|patients.view
|   GET    /admin/exports/audit-logs                 admin.exports.audit-logs       audit_logs.view
|
| (middleware staff.permission چند مجوز را با | یا , به صورت OR می‌پذیرد.)
*/

// ---------- Appointments calendar / slip / reschedule ----------
Route::get('/appointments/calendar', [\App\Http\Controllers\Admin\CalendarController::class, 'index'])
    ->middleware('staff.permission:appointments.view')
    ->name('appointments.calendar');

Route::get('/appointments/{appointment}/slip', [\App\Http\Controllers\Admin\AppointmentController::class, 'slip'])
    ->whereNumber('appointment')
    ->middleware('staff.permission:appointments.view')
    ->name('appointments.slip');

Route::patch('/appointments/{appointment}/reschedule', [\App\Http\Controllers\Admin\AppointmentController::class, 'reschedule'])
    ->whereNumber('appointment')
    ->middleware('staff.permission:appointments.manage')
    ->name('appointments.reschedule');

// ---------- Payment receipt ----------
Route::get('/payments/{payment}/receipt', [\App\Http\Controllers\Admin\PaymentController::class, 'receipt'])
    ->whereNumber('payment')
    ->middleware('staff.permission:payments.view')
    ->name('payments.receipt');

// ---------- CSV exports ----------
Route::get('/exports/appointments', [\App\Http\Controllers\Admin\ExportController::class, 'appointments'])
    ->middleware('staff.permission:appointments.view')
    ->name('exports.appointments');

Route::get('/exports/payments', [\App\Http\Controllers\Admin\ExportController::class, 'payments'])
    ->middleware('staff.permission:payments.view')
    ->name('exports.payments');

Route::get('/exports/insurances', [\App\Http\Controllers\Admin\ExportController::class, 'insurances'])
    ->middleware('staff.permission:insurances.manage|patients.view')
    ->name('exports.insurances');

Route::get('/exports/audit-logs', [\App\Http\Controllers\Admin\ExportController::class, 'auditLogs'])
    ->middleware('staff.permission:audit_logs.view')
    ->name('exports.audit-logs');
