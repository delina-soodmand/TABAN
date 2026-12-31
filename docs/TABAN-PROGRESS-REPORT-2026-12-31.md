# گزارش پیشرفت و راهنمای پوش پروژه TABAN

**تاریخ:** پنجشنبه ۱۰ دی ۱۴۰۵ / ۳۱ دسامبر ۲۰۲۶
**ریپو:** `https://github.com/delina-soodmand/TABAN`
**کامیت پایه روی گیت‌هاب (`origin/main`):** `45633de` (`Add TABAN database migrations`)

این سند وضعیت کامل کارهای انجام‌شده تا این لحظه روی پروژه TABAN، اصلاحات نهایی کشف‌شده در تست واقعی لوکال، کارهای باقی‌مانده، و راهنمای پوش کردن فایل‌های بستهٔ `taban-full-sync-for-sadra.zip` (۷۷ فایل) روی شاخهٔ `main` را ثبت می‌کند.

---

## ۱. خلاصهٔ بخش‌های انجام‌شده

### الف) دیتابیس و سیدرها
- **۴ مایگریشن ارتقایی (`2026_01_02_000001..000004`):** روی گیت‌هاب (`45633de`) موجودند و روی لوکال بدون خطا اجرا شده‌اند.
- **مستندات ارتقای دیتابیس:** `docs/db-upgrades.md` (در بستهٔ هماهنگی، هنوز روی گیت‌هاب پوش نشده).
- **۷ سیدر کامل و idempotent (هنوز روی گیت‌هاب پوش نشده):**
  - `RoleSeeder.php` — ۷ نقش کلینیک: `admin`, `clinic_manager`, `receptionist`, `technician`, `doctor`, `accountant`, `content_editor`
  - `PermissionSeeder.php` — ۲۷ مجوز در ۱۴ ماژول (به همراه اصلاح تایپوی `جوواب` → `جواب`)
  - `RolePermissionSeeder.php` — نگاشت نقش‌ها و مجوزها با `syncWithoutDetaching`
  - `ClinicSettingSeeder.php` — `clinic_name`, `online_booking_discount_percent=20`, `booking_hold_minutes=15`, `default_currency=IRR`
  - `DiscountSeeder.php` — تخفیف ۲۰٪ رزرو آنلاین (بدون کد، `applies_to=online_booking`)
  - `ClinicBranchSeeder.php` — شعبه مرکزی `TABAN-MAIN` با `firstOrCreate`
  - `DatabaseSeeder.php` — اجرای مرتب همه سیدرها

### ب) فاز صفر — زیرساخت بک‌اند و احراز هویت دوگاردی
- `config/auth.php` — حفظ گارد `web` و افزودن دو گارد `staff` (`staff_users`) و `patient` (`patients`)؛ بروکر بازیابی رمز فقط برای `staff_users` (چون بیماران با OTP وارد می‌شوند).
- `config/sanctum.php` — `'guard' => ['web', 'patient', 'staff']`.
- `config/app.php` — `timezone => Asia/Tehran`، `locale => fa`، `fallback_locale => fa`.
- `config/filesystems.php` — افزودن دیسک `private` با `visibility => private` و آدرس جدا (`url => /private-storage`) برای جلوگیری از تداخل با دیسک `local` در لاراول ۱۳.
- آپدیت مدل‌های موجود (بدون دست زدن به روابط):
  - `Patient.php` (`extends Authenticatable`, `HasApiTokens`, `SoftDeletes`, `$rememberTokenName = ''`، ستون‌های جدید)
  - `StaffUser.php` (`extends Authenticatable`, `HasApiTokens`, `SoftDeletes`, `'password' => 'hashed'`, متدهای `hasRole()` و `hasPermission()` بر اساس نقش `admin`)
  - `Service.php`, `Appointment.php`, `Payment.php`, `MedicalRecord.php`, `FormTemplate.php`, `AuditLog.php` (تکمیل `$fillable` و `$casts` مطابق مایگریشن‌های `2026_01_02_*`)
- افزودن ۴ مدل جدید:
  - `Discount.php`
  - `DiscountRedemption.php` (`$timestamps = false`)
  - `BlogPost.php`
  - `ContactMessage.php`
- `app/Http/Middleware/EnsureStaffPermission.php` — میدل‌ور بررسی ورود و فعال‌بودن پرسنل و مجوزها (نام مستعار `staff.permission`؛ پشتیبانی OR با `|` یا `,`؛ خروج خودکار حساب غیرفعال).

### پ) قالب‌های Master Blade (هر دو پنل)
- **پنل مدیران (`public/admin/` + `resources/views/admin/`):** هماهنگ با توکن‌های رنگی فرانت تابان (`#222622`, `#20251f`, `#e7ece4`, `#f4f5f2`, `#541e32`, `#763950`) و پیش‌نمایش تعاملی `taban-admin-preview.html`.
- **پنل کاربری بیمار (`public/patient/` + `resources/views/patient/`):** طراحی موبایل‌اول RTL با ۶ ویو نمونه (`dashboard`, `appointments/index`, `appointments/create`, `records/index`, `payments/index`, `profile/index`)، کامپوننت‌های `status-badge` (منطبق ۱:۱ با ۶ Enum واقعی) و `prep-card`، و پیش‌نمایش تعاملی `taban-patient-preview.html`.

### ت) فاز یک — تیکه اول پنل مدیران (اجرا و تأییدشده روی لوکال)
- `routes/admin.php` — ۹ روت پنل مدیران زیر `prefix('admin')->name('admin.')`:
  - `admin.login`, `admin.login.submit` (`guest:staff`)
  - `admin.logout`, `admin.dashboard` (`auth:staff` + `staff.permission`)
  - `admin.appointments.index`, `admin.appointments.show` (`appointments.view`)
  - `admin.appointments.confirm-call`, `admin.appointments.status` (`appointments.manage`)
  - `admin.appointments.cancel` (`appointments.cancel`)
- `app/Support/PersianDigits.php` — تبدیل ارقام فارسی/عربی و نرمال‌سازی شماره موبایل (`09...`).
- `app/Http/Controllers/Admin/Concerns/InteractsWithAdminPanel.php` — داده‌های مشترک چیدمان و ثبت `audit_logs`.
- `app/Http/Controllers/Admin/Auth/StaffLoginController.php` — ورود با موبایل یا ایمیل، چک `is_active`، `last_login_at`، لاگ رویدادهای ورود/خروج.
- `app/Http/Controllers/Admin/DashboardController.php` — داشبورد واقعی متصل به دیتابیس (هر ۱۳ کوئری بدون خطا اجرا و تأیید شدند).
- `app/Http/Controllers/Admin/AppointmentController.php` — صف نوبت‌ها (فیلتر وضعیت/شعبه/دسته/تاریخ/جستجوی چندکلمه‌ای/در انتظار تماس)، صفحه جزئیات، تأیید تماس پذیرش (`phone_call_completed`)، تغییر وضعیت با ثبت تاریخچه و لغو با دلیل.
- `app/Console/Commands/CreateAdminStaff.php` — دستور کنسول `php artisan taban:make-admin` (ساخت/آپدیت ادمین و اتصال نقش `admin` بدون رمز ثابت در کد).
- ویوهای `resources/views/admin/auth/login.blade.php` و `resources/views/admin/pages/appointments/show.blade.php` و نسخه اصلاح‌شده `topbar.blade.php`.
- `bootstrap/app.php` — ثبت `staff.permission`، `redirectGuestsTo` به `/admin/login` و `redirectUsersTo` به `/admin/dashboard`.
- `app/Providers/AppServiceProvider.php` — `Paginator::useBootstrapFive()` و ثبت مستقیم کامپوننت‌های نقطه‌ای Blade.

---

## ۲. اصلاح‌های نهایی کشف‌شده در تست واقعی لوکال (۱۰ دی ۱۴۰۵)

۱. **تداخل `/admin` با پوشه `public/admin/` روی `php artisan serve`:**
   - پس از ورود موفق، سرور داخلی PHP به جای روت لاراول دنبال پوشه واقعی `public/admin/` می‌گشت و خطای `Not Found` می‌داد.
   - **اصلاح:** روت داشبورد در `routes/admin.php` به `/dashboard` تغییر کرد (آدرس نهایی: `/admin/dashboard`) و مقدار fallback در `redirectUsersTo` داخل `bootstrap/app.php` نیز به `'/admin/dashboard'` تغییر یافت.

۲. **خطای کامپوننت `[admin.kpi-card]` در Blade:**
   - `Blade::anonymousComponentPath(..., 'admin')` با سینتکس دو نقطه (`<x-admin::...>`) کار می‌کند نه نقطه (`<x-admin....>`).
   - **اصلاح:** در `app/Providers/AppServiceProvider.php` به جای آن این دو خط ثبت مستقیم قرار گرفت:
     ```php
     Blade::component('admin.components.kpi-card', 'admin.kpi-card');
     Blade::component('admin.components.status-badge', 'admin.status-badge');
     ```

۳. **راه‌اندازی محیط لوکال:**
   - علت خطای اولیه ۵۰۰ (`MissingAppKeyException`) نبودن فایل `.env` یا خالی‌بودن `APP_KEY` بود. با ساخت `.env` و اجرای `php artisan key:generate` و اجرا با `php artisan serve` (پورت `8000`) برطرف شد و داشبورد بالا آمد.

۴. **نکات فنی مهم برای ادامهٔ توسعه:**
   - پس از فاز صفر دیگر `reliese:model` را روی مدل‌های تغییریافته اجرا نکنید تا `Authenticatable` و `$fillable`ها پاک نشوند.
   - نام نقش مدیر کل در `RoleSeeder` دقیقاً `admin` است (نه `super_admin`).
   - جدول `patients` ستون `password` و `remember_token` ندارد (ورود بیمار فقط OTP و بدون «مرا به خاطر بسپار»).
   - `patients.phone` یکتا نیست (فقط index) — در ورود OTP شماره مشترک خانواده باید با ۴ رقم آخر کد ملی یا کد پرونده تفکیک شود.
   - جدول `doctor_profiles` ستون `title` ندارد (فقط `specialty`, `degree`, `medical_council_code`)؛ در ویوی فهرست نوبت‌های ادمین فعلاً خالی نمایش داده می‌شود.
   - همه مبالغ به ریال (`IRR`) ذخیره می‌شوند و برای نمایش تومان تقسیم بر ۱۰ می‌شوند.

---

## ۳. راهنمای پوش کردن روی گیت‌هاب (برای صدرا)

روی کامیت پایه `45633de` (شاخه `main`)، فایل‌های بستهٔ **`taban-full-sync-for-sadra.zip`** را به ترتیب شماره‌گذاری پوشه‌ها کپی کنید (`06-phase1-admin-LATEST/` روی فایل‌های فاز صفر قرار می‌گیرد):

- `01-db-upgrades/` → مرجع (`docs/db-upgrades.md` کپی شود؛ ۴ مایگریشن روی `45633de` موجودند)
- `02-seeders/database/seeders/` → جایگزین `database/seeders/`
- `03-admin-blade/` → `public/admin/` و `resources/views/admin/`
- `04-patient-blade/` → `public/patient/` و `resources/views/patient/`
- `05-phase0/` → `config/`, `app/Models/`, `app/Http/Middleware/`, `bootstrap/`
- `06-phase1-admin-LATEST/` → روی پروژه کپی شود (حاوی نسخهٔ نهایی `routes/admin.php`, `bootstrap/app.php`, `app/Providers/AppServiceProvider.php` و...)
- در `routes/web.php` فقط یک خط اضافه شود:
  ```php
  require __DIR__.'/admin.php';
  ```

> **مهم:** فایل `.env` را کامیت نکنید.

### دستورهای پیشنهادی بررسی و پوش

```bash
php artisan optimize:clear
php artisan migrate --force
php artisan db:seed --force
php artisan view:cache && php artisan view:clear
php artisan route:list --path=admin

git status
git add docs/db-upgrades.md database/seeders public/admin public/patient resources/views/admin resources/views/patient config bootstrap app routes/admin.php routes/web.php
git commit -m "feat: add seeders, dual-guard phase 0, admin/patient blade templates, and admin MVP"
git push origin main
```

برای تست محلی بعد از پوش:
```bash
php artisan taban:make-admin
php artisan serve
# ورود: http://127.0.0.1:8000/admin/login
# داشبورد: http://127.0.0.1:8000/admin/dashboard
```

---

## ۴. مراحل بعدی (در نوبت بعدی)

### تیکه دوم پنل مدیران (رفع همه لینک‌های `#` منو)
- مدیریت بیماران (فهرست، جستجو، ثبت بیمار جدید، پرونده بیمار)
- جواب‌های تصویربرداری (آپلود روی دیسک `private`، انتشار امن، لاگ)
- پرداخت‌های حضوری (`pos`/`cash`/`card_to_card`) و استردادها
- اتصال همه ۱۶ لینک باقی‌مانده منوی سمت راست + جستجوی بالای صفحه + نمایش صفحه اصلی سایت در `/`
- اصلاح کوچک ویوی `appointments/index.blade.php` برای نمایش `specialty` به جای `title`

### فاز دو — پنل کاربری بیمار
- ورود OTP (هش HMAC، انقضای ۲ دقیقه، سقف ۵ تلاش، چالش کد ملی/کد پرونده برای شماره‌های تکراری)
- داشبورد واقعی بیمار، فهرست/لغو نوبت‌ها
- دانلود امن جواب‌ها با `URL::temporarySignedRoute` (۱۵ دقیقه‌ای) و ثبت در `audit_logs`
- ویزارد ۴ مرحله‌ای رزرو آنلاین (قفل اسلات `DB::transaction + lockForUpdate + hold_expires_at = 15m`، فرم ایمنی و آپلود نسخه، تخفیف ۲۰٪ سمت سرور، درگاه پرداخت با `idempotency_key`، و دستور زمان‌بندی‌شده `appointments:release-holds`)
