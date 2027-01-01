<?php

/*
|--------------------------------------------------------------------------
| TABAN — Route snippet: CRUD برای پزشکان، پرسنل، خدمات/دسته‌ها و فرم‌ها/سوال‌ها
|--------------------------------------------------------------------------
| این فایل فقط یک «اسنیپت مستند» است و به‌صورت خودکار توسط Laravel بارگذاری
| نمی‌شود (routes/admin.php را در این بسته تغییر ندادیم).
|
| همهٔ نام‌های مسیر با پیشوند کامل `admin.` نوشته شده‌اند و گروه زیر دقیقاً
| همان prefix('admin') و middleware(['auth:staff', 'staff.permission']) گروه
| اصلی routes/admin.php را دارد؛ بنابراین:
|
|   1) خطوط `use` زیر را به بخش import های routes/admin.php اضافه کنید
|      (اگر از قبل وجود دارند، تکرار نکنید).
|   2) بلوک‌های قدیمی «Forms / Services / Doctors / Staff» را در
|      routes/admin.php حذف کنید و گروه زیر را در انتهای فایل (در سطح
|      routes/admin.php، نه داخل گروه admin موجود) قرار دهید.
|      اگر ترجیح می‌دهید بلوک‌ها را داخل گروه موجود بگذارید، باید پیشوند
|      `admin.` را از ->name(...) ها بردارید (چون گروه موجود خودش name('admin.')
|      دارد) و prefix('admin') را هم حذف کنید.
|
| نکات مهم:
|   - همهٔ پارامترهای عددی با ->whereNumber(...) محدود شده‌اند.
|   - مسیرهای ثابت (create / categories / questions) قبل از مسیرهای پویا
|     تعریف شده‌اند تا با {id} اشتباه گرفته نشوند.
|   - دسترسی‌ها دقیقاً همان مجوزهای موجود PermissionSeeder هستند:
|       doctors.manage | staff.manage | roles.manage | services.manage | forms.manage
|   - برای اینکه این فایل به‌تنهایی هم PHP معتبر بماند، روت‌ها داخل یک closure
|     برگشتی قرار گرفته‌اند؛ هنگام کپی، بدنهٔ closure را بردارید.
*/

use App\Http\Controllers\Admin\DoctorController;
use App\Http\Controllers\Admin\FormController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\StaffController;
use Illuminate\Support\Facades\Route;

return static function (): void {
    Route::middleware(['auth:staff', 'staff.permission'])
        ->prefix('admin')
        ->group(function (): void {
            // =====================================================================
            // Forms & questions — permission: forms.manage
            // =====================================================================
            Route::get('/forms', [FormController::class, 'index'])
                ->middleware('staff.permission:forms.manage')
                ->name('admin.forms.index');

            Route::post('/forms', [FormController::class, 'store'])
                ->middleware('staff.permission:forms.manage')
                ->name('admin.forms.store');

            // Question routes are declared BEFORE the {formTemplate} wildcard routes.
            Route::post('/forms/{formTemplate}/questions', [FormController::class, 'storeQuestion'])
                ->whereNumber('formTemplate')
                ->middleware('staff.permission:forms.manage')
                ->name('admin.forms.questions.store');

            Route::patch('/forms/questions/{formQuestion}', [FormController::class, 'updateQuestion'])
                ->whereNumber('formQuestion')
                ->middleware('staff.permission:forms.manage')
                ->name('admin.forms.questions.update');

            Route::delete('/forms/questions/{formQuestion}', [FormController::class, 'destroyQuestion'])
                ->whereNumber('formQuestion')
                ->middleware('staff.permission:forms.manage')
                ->name('admin.forms.questions.destroy');

            Route::patch('/forms/{formTemplate}', [FormController::class, 'update'])
                ->whereNumber('formTemplate')
                ->middleware('staff.permission:forms.manage')
                ->name('admin.forms.update');

            Route::patch('/forms/{formTemplate}/toggle', [FormController::class, 'toggle'])
                ->whereNumber('formTemplate')
                ->middleware('staff.permission:forms.manage')
                ->name('admin.forms.toggle');

            Route::delete('/forms/{formTemplate}', [FormController::class, 'destroy'])
                ->whereNumber('formTemplate')
                ->middleware('staff.permission:forms.manage')
                ->name('admin.forms.destroy');

            // =====================================================================
            // Services & categories — permission: services.manage
            // =====================================================================
            Route::get('/services', [ServiceController::class, 'index'])
                ->middleware('staff.permission:services.manage')
                ->name('admin.services.index');

            // Static routes first: /create and /categories before /{service}.
            Route::get('/services/create', [ServiceController::class, 'create'])
                ->middleware('staff.permission:services.manage')
                ->name('admin.services.create');

            Route::post('/services', [ServiceController::class, 'store'])
                ->middleware('staff.permission:services.manage')
                ->name('admin.services.store');

            Route::post('/services/categories', [ServiceController::class, 'storeCategory'])
                ->middleware('staff.permission:services.manage')
                ->name('admin.services.categories.store');

            Route::patch('/services/categories/{serviceCategory}', [ServiceController::class, 'updateCategory'])
                ->whereNumber('serviceCategory')
                ->middleware('staff.permission:services.manage')
                ->name('admin.services.categories.update');

            Route::patch('/services/categories/{serviceCategory}/toggle', [ServiceController::class, 'toggleCategory'])
                ->whereNumber('serviceCategory')
                ->middleware('staff.permission:services.manage')
                ->name('admin.services.categories.toggle');

            Route::patch('/services/{service}', [ServiceController::class, 'update'])
                ->whereNumber('service')
                ->middleware('staff.permission:services.manage')
                ->name('admin.services.update');

            Route::patch('/services/{service}/toggle', [ServiceController::class, 'toggle'])
                ->whereNumber('service')
                ->middleware('staff.permission:services.manage')
                ->name('admin.services.toggle');

            Route::delete('/services/{service}', [ServiceController::class, 'destroy'])
                ->whereNumber('service')
                ->middleware('staff.permission:services.manage')
                ->name('admin.services.destroy');

            // =====================================================================
            // Doctors — permission: doctors.manage
            // =====================================================================
            Route::get('/doctors', [DoctorController::class, 'index'])
                ->middleware('staff.permission:doctors.manage')
                ->name('admin.doctors.index');

            Route::get('/doctors/create', [DoctorController::class, 'create'])
                ->middleware('staff.permission:doctors.manage')
                ->name('admin.doctors.create');

            Route::post('/doctors', [DoctorController::class, 'store'])
                ->middleware('staff.permission:doctors.manage')
                ->name('admin.doctors.store');

            Route::get('/doctors/{doctorProfile}/edit', [DoctorController::class, 'edit'])
                ->whereNumber('doctorProfile')
                ->middleware('staff.permission:doctors.manage')
                ->name('admin.doctors.edit');

            Route::patch('/doctors/{doctorProfile}', [DoctorController::class, 'update'])
                ->whereNumber('doctorProfile')
                ->middleware('staff.permission:doctors.manage')
                ->name('admin.doctors.update');

            Route::patch('/doctors/{doctorProfile}/toggle', [DoctorController::class, 'toggle'])
                ->whereNumber('doctorProfile')
                ->middleware('staff.permission:doctors.manage')
                ->name('admin.doctors.toggle');

            Route::delete('/doctors/{doctorProfile}', [DoctorController::class, 'destroy'])
                ->whereNumber('doctorProfile')
                ->middleware('staff.permission:doctors.manage')
                ->name('admin.doctors.destroy');

            // =====================================================================
            // Staff & roles — permissions: staff.manage | roles.manage
            // =====================================================================
            Route::get('/staff', [StaffController::class, 'index'])
                ->middleware('staff.permission:staff.manage|roles.manage')
                ->name('admin.staff.index');

            Route::get('/staff/create', [StaffController::class, 'create'])
                ->middleware('staff.permission:staff.manage')
                ->name('admin.staff.create');

            Route::post('/staff', [StaffController::class, 'store'])
                ->middleware('staff.permission:staff.manage')
                ->name('admin.staff.store');

            Route::get('/staff/{staffUser}/edit', [StaffController::class, 'edit'])
                ->whereNumber('staffUser')
                ->middleware('staff.permission:staff.manage')
                ->name('admin.staff.edit');

            Route::patch('/staff/{staffUser}', [StaffController::class, 'update'])
                ->whereNumber('staffUser')
                ->middleware('staff.permission:staff.manage')
                ->name('admin.staff.update');

            Route::patch('/staff/{staffUser}/roles', [StaffController::class, 'updateRoles'])
                ->whereNumber('staffUser')
                ->middleware('staff.permission:roles.manage')
                ->name('admin.staff.roles.update');

            Route::patch('/staff/{staffUser}/toggle-active', [StaffController::class, 'toggleActive'])
                ->whereNumber('staffUser')
                ->middleware('staff.permission:staff.manage')
                ->name('admin.staff.toggle-active');
        });
};
