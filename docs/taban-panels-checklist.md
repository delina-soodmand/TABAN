# 🧩 چک‌لیست کاربردی فردا — پنل مدیران و پنل کاربری TABAN

> **تاریخ تهیه:** ۹ دی ۱۴۰۵ / ۳۰ دسامبر ۲۰۲۶ (شب) — برای شروع کار فردا (پنجشنبه ۱۰ دی ۱۴۰۵ / ۲۰۲۶-۱۲-۳۱) روی پروژه `delina-soodmand/TABAN`.
> این سند نقشه راه عملی است؛ جزئیات فنی پنل بیمار در `downloads/taban-patient-blade/README-PATIENT.md` و جزئیات پنل ادمین در `downloads/taban-admin-blade/README-ADMIN.md` آمده است.
> ⚠️ در این محیط `php` نصب نیست؛ همه فرمان‌های `php` را روی سیستم خودت (یا سرور لوکال) اجرا کن.

---

## ۰. وضعیت دقیق فعلی ریپو (قبل از هر کاری)

### روی GitHub — `origin/main` در کامیت `45633de` («Add TABAN database migrations»)
- ۱۹ مایگریشن پایه (`2026_01_01_000001..000019`) + ۴ مایگریشن ارتقا (`2026_01_02_000001..000004`) ✅
- `docs/db-upgrades.md` ❌ (روی GitHub نیست)
- Seeders قدیمی: `ClinicBranchSeeder`, `DatabaseSeeder`, `PermissionSeeder`, `RoleSeeder`, `ServiceCategorySeeder` (نسخه‌های قبلی)
- بسته‌های Blade پنل ادمین/بیمار ❌
- کنترلر/روت پنل ❌ (`routes/web.php` فقط `/`؛ `routes/api.php` فقط `/user` با `auth:sanctum`)

### روی ریپوی لوکال `repos/TABAN` (شاخه `main`) — ۲ کامیت محلی که هنوز push نشده‌اند
| کامیت | چه چیزی اضافه می‌کند |
|---|---|
| `9eea3b2` | ۴ مایگریشن `2026_01_02_*` + `docs/db-upgrades.md` |
| `6fff332` | ۷ Seeder تکمیل‌شده: `ClinicBranchSeeder`, `ClinicSettingSeeder`, `DatabaseSeeder`, `DiscountSeeder`, `PermissionSeeder`, `RolePermissionSeeder`, `RoleSeeder` |

- git status لوکال تمیز است؛ `origin/main` عقب‌تر است (`git log --oneline origin/main..main` هر دو کامیت را نشان می‌دهد).
- فایل‌های zip آماده در `downloads/`: `taban-db-upgrades.zip`، `taban-seeders.zip`، `taban-admin-blade.zip`، `taban-patient-blade.zip` (جدید)، `taban-admin-preview.html`، `taban-patient-preview.html` (جدید).

### شکاف‌های کد فعلی (همه بررسی شد)
- `config/auth.php`: فقط گارد `web` با مدل `User`؛ گارد `staff`/`patient` وجود ندارد.
- `Patient` و `StaffUser` از `Illuminate\Database\Eloquent\Model` ارث می‌برند نه `Authenticatable`؛ `HasApiTokens` ندارند.
- `patients.phone` **unique نیست** (فقط index) → ورود OTP با شماره مشترک خانواده باید چالش تأیید داشته باشد.
- `$fillable`/`$casts` مدل‌ها ستون‌های ۴ مایگریشن جدید را ندارد (جدول کامل در بخش ۰.۱).
- مدل‌های `Discount`, `DiscountRedemption`, `BlogPost`, `ContactMessage` وجود ندارند (مایگریشن دارند).
- `config/app.php`: `timezone => 'UTC'` و `locale => 'en'` → باید `Asia/Tehran` و `fa` شود.
- `config/sanctum.php`: `'guard' => ['web']`.
- قید یکتایی بازه زمانی اسلات در DB نیست؛ باید با تراکنش + `lockForUpdate` و `hold_expires_at` مدیریت شود.
- `notification_templates` داده Seed ندارد.
- صفحه `public/frontend/taban-contact` هنوز می‌گوید «نوبت‌گیری تلفنی است» — بعد از فعال‌شدن رزرو آنلاین به‌روزرسانی شود.
- `AGENTS.md` پروژه درباره نصب Laravel Boost توضیح می‌دهد؛ تغییرش لازم نیست، فقط بدان که `CLAUDE.md` هم کپی آن است.

### ۰.۱ جدول تکمیل `$fillable` مدل‌ها (بعد از مایگریشن‌های `2026_01_02_*`)
| مدل | ستون‌های اضافه‌شده |
|---|---|
| `Patient` | `patient_code`, `created_by_staff_user_id` |
| `Service` | `online_discount_percent`, `online_booking_enabled`, `prep_instructions` |
| `Appointment` | `patient_insurance_id`, `discount_percent`, `discount_amount`, `discount_source`, `insurance_share_amount`, `final_price_snapshot`, `currency`, `referral_tracking_code`, `referring_doctor_name`, `referral_file_path`, `hold_expires_at` |
| `Payment` | `payment_method`, `ref_id`, `idempotency_key`, `recorded_by_staff_user_id` |
| `MedicalRecord` | `published_at`, `published_by_staff_user_id` |
| `FormTemplate` | `service_category_id` |

> `Appointment::$casts` باید `'status' => AppointmentStatus::class` را نگه دارد؛ همین باعث می‌شود کامپوننت `status-badge` مقدار enum را درست بخواند (`$status instanceof \BackedEnum`).

---

## ۱. فاز ۰ — زیرساخت (اول صبح، ~۳۰–۴۵ دقیقه)

### ۰.۱ Push کامیت‌های لوکال (اگر هنوز فقط لوکال است)
- [ ] `cd repos/TABAN && git log --oneline origin/main..main` → باید `6fff332` و `9eea3b2` را ببینی.
- [ ] `git push origin main` (فقط اگر خودت می‌خواهی؛ این دستور تغییر بیرونی است).
- [ ] `git status` تمیز بماند.

### ۰.۲ Seederها و دیتابیس
- [ ] `php artisan migrate --force` (۲۳ مایگریشن: ۱۹ پایه + ۴ ارتقا).
- [ ] `php artisan db:seed --force` — خروجی مورد انتظار:
  - ۷ نقش: `admin` (مدیر کل), `clinic_manager`, `receptionist`, `technician`, `doctor`, `accountant`, `content_editor`
  - ۲۷ مجوز در ۱۴ ماژول (جدول بخش ۲.۱)
  - `ClinicSettingSeeder`: `clinic_name`, `online_booking_discount_percent=20`, `booking_hold_minutes=15`, `default_currency=IRR`
  - `DiscountSeeder`: ردیف «تخفیف ۲۰ درصدی رزرو آنلاین» (`code=NULL`, `applies_to=online_booking`, `discount_type=percentage`, `value=20`)
  - `ClinicBranchSeeder`: `TABAN-MAIN` (شعبه مرکزی تابان); `ServiceCategorySeeder`: `mri`, `ct-scan`, `ultrasound`
- [ ] بررسی سریع: `php artisan tinker --execute="dump(App\Models\Role::pluck('name')->all(), App\Models\Permission::count(), DB::table('discounts')->get()->toArray(), App\Models\ClinicSetting::pluck('value','key')->all());"`
- [ ] اگر `RolePermissionSeeder` دوباره اجرا شد مشکلی نیست (`syncWithoutDetaching`).

### ۰.۳ `config/auth.php` — گارد دوگانه `staff` و `patient`
- [ ] در `guards` اضافه کن:
  ```php
  'staff'   => ['driver' => 'session', 'provider' => 'staff_users'],
  'patient' => ['driver' => 'session', 'provider' => 'patients'],
  ```
- [ ] در `providers` اضافه کن:
  ```php
  'staff_users' => ['driver' => 'eloquent', 'model' => App\Models\StaffUser::class],
  'patients'    => ['driver' => 'eloquent', 'model' => App\Models\Patient::class],
  ```
- [ ] در `config/sanctum.php`: `'guard' => ['web', 'patient', 'staff']`.
- [ ] در `config/app.php`: `'timezone' => 'Asia/Tehran'`, `'locale' => env('APP_LOCALE', 'fa')`, `'fallback_locale' => 'fa'`؛ در `.env`: `APP_LOCALE=fa`, `APP_TIMEZONE=Asia/Tehran`.
- [ ] در `config/filesystems.php` دیسک خصوصی صریح بساز:
  ```php
  'private' => ['driver' => 'local', 'root' => storage_path('app/private'), 'visibility' => 'private', 'throw' => true],
  ```

### ۰.۴ مدل‌ها — مراقبت از Reliese (هرگز دوباره `reliese:model` را روی مدل‌های دست‌خورده اجرا نکن بدون merge)
- [ ] `app/Models/Patient.php`: `extends Authenticatable` (از `Illuminate\Foundation\Auth\User as Authenticatable`)، `use SoftDeletes, HasApiTokens;`، `protected $guard = 'patient';`، `$fillable` + `patient_code`, `created_by_staff_user_id`.
- [ ] `app/Models/StaffUser.php`: همانند بالا با `$guard = 'staff'`; در `$casts` اضافه کن `'password' => 'hashed'`.
- [ ] `$fillable`/`$casts` جدول ۰.۱ را در مدل‌های `Service`, `Appointment`, `Payment`, `MedicalRecord`, `FormTemplate` کامل کن (و `hold_expires_at`, `published_at` را `datetime` cast کن).
- [ ] مدل‌های جدید بساز (مایگریشن دارند): `Discount`, `DiscountRedemption`, `BlogPost`, `ContactMessage` (با `$table`, `$fillable`, `$casts` ساده).
  - `Discount`: `applies_to`/`discount_type` string یا enum؛ `starts_at`/`ends_at` datetime.
  - `DiscountRedemption`: `discount_amount` float, `redeemed_at` datetime.
- [ ] `php artisan optimize:clear`.

---

## ۲. فاز ۱ — پنل مدیران (Admin Panel)

### ۲.۱ نقش‌ها و مجوزها (منبع: `RoleSeeder`, `PermissionSeeder`, `RolePermissionSeeder`)
**۷ نقش:** `admin` (دسترسی کامل `*`)، `clinic_manager`، `receptionist`، `technician`، `doctor`، `accountant`، `content_editor`.

**۲۷ مجوز (۱۴ ماژول):**
- `appointments`: `appointments.view`, `appointments.create`, `appointments.manage`, `appointments.cancel`
- `patients`: `patients.view`, `patients.manage`
- `imaging_results`: `imaging_results.view`, `imaging_results.upload`, `imaging_results.publish`
- `forms.manage` · `services.manage` · `doctors.manage`
- `devices`: `devices.manage`, `devices.maintenance`
- `schedules.manage` · `branches.manage`
- `payments`: `payments.view`, `payments.record` · `refunds.manage` · `insurances.manage`
- `content.manage`
- `staff.manage` · `roles.manage`
- `notifications.manage` · `integrations.manage`
- `audit_logs.view` · `settings.manage`

**نگاشت پیشنهادی مجوز به نقش (مطابق `RolePermissionSeeder` فعلی):**
- `admin`: همه ۲۷ مجوز.
- `clinic_manager`: همه به‌جز `roles.manage` (۲۶ مجوز).
- `receptionist`: `appointments.*` (۴)، `patients.view/manage`، `forms.manage`، `payments.view/record` (۹).
- `technician`: `appointments.view`، `patients.view`، `imaging_results.view/upload`، `forms.manage`، `devices.manage/maintenance`، `schedules.manage` (۸).
- `doctor`: `appointments.view`، `patients.view`، `imaging_results.view/publish` (۴).
- `accountant`: `appointments.view`، `patients.view`، `payments.view/record`، `refunds.manage`، `insurances.manage`، `audit_logs.view` (۷).
- `content_editor`: `content.manage`، `services.manage` (۲).

### ۲.۲ کپی بسته ادمین
- [ ] از `downloads/taban-admin-blade/` کپی کن:
  - `public/admin/css/admin.css`, `public/admin/js/admin.js`
  - `resources/views/admin/{layouts/master,partials/{sidebar,topbar,alerts},components/{kpi-card,status-badge},pages/{dashboard,appointments/index}}.blade.php`
- [ ] متغیرهای مورد انتظار ویوهای ادمین: `$stats`, `$todayAppointments`, `$deviceAlerts`, `$awaitingCallCount`, `$activeBranch`, `$appointments`, `$categories`, `$branches` (طبق README-ADMIN).

### ۲.۳ روت‌های ادمین (نام‌ها دقیقاً مطابق `Route::has` سایدبار/تاپ‌بار/صفحات)
میدل‌ور گروه: `['auth:staff']` + میدل‌ور مجوز سفارشی (پایین). پیشوند `/admin`، نام `admin.*`:
`admin.login` (GET/POST) · `admin.logout` (POST) · `admin.search` (GET)
| روت | مجوز لازم | کنترلر پیشنهادی |
|---|---|---|
| `admin.dashboard` | ورود پرسنل | `Admin\DashboardController@index` |
| `admin.appointments.index` / `.create` / `.store` / `.show` | `appointments.view` / `.create` | `Admin\AppointmentController` |
| `admin.appointments.status` (تغییر وضعیت) / `.confirm-call` | `appointments.manage` | `Admin\AppointmentStatusController` |
| `admin.appointments.cancel` | `appointments.cancel` | `Admin\AppointmentController@cancel` |
| `admin.patients.index` / `.show` / `.store` / `.update` | `patients.view` / `patients.manage` | `Admin\PatientController` |
| `admin.medical-records.index` / `.upload` / `.publish` | `imaging_results.view` / `.upload` / `.publish` | `Admin\MedicalRecordController` |
| `admin.forms.index` / `.store` | `forms.manage` | `Admin\FormTemplateController` |
| `admin.services.index` | `services.manage` | `Admin\ServiceController` |
| `admin.doctors.index` | `doctors.manage` | `Admin\DoctorController` |
| `admin.devices.index` | `devices.manage` | `Admin\DeviceController` |
| `admin.schedules.index` | `schedules.manage` | `Admin\ScheduleController` |
| `admin.branches.index` | `branches.manage` | `Admin\BranchController` |
| `admin.payments.index` / `.record` | `payments.view` / `payments.record` | `Admin\PaymentController` |
| `admin.insurances.index` | `insurances.manage` | `Admin\InsuranceController` |
| `admin.cancellation-policies.index` | `settings.manage` یا `appointments.manage` | `Admin\CancellationPolicyController` |
| `admin.posts.index` | `content.manage` | `Admin\BlogPostController` |
| `admin.contact-messages.index` | `content.manage` | `Admin\ContactMessageController` |
| `admin.staff.index` | `staff.manage` | `Admin\StaffUserController` |
| `admin.roles.index` | `roles.manage` | `Admin\RoleController` |
| `admin.notifications.index` | `notifications.manage` | `Admin\NotificationController` |
| `admin.integrations.index` | `integrations.manage` | `Admin\IntegrationController` |
| `admin.audit-logs.index` | `audit_logs.view` | `Admin\AuditLogController` |
| `admin.settings.index` | `settings.manage` | `Admin\SettingController` |

### ۲.۴ میدل‌ور مجوز و Policyها
- [ ] میدل‌ور `EnsureStaffPermission` (نام پیشنهادی، مثلاً `permission:appointments.view`):
  ```php
  // StaffUser::hasPermission(string $name): bool — از رابطه roles()->with('permissions') یا کش per-request
  public function hasPermission(string $name): bool {
      if ($this->roles->contains('name', 'admin')) return true;
      return $this->roles->flatMap->permissions->contains('name', $name);
  }
  public function hasRole(string ...$names): bool { return $this->roles->pluck('name')->intersect($names)->isNotEmpty(); }
  ```
  و در `bootstrap/app.php`: `$middleware->alias(['permission' => \App\Http\Middleware\EnsureStaffPermission::class]);`
- [ ] در `AppServiceProvider::boot()`: `Gate::before(fn ($user) => $user instanceof StaffUser && $user->hasRole('admin') ? true : null);`
- [ ] Policyها: `AppointmentPolicy` (view/update/cancel بر اساس مجوزهای `appointments.*` + برای `doctor`/`technician` فقط نوبت‌های مرتبط)، `MedicalRecordPolicy` (publish فقط `imaging_results.publish`)، `PaymentPolicy`، `PatientPolicy`، `StaffUserPolicy` (جلوگیری از حذف آخرین `admin`).
- [ ] لاگین پرسنل: `Admin\Auth\StaffLoginController` — ورود با `phone` یا `email` + `password` از گارد `staff`، بررسی `is_active = true` (غیرفعال → رد)، به‌روزرسانی `last_login_at`، `session()->regenerate()`.
- [ ] در `topbar.blade.php` ویو ادمین `auth('staff')->user()` خوانده می‌شود؛ پس گارد `staff` باید قبل از دیدن صفحات فعال باشد.

### ۲.۵ اولویت اجرای پنل ادمین برای فردا (MVP روز اول)
1. [ ] لاگین پرسنل + `auth:staff` + میدل‌ور `permission`.
2. [ ] داشبورد با آمار واقعی (نوبت‌های امروز، `awaiting_call`، جواب‌های منتشرنشده، پرداخت امروز).
3. [ ] صف نوبت‌ها: فیلتر وضعیت، جستجو، تأیید تماس پذیرش (`phone_call_completed`), تغییر وضعیت (`appointment_status_histories`), لغو.
4. [ ] بیماران: جستجو با نام/موبایل/کد ملی/`patient_code`، ثبت بیمار جدید (پذیرش)، پرونده بیمار.
5. [ ] جواب‌ها: آپلود فایل روی دیسک `private`، انتشار (`is_visible_to_patient=true`, `published_at`, `published_by_staff_user_id`) + صف ارسال پیامک (NotificationLog).
6. [ ] پرداخت حضوری: ثبت `payment_method` (`pos`/`cash`/`card_to_card`)، `ref_id`, `recorded_by_staff_user_id`؛ استرداد (`refunds`).
7. [ ] خدمات/ساعات کاری/قوانین لغو/بیمه‌ها/تنظیمات (بعد از MVP اگر وقت شد: وبلاگ، پیام‌های تماس، نقش‌ها، Audit).

---

## ۳. فاز ۲ — پنل کاربری بیمار (Patient Panel)

### ۳.۱ کپی بسته بیمار
- [ ] از `downloads/taban-patient-blade/` کپی کن: `public/patient/…` و `resources/views/patient/…` (فهرست کامل در README-PATIENT بخش ۱).
- [ ] پیش‌نمایش سریع بدون PHP: `downloads/taban-patient-preview.html` (تب‌های داشبورد/نوبت‌ها/رزرو/جواب‌ها/پرداخت‌ها/پروفایل + سوییچ موبایل/دسکتاپ).

### ۳.۲ ورود با OTP (گارد `patient`)
- [ ] روت‌های گروه `patient.auth.*` (جدول روت‌ها در README-PATIENT بخش ۳) + `guest:patient`.
- [ ] `Patient\Auth\OtpLoginController`:
  - [ ] `show`: فرم شماره موبایل (ویو ساده `patient/auth/login.blade.php` با همان CSS پنل؛ اختیاری در این بسته نیست).
  - [ ] `send`: نرمال‌سازی موبایل (ارقام فارسی → لاتین، `+98` → `0`)، `throttle:5,1`, فاصله ۶۰ ثانیه، کد ۶ رقمی، `code_hash = hash_hmac('sha256', $code, config('app.key'))`, `expires_at = now()->addMinutes(2)`, `purpose = 'login'`، پیام یکسان برای شماره ثبت‌نشده (عدم افشای وجود حساب).
  - [ ] `verify`: `lockForUpdate`, بررسی `expires_at > now()`, `consumed_at === null`, `attempts < 5`, مقایسه `hash_equals`; **چالش شماره تکراری**: اگر بیش از یک `Patient` با آن شماره بود، از بیمار «۴ رقم آخر کد ملی» یا «کد پرونده» بخواه؛ سپس `Auth::guard('patient')->login($patient)`, `session()->regenerate()`, ثبت `phone_verified_at`، `audit_logs` با `patient_id` (شماره تلفن نباید در audit به‌صورت کامل ذخیره شود).
  - [ ] `logout`: `Auth::guard('patient')->logout()`, invalidate session + regenerateToken.
- [ ] فرم ورود OTP هم باید RTL و با همون توکن‌ها باشد؛ در صورت نیاز با CSS موجود سریع ساخته می‌شود (کلاس‌های `.p-card`, `.form-control`, `.btn-p`).

### ۳.۳ موتور رزرو آنلاین (ویزارد ۴ مرحله‌ای)
- [ ] `create` (`patient.appointments.create`): داده‌های شعبه‌های فعال، خدمات فعال با `online_booking_enabled = true` و دسته‌بندی، درصد تخفیف از `ClinicSetting`/`discounts`، بیمه‌های ذخیره‌شده بیمار، `booking_hold_minutes` (۱۵).
- [ ] `hold` (`patient.appointments.hold`): اعتبارسنجی `service_id`, `clinic_branch_id`, اسلات؛ محاسبه `starts_at`/`ends_at` از `duration_minutes` + بافرها + `booking_lead_time_minutes`؛ بررسی تعارض داخل `DB::transaction` + `lockForUpdate` با شرط‌های `status IN (pending, awaiting_call, confirmed, checked_in, in_progress)` و برای `pending`ها `hold_expires_at > now()`؛ ساخت نوبت `pending` با `hold_expires_at = now()->addMinutes(15)` و `booking_source = 'website'`.
- [ ] `store` (`patient.appointments.store`): اعتبارسنجی ایمنی (بارداری/فلز/کربنات/حساسیت)، آپلود فایل ارجاع (`referral_file_path` روی دیسک `private`)، ذخیره `patient_insurance_id`, `referral_tracking_code`, `referring_doctor_name`؛ **محاسبه مبلغ فقط سمت سرور** (بخش ۴ README-PATIENT):
  - `discount_percent` = `services.online_discount_percent ?? clinic_settings.online_booking_discount_percent` (۲۰)
  - `discount_amount`, `discount_source = 'online_booking'`, `final_price_snapshot`, `currency = 'IRR'`, `service_price_snapshot`
  - ثبت `discount_redemptions` (یکتا روی `discount_id + appointment_id`)
  - اگر `service.requires_phone_call` بود → `status = awaiting_call`, `phone_call_completed = false`, بدون پرداخت آنلاین؛ در غیر این صورت رکورد `payments` (`pending`, `payment_method = 'gateway'`, `idempotency_key` یکتا) بساز و به درگاه (زرین‌پال) هدایت کن.
- [ ] `PaymentCallbackController@handle` (`patient.payments.callback`): قفل ردیف پرداخت (`lockForUpdate`)، اگر قبلاً `paid` است فقط صفحه موفق؛ مقایسه مبلغ برگشتی با `payments.amount`؛ تایید → `status = paid`, `paid_at`, `ref_id`, `gateway_response`; نوبت → `confirmed`, `hold_expires_at = null`؛ ثبت در `audit_logs`؛ صفحه نتیجه (موفق/ناموفق) با همان قالب پنل.
- [ ] دستور `appointments:release-holds`: لغو نوبت‌های `pending` که `hold_expires_at < now()` (`cancellation_reason = 'hold_expired'`, `cancelled_at = now()`)؛ زمان‌بندی هر دقیقه (`Schedule::command(...)->everyMinute()` در `routes/console.php`).
- [ ] `AppointmentController@cancel`: Policy مالکیت + بررسی قانون لغو (پیش‌فرض ۲۴ ساعت؛ `services.cancellation_deadline_hours` / `cancellation_policies.free_cancellation_before_hours`) → `status = cancelled`, `cancelled_at`, `cancellation_reason`؛ در صورت پرداخت آنلاین `refunds` با `status = pending` بساز؛ `appointment_status_histories` ثبت شود (`changed_by_staff_user_id = null` یعنی تغییر از طرف بیمار — ستون nullable است).
- [ ] `DashboardController`: نوبت بعدی + درخواست‌های `awaiting_call` + آخرین جواب‌ها + تعداد جواب جدید.

### ۳.۴ جواب‌های تصویربرداری (Signed URL)
- [ ] `MedicalRecordController@index`: فقط `patient_id = auth('patient')->id()` **و** `is_visible_to_patient = true` **و** `published_at IS NOT NULL`؛ همراه فایل‌ها.
- [ ] `download` (میدل‌ور `signed`): بررسی دوباره مالکیت/انتشار/دسته‌بندی، `Storage::disk($file->disk)->download($file->file_path, $file->original_name)`، هدر `Cache-Control: no-store`, ثبت `audit_logs` (`patient_id`, `action = 'medical_record.downloaded'`).
- [ ] در ویو، لینک‌ها از قبل با `URL::temporarySignedRoute(..., now()->addMinutes(15), ...)` ساخته می‌شوند؛ در `AppServiceProvider` در `Request::is('panel*')` نیازی به تغییر نیست چون نام روت‌ها `patient.*` است.
- [ ] `php artisan route:list --path=panel` باید روت `patient.records.download` را با میدل‌ور `signed` نشان دهد.

### ۳.۵ پرداخت‌ها و پروفایل
- [ ] `PaymentController@index`: `payments` بیمار با `appointments`، `refunds`؛ `summary` (جمع موفق، جمع تخفیف، تعداد استرداد)؛ `@method('POST')` پرداخت جدید برای ردیف `pending`.
- [ ] `ProfileController@index/update`: ویرایش نام، ایمیل، تولد، جنسیت، تلفن ثابت، استان/شهر، آدرس؛ کد ملی و موبایل فقط خواندنی؛ به‌روزرسانی `notification_preferences` (در این اسکیما جدول جدا ندارد — پیشنهاد: یک ردیف `clinic_settings`-مانند یا ستون JSON جدید `patients.notification_preferences` در مایگریشن `2026_01_02_000005`؛ یا فعلاً در `clinic_settings` با کلید `patient_prefs_{id}` ذخیره شود تا مایگریشن بعدی).
- [ ] `PatientInsuranceController@store/destroy`: بیمه جدید با آپلود سند روی دیسک `private`، `is_primary` (فقط یکی primary باشد → بقیه false در تراکنش)؛ حذف فقط بیمه خود بیمار (`policy`).
- [ ] `destroyOtherSessions`: `Auth::guard('patient')->logoutOtherDevices()` نیاز به پسورد دارد و مدل بیمار پسورد ندارد؛ راه‌حل: `DB::table('sessions')->where('user_id', $id)->...` با توجه به این‌که ستون `user_id` در جدول sessions برای گارد بیمار `patient_id` نیست → یا رکوردهای نشست را با `Auth::guard('patient')` و `session` ذخیره‌شده پاک کن یا فعلاً این قابلیت را غیرفعال نگه دار (دکمه در ویو با `Route::has` مخفی می‌شود).

### ۳.۶ ترتیب اجرای پیشنهادی روز دوم (بعد از فاز ادمین)
1. [ ] گارد `patient` + OTP login/verify/logout.
2. [ ] داشبورد (داده واقعی) + نوبت‌ها (ایندکس/لغو).
3. [ ] جواب‌ها + دانلود Signed URL + Audit.
4. [ ] ویزارد رزرو: مرحله ۱–۲ (`hold`) → مرحله ۳ (ایمنی/ارجاع/بیمه) → مرحله ۴ + پرداخت.
5. [ ] پرداخت‌ها + پروفایل/بیمه‌ها.
6. [ ] زمان‌بندی `release-holds` + تست کامل.

---

## ۴. دستورهای بررسی (روی سیستم خودت با PHP)

```bash
# ۱) سینتکس PHP همه فایل‌های جدید
find app routes config database -name "*.php" -print0 | xargs -0 -n1 php -l

# ۲) پاک‌سازی کش‌ها و مهاجرت + سید
php artisan optimize:clear
php artisan migrate --force
php artisan db:seed --force

# ۳) بررسی روت‌ها و میدل‌ورها
php artisan route:list --path=panel
php artisan route:list --path=admin
php artisan schedule:list

# ۴) کامپایل ویوهای Blade (سریع‌ترین راه گرفتن خطای سینتکس Blade)
php artisan view:cache && php artisan view:clear

# ۵) تست‌ها
php artisan test

# ۶) اجرای سرور و تست دستی
php artisan serve
# پنل بیمار: http://127.0.0.1:8000/panel
# پنل ادمین: http://127.0.0.1:8000/admin
# پیش‌نمایش استاتیک فرانت: http://127.0.0.1:8000/frontend/taban-home/index.html

# ۷) بررسی سریع داده‌های Seeder
php artisan tinker --execute="dump(App\Models\Role::pluck('name')->all()); dump(App\Models\Permission::count()); dump(DB::table('discounts')->pluck('name','value')->all()); dump(App\Models\ClinicSetting::pluck('value','key')->all());"
```

**چک‌های امنیتی دستی بعد از اجرا:**
- [ ] با گارد `patient` یک بیمار دیگر را با تغییر `{appointment}` / `{record}` در URL باز کن → باید ۴۰۴ بدهد.
- [ ] لینک دانلود را ۱۶ دقیقه بعد باز کن → باید ۴۰۳ (منقضی) بدهد.
- [ ] در کال‌بک درگاه، صفحه موفق را دوبار refresh کن → پرداخت/رزرو نباید دوباره ثبت شود.
- [ ] یک اسلات را رزرو کن، ۱۵ دقیقه صبر کن (یا `hold_expires_at` را دستی در tinker به گذشته بگذار) و `php artisan appointments:release-holds` را اجرا کن → نوبت `cancelled` شود.
- [ ] دو درخواست هم‌زمان برای یک اسلات بفرست → فقط یکی موفق شود.

---

## ۵. ریسک‌ها و نکات مهم

- **Reliese:** با اجرای مجدد `reliese:model` همه `$fillable`/`$casts`/traitها/رابطه‌های دستی پاک می‌شوند؛ بعد از فاز ۰ دیگر اجرایش نکنید.
- **Seeded roles:** نام `admin` است (نه `super_admin` که در متن قدیمی README-ADMIN بود). Gate::before باید بر اساس `admin` باشد.
- **`Appointment::$casts['status']`** به enum است؛ در شیت‌های ادمین و بیمار اگر مستقیم در رشته‌ها استفاده می‌کنید، از `$appointment->status->value` استفاده کنید.
- **`patients.phone` تکراری:** حتماً چالش کد ملی/کد پرونده در OTP پیاده شود.
- **قفل اسلات:** قید unique در DB نیست؛ اتکا به `DB::transaction + lockForUpdate` الزامی است.
- **ارز:** ذخیره ریال (`IRR`)، نمایش تومان (`÷ ۱۰`) — در تمام پنل‌ها یکدست.
- **`.env`:** کلیدهای زرین‌پال (merchant-id، callback URL، sandbox) و پنل پیامکی در `.env` قرار بگیرد؛ هیچ کلیدی در کد commit نشود.
- **صفحه فرانت‌اند:** متن «نوبت‌گیری تلفنی است» در `taban-home` و `taban-contact` بعد از فعال‌شدن رزرو آنلاین اصلاح شود.
- **GitHub:** تا وقتی خودت دستور push/PR را اجرا نکنی، این بسته‌ها فقط در `downloads/` هستند و به ریپو دست نزده‌اند.

---

## ۶. چک‌لیست سریع صبح → شب

- [ ] صبح: `git push origin main` (اختیاری) → `migrate` + `db:seed` → تست Seeder
- [ ] صبح: `config/auth.php` دوگارد + `sanctum` + `config/app.php` + دیسک `private`
- [ ] صبح: مدل‌ها (Authenticatable/HasApiTokens/fillable) + ۴ مدل جدید
- [ ] ظهر: کپی بسته ادمین + میدل‌ور `permission` + Policyها + لاگین پرسنل
- [ ] ظهر: داشبورد ادمین + صف نوبت‌ها + بیماران
- [ ] عصر: جواب‌ها/آپلود/انتشار + پرداخت حضوری/استرداد
- [ ] عصر: کپی بسته بیمار + OTP login
- [ ] شب: ویزارد رزرو + پرداخت آنلاین + `release-holds` + Signed URL + تست نهایی
