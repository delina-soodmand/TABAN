# گزارش پیشرفت TABAN — بستهٔ انتشار ۲۰۲۷-۰۱-۰۱

- **تاریخ:** جمعه ۱۱ دی ۱۴۰۵ / ۱ ژانویه ۲۰۲۷
- **ریپو:** `https://github.com/delina-soodmand/TABAN`
- **کامیت پایه (`origin/main`):** `15ecd50` — *Add TABAN admin and patient panels*
- **بستهٔ انتشار:** `taban-full-release-v2-2027-01-01.zip` — ۱۱۲ فایل (۱۰۸ فایل جدید/تغییریافتهٔ کد + ۴ سند)

این گزارش خلاصهٔ همهٔ تغییرات روی `15ecd50` است که در بستهٔ انتشار تجمیع شده‌اند. راهنمای استقرار در `README.md` آمده است.

---

## ۱. خلاصهٔ بخش‌های انجام‌شده از `15ecd50`

### الف) UI، سایدبار، حسابرسی و فرانت عمومی
- ارتقای `public/admin/css/admin.css` و `public/admin/js/admin.js` و همراستاسازی `resources/views/admin/layouts/master.blade.php`، `partials/sidebar.blade.php` و `partials/topbar.blade.php` (منوی موبایل با `#admin-sidebar` و `data-sidebar-close`، گروه‌های بازشوی سایدبار، حفظ `[data-confirm]` روی لینک‌های غیر POST).
- اتصال دکمه‌های نوبت‌گیری و لینک‌های فوتر در `public/frontend/taban-home/index.html`، `taban-services/index.html` و `taban-contact/index.html` به `/panel/appointments/create`، `/panel/login` و `/admin/login`.
- گزارش حسابرسی (`admin/audit-logs`): برچسب‌های فارسی، نمایش «فیلد / قبل / بعد»، تاریخ شمسی، ماسک اطلاعات حساس، مخفی‌سازی IP خام و خروجی CSV. برچسب‌های جدید `roles.*`، `payment.late_after_cancel`، `payment.verify_unknown` و `auth.admin_login_throttled` اضافه شدند.

### ب) CRUD کامل ۸ منبع پایه
- **پزشکان:** ساخت هم‌زمان حساب کاربری + پروفایل یا اتصال به پرسنل موجود (`doctors/create`, `edit`, `_profile_fields`).
- **پرسنل:** فهرست، ساخت، ویرایش، نقش‌ها، فعال/غیرفعال‌سازی، محافظت از آخرین مدیر کل فعال.
- **خدمات و دسته‌بندی‌ها:** CRUD، اتصال دستگاه‌ها، `online_booking_enabled` و `deposit_amount`.
- **فرم‌ها و سؤال‌ها:** CRUD قالب فرم و سؤال‌های پیش‌نیاز نوبت.
- **دستگاه‌ها:** CRUD + ثبت و تغییر وضعیت سوابق نگهداری (`device_maintenance_records`).
- **شعبه‌ها:** CRUD شعبه‌ها.
- **شرکت‌های بیمه:** CRUD + خروجی CSV.
- **قوانین لغو نوبت:** CRUD سیاست‌های لغو.

### پ) تخفیف‌ها، گزارش‌ها، خروجی‌ها، تقویم و چاپ
- **کدهای تخفیف (`admin/discounts`):** CRUD کامل، محدودیت سقف/تعداد/بازهٔ زمانی با تقویم شمسی، گزارش مصرف (`discount_redemptions`) و محافظت از حذف تخفیف استفاده‌شده.
- **گزارش‌ها (`admin/reports`):** درآمد خالص (منهای استردادهای پردازش‌شده)، روند روزانه با نمودار SVG آفلاین، مقایسهٔ شعبه‌ها، ۱۰ خدمت پرکار، سهم بیمه/بیمار و نسبت رزرو آنلاین به حضوری/تلفنی.
- **خروجی CSV:** UTF-8 با BOM، سازگار با اکسل فارسی و محافظت در برابر CSV Formula Injection برای نوبت‌ها، پرداخت‌ها، بیمه‌ها و لاگ حسابرسی.
- **تقویم نوبت‌ها (`admin/appointments/calendar`):** نمای روزانه و هفتگی به تفکیک دستگاه/پزشک/خدمت، ناوبری شمسی و لینک ثبت نوبت از سلول‌های آزاد.
- **چاپ رسید و برگهٔ نوبت:** `admin/payments/{payment}/receipt` و `admin/appointments/{appointment}/slip` با استایل `@media print` مستقل و آفلاین.
- **جابه‌جایی نوبت:** `reschedule` با قفل، بررسی هم‌پوشانی بیمار/منابع و ثبت در حسابرسی؛ دکمهٔ «+ ثبت نوبت برای این بیمار» در پروندهٔ بیمار.

### ت) ۶ قانون واقعی کلینیک
پیاده‌سازی کامل برگهٔ پاسخ‌های کلینیک همراه با مایگریشن `2026_01_03_000001_apply_real_clinic_rules.php`، `app/Support/ClinicSettings.php` و کلیدهای جدید در `ClinicSettingSeeder`:

1. **فقط بیعانه:** `payment_mode=deposit_only` و `show_service_prices_to_patients=0`؛ در رزرو آنلاین مبلغ قابل پرداخت برابر `services.deposit_amount` است و `payments.type = deposit` ثبت می‌شود؛ در پنل بیمار قیمت کامل/تخفیف/سهم بیمه پنهان است.
2. **لغو آنلاین غیرفعال:** `allow_patient_cancellation=0`؛ دکمهٔ لغو بیمار پنهان و درخواست مستقیم رد می‌شود؛ لغو/استرداد فقط از پذیرش/مدیریت.
3. **اتباع خارجی:** ستون‌های `patients.is_foreign` و `patients.passport_number` با اعتبارسنجی پاسپورت (۶–۲۰ کاراکتر `^[A-Z0-9-]+$`) و قاعدهٔ `ir_national_id` برای ایرانی‌ها.
4. **نسخهٔ بیمه‌ای:** برای نوبت بیمه‌ای، کد رهگیری نسخه یا فایل نسخه اجباری است؛ نوبت آزاد (بدون بیمه) نسخه نمی‌خواهد.
5. **جواب دو مرحله‌ای با مهلت ۷ روزه:** ستون‌های `medical_records.images_ready_at`, `report_ready_at`, `download_expires_at`؛ اکشن‌های `images-ready`, `report-ready`, `extend-download`؛ دانلود پس از پایان مهلت مسدود و ثبت‌شده در حسابرسی.
6. **نوبت اورژانسی پذیرش:** `appointments.is_emergency_slot`، `emergency_slots_per_day=2`؛ ثبت با `priority='urgent'` و نشان «🚨 اورژانسی» در فهرست/تقویم/جزئیات.

سند اتصال پیشنهادی مهر (HIS/PACS/RIS) در `docs/MEHR-HIS-PACS-INTEGRATION-SPEC.md` اضافه شد.

### ث) سیدر داده نمونهٔ توسعه
- **`database/seeders/DemoDataSeeder.php`:** کاملاً idempotent و opt-in؛ در `DatabaseSeeder` ثبت نشده و روی `APP_ENV=production` بدون `--force` متوقف می‌شود.
- پوشش کامل صفحات پنل: ۱۶ حساب پرسنل در همهٔ ۷ نقش، بیماران، بیمه‌ها، ۱۸۰ نوبت، پرداخت/استرداد، نتایج تصویربرداری، تخفیف‌ها، فرم‌ها، برنامهٔ کاری، دستگاه‌ها، مقالات، پیام‌های تماس، اعلان‌ها و حسابرسی.
- رمز حساب‌های نمونه **فقط توسعه‌ای** است: `Taban@1405` (فهرست حساب‌ها در `README.md`).

### ج) مدیران کل و ماتریس سطح دسترسی
- **`app/Http/Middleware/EnsureSuperAdmin.php`:** ورود با گارد `staff`، `is_active=true` و نقش `admin`؛ غیرمدیر → `403` با پیام فارسی.
- **`app/Http/Controllers/Admin/RoleAccessController.php`** و صفحهٔ `admin/roles`:
  - مدیریت مدیران کل: افزودن، ارتقای پرسنل موجود، حذف نقش `admin` (با محافظت از خود و آخرین مدیر کل فعال).
  - ماتریس دسترسی ۶ نقش غیرمدیر روی ۲۷ مجوز در ۱۷ گروه فارسی؛ نقش `admin` قفل و غیرقابل تغییر است.
  - ثبت `roles.permissions_updated` در `audit_logs` با تغییرات قبل/بعد.
- **۵ مسیر جدید** در `routes/admin.php` با `EnsureSuperAdmin` (همگی زیر `/admin/roles`).
- **رفع Privilege Escalation در `StaffController`:** بینندهٔ غیرمدیر نمی‌تواند حساب‌های `admin` را ویرایش/غیرفعال کند یا نقش `admin` را به کسی بدهد؛ در UI نشان «🔒 فقط مدیر کل» نمایش داده می‌شود.
- سایدبار: لینک «مدیران کل و سطح دسترسی» فقط برای مدیر کل رندر می‌شود.

### چ) هاردنینگ امنیت، رزرو و پرداخت
- **State Machine نوبت** (`AppointmentStateMachine`): انتقال‌های مجاز بین وضعیت‌ها اعتبارسنجی می‌شود.
- **سرویس مرکزی لغو** (`AppointmentCancellationService`): همهٔ مسیرهای لغو (ادمین، بیمار، انقضای مهلت، پرداخت ناموفق) از یک نقطهٔ تراکنشی با ثبت تاریخچه/حسابرسی و آزادسازی سهمیهٔ تخفیف عبور می‌کنند.
- **قفل کانونیکال** (`BookingLockHelper`): ترتیب ثابت `patients → services → devices → doctor_profiles → appointments` برای رفع deadlock و رفع ریسک دستگاه/پزشک مشترک.
- **هاردنینگ پرداخت:** `PaymentGatewayManager::verify()` سه حالت `verified` / `failed` / `unknown` با تطبیق دقیق مبلغ؛ فراخوانی HTTP درگاه بیرون از `DB::transaction`؛ `unknown` هیچ پرداخت/نوبتی را خراب نمی‌کند؛ پرداخت پس از لغو/انقضا هرگز نوبت را احیا نمی‌کند و `late_after_cancel` ثبت می‌شود.
- **`GET → POST` برای شروع پرداخت:** `payments/{payment}/pay` اکنون `POST` است و فرم آن در `patient/payments/index.blade.php` توکن CSRF دارد.
- **سهمیهٔ اتمیک تخفیف:** قفل ردیف قانون تخفیف پیش از بررسی سقف مصرف؛ ثبت امن `discount_redemptions` با `try/catch`.
- **دقت مبلغ:** کش `payments.amount` از `float` به `decimal:0` تغییر کرد (ریال، بدون خطای شناور).
- **SmsService** (`app/Services/Sms/SmsService.php` + `config/services.php`): ۴ سناریوی واقعی (`otp_login`, `appointment_confirmed`, `appointment_reminder_24h`, `result_ready`)؛ در local/testing درایور `log` کد OTP را در لاگ می‌نویسد؛ در production درایور log/خالی صادقانه `ok=false` برمی‌گرداند؛ استاب‌های کاوه‌نگار/ملی‌پیامک/قاصدک آمادهٔ تکمیل.
- **OTP:** هنگام شکست ارسال پیامک، رکورد OTP رول‌بک می‌شود و پیام فارسی روشن نمایش داده می‌شود؛ خروج بیمار فقط از گارد `patient` است.
- **نشست بیمار:** `EnsurePatientSessionCurrent` فقط گارد `patient` را خارج می‌کند و نشست فعال `staff` در همان مرورگر را از بین نمی‌برد.
- **فایل پزشکی:** دانلود ادمین و بیمار فقط از دیسک `private` مجاز است؛ هر دیسک دیگری `404`.
- **ورود مدیر:** RateLimiter ترکیبی `identifier|ip` (۵ تلاش / ۶۰ ثانیه)، پیام فارسی با ثانیهٔ باقی‌مانده، صفرشدن روی ورود موفق و `throttle:10,1` روی مسیر.
- **۱۵ تست Feature جدید** در `tests/Feature/TabanSecurityAndRulesTest.php` با ۱۷۴ assertion.

---

## ۲. فایل‌های کلیدی جدید

- `app/Http/Controllers/Admin/CalendarController.php`
- `app/Http/Controllers/Admin/DiscountController.php`
- `app/Http/Controllers/Admin/ExportController.php`
- `app/Http/Controllers/Admin/ReportController.php`
- `app/Http/Controllers/Admin/RoleAccessController.php`
- `app/Http/Middleware/EnsureSuperAdmin.php`
- `app/Services/Booking/AppointmentCancellationService.php`
- `app/Services/Booking/AppointmentStateMachine.php`
- `app/Services/Booking/BookingLockHelper.php`
- `app/Services/Sms/SmsService.php`
- `app/Support/ClinicSettings.php`
- `database/migrations/2026_01_03_000001_apply_real_clinic_rules.php`
- `database/seeders/DemoDataSeeder.php`
- `tests/Feature/TabanSecurityAndRulesTest.php`
- `docs/MEHR-HIS-PACS-INTEGRATION-SPEC.md`
- `docs/db-upgrades.md`
- `docs/TABAN-PROGRESS-REPORT-2027-01-01.md`

---

## ۳. راستی‌آزمایی انجام‌شده روی همین بسته

| بررسی | نتیجه |
|---|---|
| `php -l` روی همهٔ فایل‌های PHP درخت کامل (PHP 8.4.23 CLI) | ۲۶۵ فایل — بدون خطا |
| `php -l` روی قطعه‌های PHP استخراج‌شده از ۴۶ فایل Blade تغییریافته/جدید | ۲۷۱۲ قطعه — بدون خطا |
| توازن دایرکتیوهای Blade در ۴۶ فایل تغییریافته/جدید | ۰ مشکل |
| Closureهای `with`/`load`/`loadMissing` با typehint `Builder`/`EloquentBuilder` | ۰ مورد |
| `php artisan route:list --json` روی درخت مونتاژشده (Laravel 13.45.0) | ۱۲۹ مسیر `admin.*` · ۲۳ مسیر `patient.*` |
| مسیر `patient.payments.pay` | `POST panel/payments/{payment}/pay` |
| میدل‌ور ۵ مسیر `admin.roles*` | شامل `EnsureSuperAdmin` |
| `php artisan view:cache` و `view:clear` | موفق |
| `php artisan migrate:fresh --seed --force` روی SQLite موقت | موفق (همهٔ ۲۶ مایگریشن + ۷ سیدر پایه) |
| `php artisan db:seed --class=DemoDataSeeder --force` | موفق (حدود ۴۴ ثانیه) |
| `vendor/bin/phpunit --filter TabanSecurityAndRulesTest` | `OK (15 tests, 174 assertions)` |
| `git status` در `repos/TABAN` | تمیز (هیچ تغییری در working tree ریپو داده نشد) |
| بررسی امنیتی/حریم خصوصی بسته | بدون `.env`، `.sqlite`، `*.log`، `vendor/`، `node_modules/` و بدون داده شخصی/مسیر محلی |

---

## ۴. تغییرات رفتاری عمدی (Breaking/Behavior Changes)

1. **وضعیت‌های پایانی نوبت:** `cancelled`، `completed` و `no_show` پایانی هستند؛ «بازکردن» نوبت لغوشده با تغییر وضعیت دیگر ممکن نیست و باید نوبت تازه ثبت شود.
2. **شروع پرداخت `POST` است:** `GET /panel/payments/{payment}/pay` دیگر کار نمی‌کند (عمدی، برای جلوگیری از trigger توسط prefetch/crawler)؛ فرم CSRF در صفحهٔ پرداخت‌ها قرار دارد.

---

## ۵. کارهای باقی‌مانده برای فازهای بعد

- **پیامک واقعی:** تکمیل متدهای `sendViaKavenegar()` / `sendViaMelipayamak()` / `sendViaGhasedak()` در `SmsService` و دریافت کلید API از پنل پیامکی کلینیک (اسکلت و ۴ سناریو آماده است).
- **درگاه پرداخت زنده:** تنظیم `ZARINPAL_MERCHANT_ID` واقعی، `PAYMENT_SANDBOX=false` و تست پرداخت واقعی؛ افزودن نماد اعتماد (Enamad) به فرانت.
- **اتصال مهر (HIS/PACS/RIS):** پس از دریافت مستندات API کلینیک/مهر، پیاده‌سازی Endpointها و رویدادهای سند `docs/MEHR-HIS-PACS-INTEGRATION-SPEC.md`.
- **فرانت عمومی داینامیک:** جایگزینی صفحات استاتیک `public/frontend/` با داده‌های واقعی دیتابیس (خدمات، پزشکان، مقالات، تماس).
- **تست‌های هم‌زمانی/رول‌بک MySQL:** تست واقعی قفل‌ها، سهمیهٔ تخفیف و پرداخت هم‌زمان روی MySQL (تست‌های فعلی روی SQLite in-memory هستند).
- **استقرار production:** سرور/VPS، SSL، cron (`schedule:run`)، صف/کش، پشتیبان‌گیری دیتابیس و دیسک خصوصی، مانیتورینگ.
- **۱۵ پاسخ باقی‌ماندهٔ کلینیک:** جزئیات عملیاتی که هنوز از مدیران کلینیک دریافت نشده (مثلاً محتوای دقیق پیامک‌ها، سیاست‌های استرداد، ساختار شیفت پزشکان و ...).
