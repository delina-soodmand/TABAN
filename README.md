# TABAN — سامانهٔ مرکز تصویربرداری پزشکی تابان

سامانهٔ کامل تابان برای مرکز تصویربرداری پزشکی تابان (دو شعبه در ساری: جادهٔ دریا و امیرمازندرانی)؛ شامل **سایت عمومی**، **پنل بیمار** و **پنل مدیریت**.

- **فریم‌ورک:** Laravel 13 · PHP 8.3+
- **دیتابیس:** MySQL (در محیط توسعه SQLite هم پشتیبانی می‌شود)
- **تقویم/محلی‌سازی:** `Asia/Tehran` · `fa` · تاریخ شمسی (Jalali) · ریال (`IRR`) به‌عنوان واحد ذخیرهٔ مبالغ
- **بخش‌ها:**
  - سایت عمومی استاتیک: `public/frontend/`
  - پنل بیمار (ورود با OTP): `/panel`
  - پنل مدیریت (ورود پرسنل با گارد `staff`): `/admin`

---

## پیش‌نیازها

- PHP 8.3 یا بالاتر با افزونه‌های `pdo_mysql`/`pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `zip`
- Composer 2
- MySQL 8 (توصیه‌شده برای استقرار) یا SQLite برای توسعه/تست
- Node.js فقط در صورت نیاز به build دارایی‌های Vite (دارایی‌های پنل‌ها و فرانت استاتیک هستند)

---

## راه‌اندازی سریع

```bash
cp .env.example .env
composer install
php artisan key:generate
```

بانک اطلاعاتی را در `.env` تنظیم کنید (`DB_CONNECTION=mysql` و `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`). سپس:

```bash
php artisan migrate
php artisan db:seed
php artisan db:seed --class=ClinicSettingSeeder
php artisan taban:make-admin
php artisan serve
```

- `php artisan db:seed` سیدرهای پایهٔ `DatabaseSeeder` را اجرا می‌کند (`RoleSeeder`, `PermissionSeeder`, `RolePermissionSeeder`, `ClinicBranchSeeder`, `ServiceCategorySeeder`, `ClinicSettingSeeder`, `DiscountSeeder`). اجرای جداگانهٔ `ClinicSettingSeeder` بی‌خطر و idempotent است و مقادیر موجود کلینیک را بازنویسی نمی‌کند.
- `php artisan taban:make-admin` حساب مدیر کل می‌سازد یا به‌روزرسانی می‌کند (بدون رمز ثابت در کد؛ رمز را به‌صورت تعاملی یا با گزینهٔ `--password` می‌گیرد).

### داده نمونه برای محیط توسعه (فقط local/dev)

`DemoDataSeeder` اختیاری است و **فقط برای محیط توسعه/تست** است؛ در `DatabaseSeeder` ثبت نشده تا در production به‌طور تصادفی اجرا نشود:

```bash
php artisan db:seed --class=DemoDataSeeder --force
```

> ⚠️ **هشدار:** این سیدر داده‌های آزمایشی می‌سازد و رمز عبور همهٔ ۱۶ حساب نمونه `Taban@1405` است. **هرگز روی دیتابیس production اجرا نکنید**؛ پیش از هر استقرار واقعی باید این حساب‌ها حذف یا رمزشان تغییر داده شود. این سیدر روی `APP_ENV=production` بدون `--force` متوقف می‌شود.

حساب‌های کلیدی نمونه (ورود از `/admin/login` با ایمیل یا موبایل):

| نقش | ایمیل | موبایل |
|---|---|---|
| `admin` — مدیر کل | `admin@tabanclinic.ir` | `09111000001` |
| `clinic_manager` — مدیر اجرایی | `manager@tabanclinic.ir` | `09111000002` |
| `receptionist` — پذیرش | `reception1@tabanclinic.ir` | `09111000003` |
| `receptionist` — پذیرش ۲ | `reception2@tabanclinic.ir` | `09111000004` |
| `technician` — تکنسین | `tech1@tabanclinic.ir` | `09111000005` |
| `technician` — تکنسین ۲ | `tech2@tabanclinic.ir` | `09111000006` |
| `accountant` — مالی | `finance@tabanclinic.ir` | `09111000007` |
| `content_editor` — ادمین محتوا | `content@tabanclinic.ir` | `09111000008` |
| `doctor` — پزشک | `dr.rezaei@tabanclinic.ir` | `09111000009` |
| `doctor` — پزشک | `dr.kazemi@tabanclinic.ir` | `09111000010` |
| `doctor` — پزشک | `dr.taheri@tabanclinic.ir` | `09111000011` |
| `doctor` — پزشک | `dr.nouri@tabanclinic.ir` | `09111000012` |
| `doctor` — پزشک | `dr.moradi@tabanclinic.ir` | `09111000013` |
| `doctor` — پزشک | `dr.sharifi@tabanclinic.ir` | `09111000014` |
| `doctor` — پزشک | `dr.ghasemi@tabanclinic.ir` | `09111000015` |
| `doctor` — پزشک (غیرقابل‌رزرو) | `dr.soltani@tabanclinic.ir` | `09111000016` |

رمز عبور همه: `Taban@1405` — فقط local/dev.

### زمان‌بند (ReleaseExpiredHolds)

نوبت‌های آنلاین پرداخت‌نشده پس از پایان `hold_expires_at` باید آزاد شوند. فرمان `appointments:release-holds` در `routes/console.php` هر دقیقه زمان‌بندی شده است:

```bash
# در محیط توسعه
php artisan schedule:work

# در production با cron
* * * * * cd /path/to/taban && php artisan schedule:run >> /dev/null 2>&1
```

---

## متغیرهای محیطی کلیدی

| کلید | توضیح |
|---|---|
| `BOOKING_HOLD_MINUTES` | مدت نگه‌داشتن موقت اسلات (پیش‌فرض ۱۵ دقیقه؛ در `clinic_settings` هم ذخیره می‌شود) |
| `BOOKING_SLOT_STEP_MINUTES` | فاصلهٔ زمانی بین اسلات‌های پیشنهادی (پیش‌فرض ۳۰) |
| `BOOKING_HORIZON_DAYS` | تعداد روزهای قابل رزرو در آینده (پیش‌فرض ۷) |
| `BOOKING_DEFAULT_HOURS_FALLBACK` | در صورت نبودن `working_hours`، از ساعت پیش‌فرض استفاده شود؟ |
| `BOOKING_DEFAULT_START` / `BOOKING_DEFAULT_END` | بازهٔ ساعت پیش‌فرض (`09:00` تا `18:00`) |
| `PAYMENT_GATEWAY` | درگاه پرداخت (پیش‌فرض `zarinpal`) |
| `PAYMENT_SANDBOX` | شبیه‌ساز محلی درگاه؛ فقط در `local/testing` معتبر است و در production باید `false` باشد |
| `ZARINPAL_MERCHANT_ID` | مرچنت آیدی واقعی زرین‌پال (خالی در `.env.example`؛ در production پر شود) |
| `ZARINPAL_BASE_URL` / `ZARINPAL_TIMEOUT` | آدرس و مهلت درگاه زرین‌پال |
| `SMS_DRIVER` | درایور پیامک: `log` (پیش‌فرض توسعه)، `kavenegar` / `melipayamak` / `ghasedak` |
| `SMS_FROM` | شمارهٔ فرستندهٔ پیامک |
| `KAVENEGAR_API_KEY` / `MELIPAYAMAK_USERNAME` / `MELIPAYAMAK_PASSWORD` / `MELIPAYAMAK_API_KEY` / `GHASEDAK_API_KEY` | کلیدهای اختیاری ارائه‌دهندگان پیامک (در `config/services.php`) |

> در production، `SMS_DRIVER=log` هرگز موفقیت جعلی برنمی‌گرداند؛ `SmsService` صادقانه `ok=false` با پیام «سامانه پیامکی واقعی پیکربندی نشده است.» برمی‌گرداند. برای go-live کلیدهای واقعی و تکمیل متدهای `sendVia*()` در `app/Services/Sms/SmsService.php` لازم است.

---

## مسیرها (Routes)

| مسیر | توضیح |
|---|---|
| `/` | ریدایرکت به `/frontend/taban-home/index.html` |
| `/frontend/taban-home/index.html` | پیش‌نمایش صفحهٔ اصلی سایت عمومی |
| `/frontend/taban-services/index.html` / `/frontend/taban-contact/index.html` | خدمات و تماس |
| `/panel/login` | ورود بیمار با شماره موبایل و رمز یک‌بارمصرف (OTP) |
| `/panel/dashboard` | داشبورد بیمار |
| `/panel/appointments/create` | ویزارد رزرو آنلاین |
| `/panel/appointments` | نوبت‌های بیمار |
| `/panel/records` | نتایج تصویربرداری (دانلود امن با URL امضاشده) |
| `/panel/payments` | پرداخت‌ها |
| `/panel/profile` | پروفایل و بیمه‌های بیمار |
| `/admin/login` | ورود پرسنل |
| `/admin/dashboard` | داشبورد مدیریت |
| `/admin/appointments` | صف نوبت‌ها |
| `/admin/appointments/calendar` | تقویم روزانه/هفتگی نوبت‌ها |
| `/admin/payments` / `/admin/payments/{payment}/receipt` | پرداخت‌ها و رسید چاپی |
| `/admin/medical-records` | نتایج تصویربرداری (انتشار، مرحلهٔ تصاویر/گزارش) |
| `/admin/discounts` | کدهای تخفیف و گزارش مصرف |
| `/admin/reports` | گزارش‌های مالی و عملیاتی |
| `/admin/audit-logs` | لاگ حسابرسی |
| `/admin/roles` | مدیران کل و ماتریس دسترسی نقش‌ها — **فقط مدیر کل** |
| `/admin/settings` | تنظیمات کلینیک (قوانین واقعی) |

- مسیرهای پنل مدیران: **۱۲۹ مسیر واقعی** در `routes/admin.php` زیر `prefix('admin')->name('admin.')`.
- مسیرهای پنل بیمار: **۲۳ مسیر** در `routes/patient.php` زیر `prefix('panel')->name('patient.')`.
- شروع/ادامهٔ پرداخت فقط با **POST** و توکن CSRF:
  `POST /panel/payments/{payment}/pay` (نام `patient.payments.pay`).
- مسیرهای `admin/roles*` با میدل‌ور `EnsureSuperAdmin` محافظت می‌شوند.

---

## قوانین واقعی کلینیک (خلاصه)

این قوانین از برگهٔ پاسخ‌های مدیر کلینیک پیاده‌سازی شده و در `clinic_settings` / `/admin/settings` قابل مدیریت‌اند:

1. **فقط بیعانه:** به بیمار قیمت کامل خدمت و محاسبهٔ بیمه نمایش داده نمی‌شود (`payment_mode=deposit_only`, `show_service_prices_to_patients=0`) و مبلغ قابل پرداخت آنلاین برابر `services.deposit_amount` است.
2. **بدون لغو آنلاین توسط بیمار:** `allow_patient_cancellation=0`؛ لغو و استرداد فقط از سمت پذیرش/مدیریت انجام می‌شود.
3. **اتباع خارجی:** پذیرش با شمارهٔ پاسپورت (`patients.is_foreign`, `patients.passport_number`).
4. **نسخهٔ بیمه‌ای:** برای نوبت با بیمه، کد رهگیری نسخهٔ الکترونیک یا فایل نسخه اجباری است؛ نوبت آزاد نیازی به نسخه ندارد.
5. **جواب تصویربرداری:** گردش کار دو مرحله‌ای (تصاویر آماده → گزارش آماده) با مهلت ۷ روزهٔ دانلود (`record_download_expiry_days=7`).
6. **نوبت اورژانسی پذیرش:** `appointments.is_emergency_slot` و `emergency_slots_per_day=2`.

سند اتصال HIS/PACS/RIS مهر: `docs/MEHR-HIS-PACS-INTEGRATION-SPEC.md`

---

## امنیت و نکات production

- **هرگز** فایل `.env`، `database/database.sqlite`، `vendor/`، `node_modules/`، لاگ‌ها یا فایل‌های runtime `storage/` را کامیت نکنید؛ در `.gitignore` هستند.
- در production: `APP_ENV=production`، `APP_DEBUG=false`، `PAYMENT_SANDBOX=false` و `ZARINPAL_MERCHANT_ID` واقعی.
- پیامک: در production باید `SMS_DRIVER` واقعی (کاوه‌نگار/ملی‌پیامک/قاصدک) با کلید معتبر پیکربندی شود؛ درایور `log` در production خطا برمی‌گرداند.
- `DemoDataSeeder` و رمز `Taban@1405` فقط توسعه‌ای هستند؛ روی production اجرا نشوند.
- شروع پرداخت با `POST` + CSRF است؛ لینک `GET` قدیمی عمداً کار نمی‌کند.
- فایل‌های پزشکی فقط از دیسک `private` (`storage/app/private`) سرو می‌شوند؛ دانلود با URL امضاشدهٔ ۱۵ دقیقه‌ای و پنجرهٔ ۷ روزه انجام می‌شود و درخواست برای هر دیسک دیگری `404` است.
- ورود مدیر: حداقل ۵ تلاش ناموفق در ۶۰ ثانیه برای هر `identifier|ip` مسدود می‌شود و `throttle:10,1` روی مسیر `POST /admin/login` فعال است.
- نقش `admin` از ماتریس دسترسی حذف‌شدنی نیست و عملیات حساس روی حساب‌های مدیر کل فقط توسط مدیر کل انجام می‌شود.
- برای production حتماً cron زمان‌بند (`schedule:run`) و پشتیبان‌گیری دیتابیس و فایل‌های `storage/app/private` را فعال کنید.

---

## تست

```bash
php artisan test --filter=TabanSecurityAndRulesTest
```

- پوشش: ۱۵ تست Feature / ۱۷۴ assertion — کنترل دسترسی مدیر کل، محدودیت نرخ ورود، دیسک خصوصی فایل پزشکی، قوانین `deposit_only` و لغو غیرفعال، پاسپورت اتباع خارجی، نسخهٔ بیمه‌ای، نشست بیمار، و `SmsService`.
- بررسی سلامت قالب‌ها:

```bash
php artisan view:cache
php artisan view:clear
```

---

## مستندات

- `docs/TABAN-PROGRESS-REPORT-2027-01-01.md` — گزارش تغییرات نسبت به کامیت پایه `15ecd50` و کارهای باقی‌مانده
- `docs/db-upgrades.md` — راهنمای کامل مایگریشن‌ها (شامل `2026_01_03_000001_apply_real_clinic_rules.php`) و سیدر تنظیمات
- `docs/MEHR-HIS-PACS-INTEGRATION-SPEC.md` — سند پیشنهادی اتصال به مهر (HIS/PACS/RIS)
