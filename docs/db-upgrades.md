# راهنمای ارتقای دیتابیس TABAN

این سند همهٔ مایگریشن‌های پروژه، مایگریشن‌های افزایشی اضافه‌شده پس از `15ecd50`، سیدر تنظیمات کلینیک و نکات بازگردانی امن را توضیح می‌دهد.

> همهٔ مایگریشن‌های ستونی **افزایشی (additive)** هستند و به ۱۹ مایگریشن پایهٔ `2026_01_01_*` دست نمی‌زنند.

---

## ۱. وضعیت مایگریشن‌ها

### پایه — `database/migrations/2026_01_01_*` (۱۹ فایل، از قبل روی `15ecd50`)

جداول پایه: `staff_users`, `roles`/`permissions`/`role_staff_user`/`permission_role`, `patients`, `clinic_branches`, `service_categories`/`services`, `doctor_profiles`/`devices`, `working_hours`/`schedule_exceptions`, `cancellation_policies`, `appointments`, `appointment_status_histories`, `form_templates`/`form_questions`/`appointment_form_answers`, `payments`/`refunds`, `insurance_companies`/`patient_insurances`, `medical_records`/`medical_record_files`, `otp_codes`/`personal_access_tokens`, `notification_templates`/`notification_logs`, `device_maintenance_records`/`device_warranty`, `external_integrations`/`integration_logs`/`audit_logs`, `clinic_settings`.

### ارتقای `2026_01_02_*` (۴ فایل — از قبل روی `15ecd50`)

1. **`2026_01_02_000001_add_booking_discount_and_referral_fields.php`**
   - `patients`: `patient_code` (یکتا، nullable)، `created_by_staff_user_id` (FK)
   - `services`: `online_discount_percent`، `online_booking_enabled`، `prep_instructions`
   - `appointments`: `patient_insurance_id`، اسنپ‌شات قیمت/تخفیف (`discount_percent`, `discount_amount`, `discount_source`, `insurance_share_amount`, `final_price_snapshot`, `currency`)، فیلدهای نسخهٔ الکترونیک (`referral_tracking_code`, `referring_doctor_name`, `referral_file_path`) و `hold_expires_at` (ایندکس‌دار)
   - ایندکس‌های ترکیبی: `appointments_source_starts_idx`، `appointments_status_hold_idx`

2. **`2026_01_02_000002_enhance_payments_medical_records_and_audit_logs.php`**
   - `payments`: `payment_method` (`gateway`, `pos`, `cash`, `card_to_card`, `other`)، `ref_id`، `idempotency_key` (یکتا)، `recorded_by_staff_user_id`
   - `medical_records`: `published_at` (ایندکس‌دار)، `published_by_staff_user_id`
   - `audit_logs`: `patient_id` (FK) + ایندکس `audit_logs_patient_created_idx`
   - `form_templates`: `service_category_id` (FK)

3. **`2026_01_02_000003_create_discounts_and_coupons_tables.php`**
   - میزهای `discounts` (قوانین تخفیف/کد تخفیف با سقف و بازهٔ زمانی) و `discount_redemptions` (ثبت مصرف با `unique(discount_id, appointment_id)`).

4. **`2026_01_02_000004_create_blog_posts_and_contact_messages_tables.php`**
   - `blog_posts` و `contact_messages`.

### ارتقای جدید — `2026_01_03_000001_apply_real_clinic_rules.php` (فایل جدید این انتشار)

این مایگریشن برای ۶ قانون واقعی کلینیک سه جدول را افزایشی تغییر می‌دهد:

| جدول | ستون | نوع | توضیح |
|---|---|---|---|
| `patients` | `is_foreign` | `boolean` default `false` (بعد از `national_code`) | پرچم اتباع خارجی |
| `patients` | `passport_number` | `string(40)` nullable **unique** (بعد از `is_foreign`) | شمارهٔ پاسپورت به‌جای کد ملی |
| `medical_records` | `images_ready_at` | `timestamp` nullable (بعد از `published_by_staff_user_id`) | مرحلهٔ ۱: آماده‌بودن تصاویر |
| `medical_records` | `report_ready_at` | `timestamp` nullable | مرحلهٔ ۲: آماده‌بودن گزارش |
| `medical_records` | `download_expires_at` | `timestamp` nullable + index `medical_records_download_expires_idx` | پایان مهلت ۷ روزهٔ دانلود |
| `appointments` | `is_emergency_slot` | `boolean` default `false` (بعد از `referral_file_path`) + index `appointments_is_emergency_slot_idx` | نوبت اورژانسی پذیرش |

- **`up()`:** فقط افزودن ستون/ایندکس؛ هیچ داده‌ای حذف یا تغییر داده نمی‌شود.
- **`down()`:** حذف ایندکس‌ها، سپس ستون‌های بالا (با `dropUnique(['passport_number'])` برای پاسپورت).

---

## ۲. نحوهٔ اجرا

پس از اکسترکت بستهٔ انتشار روی کامپیت `15ecd50`:

```bash
php artisan migrate
```

در production (بدون تأیید تعاملی):

```bash
php artisan migrate --force
```

بررسی وضعیت:

```bash
php artisan migrate:status
```

- مایگریشن‌های `2026_01_02_*` و `2026_01_03_000001_apply_real_clinic_rules.php` به ترتیب زمان فایل اجرا می‌شوند.
- پیش‌نیاز: `APP_KEY` معتبر در `.env` و دسترسی درست به بانک اطلاعاتی.
- اگر قبلاً ستون‌ها را دستی ساخته‌اید و خطای «Duplicate column» می‌گیرید، ابتدا `php artisan migrate:status` را بررسی کنید و از اجرای دوبارهٔ همان مایگریشن صرف‌نظر کنید.

---

## ۳. سیدر تنظیمات کلینیک (`ClinicSettingSeeder`)

پس از مایگریشن، تنظیمات پیش‌فرض و قوانین واقعی کلینیک را اضافه کنید:

```bash
php artisan db:seed --class=ClinicSettingSeeder
# در production: php artisan db:seed --class=ClinicSettingSeeder --force
```

این سیدر کاملاً **idempotent** است (`firstOrCreate` روی ستون یکتای `key`) و مقادیر موجود کلینیک را بازنویسی نمی‌کند؛ فقط کلیدهای جدید را اضافه می‌کند. همین سیدر در `DatabaseSeeder` هم فراخوانی می‌شود، اما اجرای جداگانهٔ آن پس از ارتقا بی‌خطر است.

کلیدهای کلیدی که سیدر می‌سازد:

- `clinic_name` = «مرکز تصویربرداری پزشکی تابان»
- `online_booking_discount_percent` = `20`
- `booking_hold_minutes` = `15`
- `default_currency` = `IRR`
- `show_service_prices_to_patients` = `0`
- `payment_mode` = `deposit_only`
- `allow_patient_cancellation` = `0`
- `record_download_expiry_days` = `7`
- `his_vendor` = `Mehr (HIS / PACS / RIS)`
- `emergency_slots_per_day` = `2`
- `sms_scenarios` = JSON شامل ۴ سناریو (`appointment_confirmed`, `otp_login`, `appointment_reminder_24h`, `result_ready`)
- `free_support_months` = `3`
- `clinic_phone` = `01133032510`

سیدرهای پایهٔ دیگر (`RoleSeeder`, `PermissionSeeder`, `RolePermissionSeeder`, `ClinicBranchSeeder`, `ServiceCategorySeeder`, `DiscountSeeder`) از قبل در `DatabaseSeeder` هستند و با `php artisan db:seed` اجرا می‌شوند؛ همه idempotent هستند.

---

## ۴. بازگردانی امن (Rollback)

> ⚠️ **قبل از هر rollback در محیط واقعی از دیتابیس پشتیبان بگیرید:**
> ```bash
> mysqldump -u <user> -p <database> > taban-backup-$(date +%F).sql
> ```

- بازگردانی فقط آخرین مایگریشن (یعنی `2026_01_03_000001_apply_real_clinic_rules.php`) بدون دست‌زدن به چهار مایگریشن قبلی:

```bash
php artisan migrate:rollback --step=1
```

- این کار ایندکس‌ها و ستون‌های `is_foreign`, `passport_number`, `images_ready_at`, `report_ready_at`, `download_expires_at`, `is_emergency_slot` را حذف می‌کند؛ **داده‌های این ستون‌ها از بین می‌رود** (مثلاً شمارهٔ پاسپورت بیماران خارجی، تاریخ‌های آمادگی تصاویر/گزارش و مهلت دانلود). پیش از rollback مطمئن شوید کد قدیمی که این ستون‌ها را نمی‌شناسد روی برنامه مستقر می‌شود.
- بازگردانی کل بستهٔ `2026_01_02_*` به بعد (چهار مایگریشن + مایگریشن جدید) با `php artisan migrate:rollback --step=5` انجام می‌شود که جداول `discounts`, `discount_redemptions`, `blog_posts`, `contact_messages` و ستون‌های افزوده‌شده را حذف می‌کند؛ **این کار داده‌های واقعی این جداول را نابود می‌کند** و فقط روی دیتابیس تست/پشتیبان‌دار توصیه می‌شود.
- پس از rollback، کش‌ها را پاک کنید:

```bash
php artisan optimize:clear
```

---

## ۵. نکات MySQL

- مبالغ همه‌جا به **ریال (`IRR`)** و از نوع `decimal(14,2)` ذخیره می‌شوند؛ نمایش تومان فقط در لایهٔ نمایش (÷ ۱۰) انجام می‌شود.
- `payments.amount` در مدل `Payment` با cast `decimal:0` خوانده می‌شود (رشتهٔ عددی صحیح، بدون خطای شناور).
- مایگریشن‌ها برای MySQL 8 و SQLite سازگارند؛ در MySQL حالت strict و طول ایندکس‌ها در نام‌گذاری صریح ایندکس‌ها (`medical_records_download_expires_idx`, `appointments_is_emergency_slot_idx`) رعایت شده است.
- پس از اجرای مایگریشن‌ها، **دوباره مدل‌ها را با `reliese:model` تولید نکنید**؛ traitها و `$fillable`های سفارشی مدل‌ها بازنویسی می‌شوند.
