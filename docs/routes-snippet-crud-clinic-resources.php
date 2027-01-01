<?php

/*
|--------------------------------------------------------------------------
| TABAN — Routes snippet: Admin CRUD for Devices (+ Maintenance records),
| Branches, Insurance Companies and Cancellation Policies
|--------------------------------------------------------------------------
|
| این فایل یک «اسنیپت» است و به‌صورت خودکار بارگذاری نمی‌شود (routes/admin.php
| عمداً در این بسته تغییر نکرده است).
|
| نحوه استفاده:
|   ۱) کل بلوک پایین (از خط «Devices & maintenance» تا آخر فایل) را کپی کنید.
|   ۲) در فایل routes/admin.php، داخل گروه احرازشدهٔ پرسنل قرار دهید:
|
|        Route::middleware(['auth:staff', 'staff.permission'])->group(function (): void {
|            ... سایر روت‌ها ...
|
|            // ← بلوک کپی‌شده را اینجا بچسبانید
|        });
|
|   ۳) روت‌های «maintenance» را قبل از روت‌های {device} نگه دارید (در بلوک زیر
|      همین ترتیب رعایت شده؛ همهٔ پارامترهای مدل هم whereNumber دارند).
|   ۴) نیازی به تغییر importهای بالای routes/admin.php نیست چون بلوک زیر از
|      نام کامل کلاس‌ها استفاده می‌کند. (اگر ترجیح می‌دهید، می‌توانید
|      DeviceController / BranchController / InsuranceController /
|      CancellationPolicyController را import کنید و نام‌ها را کوتاه کنید —
|      هر چهار کلاس همین حالا در routes/admin.php import شده‌اند.)
|
| روت‌های موجودی که دست‌نخورده باقی می‌مانند (از قبل در routes/admin.php هستند):
|   GET    /admin/devices                               admin.devices.index               devices.manage
|   PATCH  /admin/devices/{device}/toggle               admin.devices.toggle              devices.manage
|   GET    /admin/branches                              admin.branches.index              branches.manage
|   PATCH  /admin/branches/{branch}/toggle              admin.branches.toggle             branches.manage
|   GET    /admin/insurances                            admin.insurances.index            insurances.manage
|   PATCH  /admin/insurances/{insuranceCompany}/toggle  admin.insurances.toggle           insurances.manage
|   GET    /admin/cancellation-policies                 admin.cancellation-policies.index schedules.manage
|   PATCH  /admin/cancellation-policies/{cancellationPolicy}/toggle
|                                                       admin.cancellation-policies.toggle schedules.manage
|
| روت‌های جدید این بسته:
|   POST   /admin/devices                               admin.devices.store               devices.manage
|   PATCH  /admin/devices/{device}                      admin.devices.update              devices.manage
|   DELETE /admin/devices/{device}                      admin.devices.destroy             devices.manage
|   POST   /admin/devices/{device}/maintenance          admin.devices.maintenance.store   devices.maintenance|devices.manage
|   PATCH  /admin/devices/maintenance/{maintenanceRecord}/status
|                                                       admin.devices.maintenance.status  devices.maintenance|devices.manage
|   POST   /admin/branches                              admin.branches.store              branches.manage
|   PATCH  /admin/branches/{branch}                     admin.branches.update             branches.manage
|   DELETE /admin/branches/{branch}                     admin.branches.destroy            branches.manage
|   POST   /admin/insurances                            admin.insurances.store            insurances.manage
|   PATCH  /admin/insurances/{insuranceCompany}         admin.insurances.update           insurances.manage
|   DELETE /admin/insurances/{insuranceCompany}         admin.insurances.destroy          insurances.manage
|   POST   /admin/cancellation-policies                 admin.cancellation-policies.store schedules.manage
|   PATCH  /admin/cancellation-policies/{cancellationPolicy}  admin.cancellation-policies.update  schedules.manage
|   DELETE /admin/cancellation-policies/{cancellationPolicy}  admin.cancellation-policies.destroy schedules.manage
|
| همهٔ مجوزها از database/seeders/PermissionSeeder.php هستند و middleware
| «staff.permission» چند مجوز را با | یا , به صورت OR می‌پذیرد.
|
| توجه: فرم‌های «افزودن/ویرایش» به‌صورت درون‌صفحه‌ای (details/form) داخل همان
| index.blade.php هر صفحه هستند؛ به همین دلیل روت GET برای create/edit لازم نیست.
| دکمهٔ «خروجی اکسل (CSV)» در صفحهٔ بیمه‌ها هم فقط وقتی نمایش داده می‌شود که روت
| admin.exports.insurances (از بستهٔ خروجی/تقویم) ثبت شده باشد:
|     @if(Route::has('admin.exports.insurances'))
|
*/

// ---------- Devices & maintenance ----------
Route::post('/devices/{device}/maintenance', [\App\Http\Controllers\Admin\DeviceController::class, 'storeMaintenance'])
    ->whereNumber('device')
    ->middleware('staff.permission:devices.maintenance|devices.manage')
    ->name('devices.maintenance.store');

Route::patch('/devices/maintenance/{maintenanceRecord}/status', [\App\Http\Controllers\Admin\DeviceController::class, 'updateMaintenanceStatus'])
    ->whereNumber('maintenanceRecord')
    ->middleware('staff.permission:devices.maintenance|devices.manage')
    ->name('devices.maintenance.status');

Route::post('/devices', [\App\Http\Controllers\Admin\DeviceController::class, 'store'])
    ->middleware('staff.permission:devices.manage')
    ->name('devices.store');

Route::patch('/devices/{device}', [\App\Http\Controllers\Admin\DeviceController::class, 'update'])
    ->whereNumber('device')
    ->middleware('staff.permission:devices.manage')
    ->name('devices.update');

Route::delete('/devices/{device}', [\App\Http\Controllers\Admin\DeviceController::class, 'destroy'])
    ->whereNumber('device')
    ->middleware('staff.permission:devices.manage')
    ->name('devices.destroy');

// ---------- Branches ----------
Route::post('/branches', [\App\Http\Controllers\Admin\BranchController::class, 'store'])
    ->middleware('staff.permission:branches.manage')
    ->name('branches.store');

Route::patch('/branches/{branch}', [\App\Http\Controllers\Admin\BranchController::class, 'update'])
    ->whereNumber('branch')
    ->middleware('staff.permission:branches.manage')
    ->name('branches.update');

Route::delete('/branches/{branch}', [\App\Http\Controllers\Admin\BranchController::class, 'destroy'])
    ->whereNumber('branch')
    ->middleware('staff.permission:branches.manage')
    ->name('branches.destroy');

// ---------- Insurance companies ----------
Route::post('/insurances', [\App\Http\Controllers\Admin\InsuranceController::class, 'store'])
    ->middleware('staff.permission:insurances.manage')
    ->name('insurances.store');

Route::patch('/insurances/{insuranceCompany}', [\App\Http\Controllers\Admin\InsuranceController::class, 'update'])
    ->whereNumber('insuranceCompany')
    ->middleware('staff.permission:insurances.manage')
    ->name('insurances.update');

Route::delete('/insurances/{insuranceCompany}', [\App\Http\Controllers\Admin\InsuranceController::class, 'destroy'])
    ->whereNumber('insuranceCompany')
    ->middleware('staff.permission:insurances.manage')
    ->name('insurances.destroy');

// ---------- Cancellation policies ----------
Route::post('/cancellation-policies', [\App\Http\Controllers\Admin\CancellationPolicyController::class, 'store'])
    ->middleware('staff.permission:schedules.manage')
    ->name('cancellation-policies.store');

Route::patch('/cancellation-policies/{cancellationPolicy}', [\App\Http\Controllers\Admin\CancellationPolicyController::class, 'update'])
    ->whereNumber('cancellationPolicy')
    ->middleware('staff.permission:schedules.manage')
    ->name('cancellation-policies.update');

Route::delete('/cancellation-policies/{cancellationPolicy}', [\App\Http\Controllers\Admin\CancellationPolicyController::class, 'destroy'])
    ->whereNumber('cancellationPolicy')
    ->middleware('staff.permission:schedules.manage')
    ->name('cancellation-policies.destroy');
