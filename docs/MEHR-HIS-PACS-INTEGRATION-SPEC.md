# مشخصات فنی اتصال TABAN به نرم‌افزار مهر (HIS / PACS / RIS) و قوانین واقعی کلینیک

این سند بر اساس برگهٔ دست‌نویس خواسته‌های کلینیک تصویربرداری تابان و پیاده‌سازی بستهٔ `taban-real-clinic-rules.zip` تهیه شده است. هدف این است که تیم کلینیک، پذیرش و توسعه‌دهندهٔ نرم‌افزار مهر (HIS/PACS/RIS) دید مشترکی از قوانین کاری و نقاط اتصال داشته باشند.

---

## ۱) خلاصهٔ ۶ قانون واقعی کلینیک (برگهٔ دست‌نویس)

| # | خواستهٔ کلینیک (برگه) | پیاده‌سازی در تابان | تنظیم مربوطه در `clinic_settings` |
|---|---|---|---|
| ۱ | «بیعانه بسته به نوع خدمت فرق می‌کند» / «اصلاً قیمت نداریم، قیمت در سایت نداریم» | حالت **فقط بیعانه**: بیمار در سایت/پنل فقط «بیعانهٔ رزرو نوبت» (`services.deposit_amount`) را می‌بیند و پرداخت می‌کند؛ قیمت کامل خدمت، تخفیف ۲۰٪ آنلاین و ریز محاسبهٔ بیمه در صفحات بیمار نمایش داده نمی‌شود. متن راهنما: «هزینهٔ نهایی بسته به بیمه و نوع خدمت در پذیرش کلینیک محاسبه می‌شود.» | `payment_mode = deposit_only`، `show_service_prices_to_patients = 0` |
| ۲ | «امکان کنسلی نداریم» / «نمی‌شود» | لغو نوبت و استرداد وجه آنلاین برای بیمار غیرفعال است؛ دکمهٔ لغو در پنل بیمار پنهان و مسیر `DELETE /panel/appointments/{appointment}` با پیام فارسی مسدود می‌شود. لغو و استرداد فقط توسط پذیرش (مجوز `appointments.cancel` / `refunds.manage`) انجام می‌شود. | `allow_patient_cancellation = 0` |
| ۳ | «پذیرش اتباع خارجی: بله» | فیلدهای `patients.is_foreign` و `patients.passport_number` (یکتا) اضافه شد. برای اتباع خارجی، شمارهٔ پاسپورت (۶ تا ۲۰ کاراکتر `A-Z0-9-`، خودکار با حروف بزرگ) الزامی و کد ملی اختیاری است؛ برای ایرانی‌ها همان قاعدهٔ سخت‌گیرانهٔ `ir_national_id` باقی می‌ماند. | — |
| ۴ | «برای بیمه نسخه اجباری» (آزاد بدون نسخه) | در رزرو آنلاین، اگر بیمار بیمه انتخاب کند باید **کد رهگیری نسخهٔ الکترونیک** یا **تصویر/PDF نسخه** را ارائه دهد؛ رزرو آزاد (بدون بیمه) نسخه نمی‌خواهد. در پنل پذیرش، برای نوبت بیمه‌ای کد رهگیری یا ثبت توضیح در «یادداشت داخلی پرسنل» (ثبت استثنا) الزامی است. | — |
| ۵ | «مدت یک هفته‌ای مثلاً» + «مرحلهٔ اول همهٔ تصاویر، مرحلهٔ دوم تصاویر و گزارش» + «احراز هویت دریافت جواب: پیامک OTP» | جواب‌های تصویربرداری دو مرحله‌ای شدند: `images_ready_at` (مرحله ۱: آمادگی تصاویر) و `report_ready_at` (مرحله ۲: آمادگی گزارش). با انتشار یا ثبت هر مرحله، `download_expires_at = now() + record_download_expiry_days` تنظیم می‌شود. بیمار فقط با ورود OTP (`auth:patient`) جواب را می‌بیند و دانلود پس از پایان مهلت با پیام فارسی مسدود می‌شود. پذیرش می‌تواند مهلت را تمدید کند. | `record_download_expiry_days = 7` |
| ۶ | «ظرفیت اورژانسی روزانه: بله» + «نرم‌افزار داخلی مهر (HIS/PACS/RIS) باید سینک شود» + ۴ پیامک | چک‌باکس «نوبت اورژانسی (پذیرش)» در فرم ثبت نوبت پذیرش اضافه شد: `appointments.is_emergency_slot = 1` و `priority = urgent`؛ نشان «🚨 اورژانسی» در فهرست، تقویم و صفحهٔ جزئیات نوبت نمایش داده می‌شود. تنظیمات `his_vendor`، `emergency_slots_per_day`، `sms_scenarios` و `free_support_months` اضافه شدند. | `emergency_slots_per_day = 2`، `his_vendor = Mehr (HIS / PACS / RIS)`، `free_support_months = 3` |

> همهٔ تنظیمات بالا در صفحهٔ «تنظیمات کلینیک» (`/admin/settings`) قابل تغییرند (به‌جز `his_vendor`، `sms_scenarios` و `free_support_months` که فعلاً فقط خواندنی‌اند). مقادیر پیش‌فرض در کد نیز به‌صورت fallback وجود دارد تا حتی قبل از اجرای سیدر، رفتار سایت مطابق قانون واقعی کلینیک باشد.

---

## ۲) اتصال به نرم‌افزار داخلی مهر (HIS / PACS / RIS)

### ۲-۱) وضعیت فعلی در تابان
- جدول‌های `external_integrations` و `integration_logs` از قبل در دیتابیس وجود دارند (`system_name`، `integration_type`، `base_url`، `is_enabled`، `settings`، `secret_encrypted`، `last_success_at`).
- صفحهٔ «یکپارچه‌سازی‌ها» در پنل ادمین (`/admin/integrations`) این رکوردها را نمایش می‌دهد.
- در `clinic_settings` کلید `his_vendor` با مقدار پیش‌فرض `Mehr (HIS / PACS / RIS)` ثبت شده است.

### ۲-۲) رکورد پیشنهادی `external_integrations`

| فیلد | مقدار پیشنهادی |
|---|---|
| `system_name` | `Mehr HIS/PACS/RIS` |
| `integration_type` | `his_pacs` |
| `base_url` | آدرس سرویس مهر که کلینیک اعلام می‌کند (مثلاً `https://mehr.clinic.local/api`) |
| `is_enabled` | `0` تا زمان تست موفق |
| `settings` (JSON) | `{ "branch_code": "...", "modality_map": { "MRI": "MR", "CT": "CT" }, "timeout_seconds": 20, "retry": { "times": 3, "backoff_seconds": 60 } }` |
| `secret_encrypted` | توکن/کلید API که از طرف مهر داده می‌شود (فقط رمزنگاری‌شده ذخیره شود) |

### ۲-۳) قرارداد پیشنهادی رویدادها و Endpointها (Placeholder — نیازمند تأیید نرم‌افزار مهر)

> این بخش «قرارداد پیشنهادی» است و تا زمانی که مستندات رسمی مهر ارائه نشود، هیچ درخواست واقعی به سمت مهر ارسال نمی‌شود. هر درخواست/پاسخ باید در `integration_logs` ثبت شود.

#### الف) رویدادهای خروجی از تابان → مهر (Outbound)

۱. **ثبت نوبت جدید**
- رویداد: `appointment.created`
- Endpoint پیشنهادی: `POST {base_url}/appointments`
- Payload نمونه:
```json
{
  "event": "appointment.created",
  "taban_booking_code": "TB-1405-084",
  "patient": {
    "taban_patient_id": 123,
    "patient_code": "TB-10427",
    "first_name": "علی",
    "last_name": "رضایی",
    "phone": "09121234567",
    "national_code": "0013542419",
    "is_foreign": false,
    "passport_number": null
  },
  "service": { "code": "MRI-KNEE", "name": "ام‌آر‌آی زانو", "modality": "MR" },
  "clinic_branch_code": "SARI-CENTRAL",
  "starts_at": "2027-01-05T14:30:00+03:30",
  "ends_at": "2027-01-05T15:00:00+03:30",
  "priority": "normal",
  "is_emergency_slot": false,
  "insurance": { "patient_insurance_id": 11, "tracking_code": "RX-774291" },
  "payment_mode": "deposit_only",
  "deposit_amount_rial": 5000000
}
```

۲. **تغییر وضعیت نوبت / پذیرش / لغو توسط پذیرش**
- رویدادهای: `appointment.confirmed`، `appointment.checked_in`، `appointment.completed`، `appointment.cancelled`
- Endpoint پیشنهادی: `PATCH {base_url}/appointments/{taban_booking_code}`
- Payload: `{ "event": "...", "status": "...", "occurred_at": "...", "changed_by": "staff" | "customer" }`

۳. **آمادگی تصاویر (مرحله ۱)**
- رویداد: `medical_record.images_ready`
- Endpoint پیشنهادی: `POST {base_url}/studies/ready`
- Payload: `{ "event": "medical_record.images_ready", "medical_record_id": 501, "taban_booking_code": "TB-1405-071", "dicom_study_uid": "...", "images_ready_at": "..." }`

۴. **آمادگی گزارش (مرحله ۲)**
- رویداد: `medical_record.report_ready`
- Endpoint پیشنهادی: `POST {base_url}/reports/ready`
- Payload: `{ "event": "medical_record.report_ready", "medical_record_id": 501, "report_ready_at": "...", "report_file_url": "..." }`

#### ب) رویدادهای ورودی از مهر → تابان (Inbound / Webhook)

- Endpoint پیشنهادی: `POST /api/integrations/mehr/webhook` (در `routes/api.php` در فاز اتصال اضافه می‌شود)
- احراز هویت: هدر `X-MEHR-SIGNATURE` (HMAC-SHA256 روی بدنه با `secret_encrypted`) + محدودیت IP
- رویدادهای پیشنهادی:
  - `study.images_uploaded` → به‌روزرسانی `dicom_study_uid` / `images_ready_at`
  - `report.finalized` → ثبت `report_ready_at` و فایل گزارش روی دیسک `private`
  - `patient.synced` → به‌روزرسانی اطلاعات بیمار (با حفظ `patient_code`)
- هر رویداد باید در `integration_logs` با `direction=inbound` و وضعیت `pending/success/failed` ثبت شود.
- **نکته امنیتی:** فایل‌های تصویربرداری همچنان فقط روی دیسک `private` ذخیره می‌شوند و از طریق لینک امضاشدهٔ موقت (Signed URL) در پنل بیمار قابل دانلودند؛ هیچ URL عمومی ساخته نمی‌شود.

### ۲-۴) گام‌های فعال‌سازی اتصال مهر (Checklist)
1. دریافت مستندات API و اطلاعات احراز هویت از پشتیبانی مهر.
2. ثبت رکورد `external_integrations` با `is_enabled = 0`.
3. پیاده‌سازی Jobهای Outbound (صف `queue`) + Retry و ثبت در `integration_logs`.
4. پیاده‌سازی Webhook ورودی + اعتبارسنجی امضا.
5. تست روی محیط آزمایشی مهر (Staging) و سپس `is_enabled = 1`.

---

## ۳) چهار سناریوی پیامکی کلینیک

تنظیم `sms_scenarios` در `clinic_settings` (JSON) این چهار سناریو را نگه می‌دارد:

```json
[
  { "key": "appointment_confirmed", "title": "تأیید نوبت", "trigger": "appointment.confirmed", "enabled": true },
  { "key": "otp_login", "title": "رمز یک‌بارمصرف ورود (OTP)", "trigger": "patient.auth.otp", "enabled": true },
  { "key": "appointment_reminder_24h", "title": "یادآوری ۲۴ ساعت قبل از نوبت", "trigger": "appointment.reminder_24h", "enabled": true },
  { "key": "result_ready", "title": "آماده شدن جواب (مرحله ۱ تصاویر / مرحله ۲ گزارش)", "trigger": "medical_record.images_ready + medical_record.report_ready", "enabled": true }
]
```

| # | سناریو | زمان ارسال | نقطهٔ اتصال در کد |
|---|---|---|---|
| ۱ | **تأیید نوبت** | پس از تأیید نوبت (آنلاین یا پذیرش) | وضعیت نوبت `confirmed` / `confirmed_at` — در فاز اتصال SMS، Listener روی رویداد `appointment.confirmed` |
| ۲ | **رمز یک‌بارمصرف ورود (OTP)** | هنگام ورود بیمار به پنل | `App\Http\Controllers\Patient\Auth\OtpLoginController` (از قبل موجود) |
| ۳ | **یادآوری ۲۴ ساعت قبل** | ۲۴ ساعت پیش از `appointments.starts_at` | Command زمان‌بند `ReleaseExpiredHolds` مشابه؛ در فاز بعد Command `SendAppointmentReminders` |
| ۴ | **آماده شدن جواب** | مرحله ۱: ثبت `images_ready_at` / مرحله ۲: ثبت `report_ready_at` | `Admin\MedicalRecordController::markImagesReady()` و `markReportReady()` — در `audit_logs.new_values` مقدار `sms_scenario = result_ready_images | result_ready_report` ثبت می‌شود |

> **وضعیت پیاده‌سازی SMS:** سرویس ارسال پیامک در این بسته وصل نشده است (نیاز به پنل پیامکی کلینیک و کلید آن دارد). فعلاً رویدادها در `audit_logs` و `notification_logs` (در فاز اتصال) قابل ردیابی هستند و متن‌های پیامکی باید در جدول `notification_templates` ثبت شوند.

---

## ۴) پشتیبانی رایگان ۳ ماهه و تحویل آموزش

- تنظیم `free_support_months = 3` در `clinic_settings` ثبت شد.
- چک‌لیست تحویل به کلینیک:
  - [ ] ویدئوی آموزشی پذیرش: ثبت نوبت، نوبت اورژانسی، تأیید تماس، پذیرش و لغو
  - [ ] ویدئوی آموزشی ثبت جواب: آپلود فایل، انتشار، مرحله ۱ (تصاویر)، مرحله ۲ (گزارش)، تمدید مهلت دانلود
  - [ ] راهنمای PDF صفحهٔ تنظیمات کلینیک (`/admin/settings`) و نحوهٔ تغییر `payment_mode` / `record_download_expiry_days` / `allow_patient_cancellation`
  - [ ] راهنمای بیمار: ورود با OTP، مشاهدهٔ نوبت‌ها، دانلود جواب و مهلت ۷ روزه، تماس با پذیرش برای لغو
  - [ ] تحویل دسترسی‌ها و آموزش پشتیبان فنی کلینیک برای اتصال مهر (HIS/PACS/RIS)
  - [ ] تعیین شمارهٔ پذیرش و ثبت آن در `clinic_phone` (پیش‌فرض: `01133032510`)

---

## ۵) نکات نصب (WAMP / ویندوز)

```powershell
# پس از اعمال taban-complete-upgrade-pack.zip روی origin/main (15ecd50)
php artisan migrate
php artisan db:seed --class=ClinicSettingSeeder
php artisan optimize:clear
```

- اگر سیدر را دوباره اجرا کنید، مقادیر موجود بازنویسی نمی‌شوند (`firstOrCreate`) و اضافه‌شدن کلیدهای جدید بی‌خطر است.
- اگر مایگریشن `2026_01_03_000001_apply_real_clinic_rules` روی دیتابیس قدیمی خطای ستون تکراری داد، یعنی ستون‌ها از قبل ساخته شده‌اند؛ در غیر این صورت با `php artisan migrate:fresh` روی دیتابیس تست بررسی کنید.
- در صورت استفاده از کش تنظیمات یا Opcache، بعد از تغییر `clinic_settings` از پنل نیازی به پاک‌کردن دستی کش نیست (تنظیمات در هر درخواست از دیتابیس خوانده می‌شوند).
