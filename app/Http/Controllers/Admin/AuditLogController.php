<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicBranch;
use App\Models\StaffUser;
use App\Support\JalaliDate;
use App\Support\Money;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Persian audit log (audit_logs) — upgraded to match the TABAN audit-report design.
 *
 * Features:
 *   - filters: action (Persian-labelled select), staff actor, branch (شعبه / رویدادهای عمومی
 *     یا بدون شعبه), and Jalali date range (date_from_jalali/date_to_jalali + hidden
 *     Gregorian date_from/date_to; both formats are also accepted directly).
 *   - each log row is presented with a Persian action label, actor, entity, branch label
 *     and Jalali timestamp.
 *   - old_values / new_values become a readable «فیلد | قبل از عملیات | بعد از عملیات» diff
 *     table (field names and common values translated to Persian; sensitive keys such as
 *     password / remember_token / otp_code are masked; unknown keys fall back gracefully
 *     to the raw key + raw value, complex arrays fall back to compact JSON).
 *   - raw ip_address is never rendered in the panel view (kept in the database only).
 *   - «خروجی اکسل (CSV)» links to admin.exports.audit-logs with the same filters when that
 *     route is installed (exports package).
 *
 * audit_logs has created_at only (no updated_at) and AuditLog::$timestamps = false.
 */
class AuditLogController extends Controller
{
    use InteractsWithAdminPanel;

    /** Persian labels for every audit action written by the panel (+ legacy aliases). */
    private const ACTION_LABELS = [
        'staff.login' => 'ورود پرسنل',
        'staff.logout' => 'خروج پرسنل',
        'staff.login_failed' => 'تلاش ناموفق برای ورود پرسنل',
        'staff.login_blocked_inactive' => 'مسدودشدن ورود پرسنل غیرفعال',
        'auth.admin_login_throttled' => 'محدودیت موقت ورود مدیر (تلاش مکرر)',
        'roles.admin_created' => 'ایجاد مدیر کل جدید',
        'roles.admin_promoted' => 'ارتقای پرسنل به مدیر کل',
        'roles.admin_demoted' => 'حذف نقش مدیر کل',
        'roles.permissions_updated' => 'ویرایش ماتریس سطح دسترسی نقش',
        'staff.active_toggled' => 'تغییر وضعیت فعال‌بودن پرسنل',
        'staff.roles_updated' => 'تغییر نقش‌ها و مجوزهای پرسنل',
        'appointment.created' => 'ثبت نوبت جدید',
        'appointment.booked_online' => 'رزرو آنلاین نوبت',
        'appointment.status_changed' => 'تغییر وضعیت نوبت',
        'appointment.phone_call_confirmed' => 'تأیید تماس پذیرش',
        'appointment.cancelled' => 'لغو نوبت',
        'appointment.rescheduled' => 'جابه‌جایی زمان نوبت',
        'patient.created' => 'ثبت بیمار جدید',
        'patient.updated' => 'ویرایش اطلاعات بیمار',
        'patient.appointment_cancelled' => 'لغو نوبت توسط بیمار',
        'patient.insurance_added' => 'افزودن بیمهٔ بیمار',
        'patient.insurance_removed' => 'حذف بیمهٔ بیمار',
        'patient.profile_updated' => 'ویرایش پروفایل بیمار',
        'patient.sessions_revoked' => 'خروج از همهٔ نشست‌های بیمار',
        'patient.notification_preferences_updated' => 'تغییر تنظیمات اطلاع‌رسانی بیمار',
        'patient.otp_login' => 'ورود بیمار با کد یک‌بارمصرف',
        'payment.recorded' => 'ثبت پرداخت حضوری',
        'payment.paid' => 'پرداخت موفق',
        'payment.failed' => 'پرداخت ناموفق',
        'payment.late_after_cancel' => 'پرداخت موفق پس از لغو/انقضای نوبت',
        'payment.verify_unknown' => 'وضعیت نامشخص در استعلام درگاه پرداخت',
        'refund.created' => 'ثبت درخواست استرداد',
        'refund.processed' => 'پردازش استرداد',
        'refund.failed' => 'ناموفق‌شدن استرداد',
        'medical_record.created' => 'ثبت جواب تصویربرداری',
        'medical_record.file_uploaded' => 'آپلود فایل جواب',
        'medical_record.file_downloaded' => 'دانلود فایل جواب توسط پرسنل',
        'medical_record.downloaded' => 'دانلود فایل جواب توسط بیمار',
        'medical_record.published' => 'انتشار جواب برای بیمار',
        'medical_record.unpublished' => 'لغو انتشار جواب',
        'working_hour.created' => 'افزودن ساعت کاری',
        'working_hour.toggled' => 'تغییر وضعیت ساعت کاری',
        'working_hour.deleted' => 'حذف ساعت کاری',
        'schedule_exception.created' => 'افزودن استثنای برنامه',
        'schedule_exception.deleted' => 'حذف استثنای برنامه',
        'branch.toggled' => 'تغییر وضعیت شعبه',
        'doctor.bookable_toggled' => 'تغییر وضعیت نوبت‌پذیری پزشک',
        'device.toggled' => 'تغییر وضعیت دستگاه',
        'insurance.toggled' => 'تغییر وضعیت شرکت بیمه',
        'cancellation_policy.toggled' => 'تغییر وضعیت قانون لغو نوبت',
        'service.updated' => 'ویرایش خدمت',
        'service.toggled' => 'تغییر وضعیت خدمت',
        'blog_post.created' => 'ثبت مقالهٔ وبلاگ',
        'blog_post.updated' => 'ویرایش مقالهٔ وبلاگ',
        'blog_post.published' => 'انتشار مقالهٔ وبلاگ',
        'blog_post.archived' => 'بایگانی مقالهٔ وبلاگ',
        'contact_message.status_updated' => 'تغییر وضعیت پیام تماس',
        'settings.updated' => 'به‌روزرسانی تنظیمات کلینیک',
        'discount.created' => 'ثبت کد تخفیف',
        'discount.updated' => 'ویرایش کد تخفیف',
        'discount.toggled' => 'تغییر وضعیت کد تخفیف',
        'discount.deleted' => 'حذف کد تخفیف',
        'export.created' => 'تهیهٔ خروجی اکسل (CSV)',
        'export.downloaded' => 'دریافت خروجی اکسل (CSV)',
        // ---- v2 Hardening (Tracks 1–3) ----
        'export.initiated' => 'شروع تهیهٔ خروجی اکسل (CSV)',
        'export.appointments' => 'خروجی اکسل نوبت‌ها (نسخهٔ قبلی)',
        'export.payments' => 'خروجی اکسل پرداخت‌ها (نسخهٔ قبلی)',
        'export.insurances' => 'خروجی اکسل بیمه‌ها (نسخهٔ قبلی)',
        'export.audit_logs' => 'خروجی اکسل حسابرسی (نسخهٔ قبلی)',
        'payment.reconciled_paid' => 'واسازی پرداخت: تأیید پرداخت موفق',
        'payment.reconciled_failed' => 'واسازی پرداخت: ناموفق',
        'payment.reconciled_unknown' => 'واسازی پرداخت: همچنان نامشخص',
        'refund.status_updated' => 'تغییر وضعیت درخواست استرداد',
        'medical_record.images_ready' => 'ثبت آماده‌شدن تصاویر جواب',
        'medical_record.report_ready' => 'ثبت آماده‌شدن گزارش جواب',
        'staff.toggled_active' => 'تغییر وضعیت فعال‌بودن پرسنل',
        'staff.session_terminated_inactive' => 'خروج خودکار پرسنل غیرفعال',
    ];

    /** Persian labels for audit payload / field names. */
    private const FIELD_LABELS = [
        'action' => 'عملیات',
        'name' => 'نام',
        'title' => 'عنوان',
        'code' => 'کد',
        'slug' => 'نامک (Slug)',
        'description' => 'توضیحات',
        'body' => 'متن',
        'excerpt' => 'خلاصه',
        'meta_title' => 'عنوان متا',
        'meta_description' => 'توضیح متا',
        'cover_image_path' => 'مسیر تصویر کاور',
        'email' => 'ایمیل',
        'phone' => 'شماره موبایل',
        'phone_masked' => 'شماره موبایل (پوشیده)',
        'landline' => 'تلفن ثابت',
        'first_name' => 'نام',
        'last_name' => 'نام خانوادگی',
        'national_code' => 'کد ملی',
        'gender' => 'جنسیت',
        'birth_date' => 'تاریخ تولد',
        'province' => 'استان',
        'city' => 'شهر',
        'address' => 'نشانی',
        'patient_code' => 'کد پرونده بیمار',
        'patient_id' => 'شناسه بیمار',
        'appointment_id' => 'شناسه نوبت',
        'booking_code' => 'کد نوبت',
        'booking_source' => 'منبع رزرو',
        'booking_date' => 'تاریخ نوبت',
        'starts_at' => 'زمان شروع',
        'ends_at' => 'زمان پایان',
        'cancellation_reason' => 'دلیل لغو',
        'cancelled_at' => 'زمان لغو',
        'confirmed_at' => 'زمان تأیید',
        'checked_in_at' => 'زمان پذیرش',
        'completed_at' => 'زمان تکمیل',
        'status' => 'وضعیت',
        'appointment_status' => 'وضعیت نوبت',
        'payment_status' => 'وضعیت پرداخت',
        'refund_status' => 'وضعیت استرداد',
        'priority' => 'اولویت',
        'patient_note' => 'یادداشت بیمار',
        'staff_note' => 'یادداشت پرسنل',
        'referral_tracking_code' => 'کد رهگیری نسخه/ارجاع',
        'referring_doctor_name' => 'نام پزشک ارجاع‌دهنده',
        'phone_call_completed' => 'تماس پذیرش انجام شده',
        'phone_call_completed_at' => 'زمان تماس پذیرش',
        'hold_expires_at' => 'انقضای قفل نوبت',
        'service_id' => 'خدمت',
        'service_category_id' => 'دستهٔ خدمت',
        'doctor_profile_id' => 'پزشک',
        'device_id' => 'دستگاه',
        'clinic_branch_id' => 'شعبه',
        'branch_id' => 'شعبه',
        'cancellation_policy_id' => 'قانون لغو نوبت',
        'service_price_snapshot' => 'قیمت خدمت',
        'final_price_snapshot' => 'مبلغ نهایی',
        'discount_percent' => 'درصد تخفیف',
        'discount_amount' => 'مبلغ تخفیف',
        'discount_source' => 'منبع تخفیف',
        'insurance_share_amount' => 'سهم بیمه',
        'patient_insurance_id' => 'بیمهٔ بیمار',
        'deposit_snapshot' => 'بیعانه',
        'deposit_amount' => 'بیعانه',
        'currency' => 'واحد پول',
        'amount' => 'مبلغ',
        'amount_rial' => 'مبلغ (ریال)',
        'amount_toman' => 'مبلغ (تومان)',
        'price' => 'قیمت',
        'duration_minutes' => 'مدت (دقیقه)',
        'is_active' => 'وضعیت فعال بودن',
        'is_bookable' => 'نوبت‌پذیر بودن',
        'is_primary' => 'بیمهٔ اصلی',
        'is_visible_to_patient' => 'نمایش به بیمار',
        'online_booking_enabled' => 'رزرو آنلاین فعال',
        'online_discount_percent' => 'درصد تخفیف رزرو آنلاین',
        'gateway' => 'درگاه پرداخت',
        'gateway_transaction_id' => 'شناسه تراکنش درگاه',
        'gateway_refund_id' => 'کد مرجع استرداد',
        'ref_id' => 'شماره پیگیری / مرجع',
        'payment_method' => 'روش پرداخت',
        'type' => 'نوع',
        'paid_at' => 'زمان پرداخت',
        'payment_id' => 'شناسه پرداخت',
        'refund_id' => 'شناسه استرداد',
        'medical_record_id' => 'شناسه جواب',
        'medical_record_file_id' => 'شناسه فایل جواب',
        'file_count' => 'تعداد فایل',
        'files' => 'فایل‌ها',
        'original_name' => 'نام اصلی فایل',
        'disk' => 'فضای ذخیره‌سازی',
        'record_type' => 'نوع جواب',
        'published_at' => 'زمان انتشار',
        'published_by_staff_user_id' => 'کاربر منتشرکننده',
        'handled_by_staff_user_id' => 'کاربر رسیدگی‌کننده',
        'contact_message_id' => 'شناسه پیام تماس',
        'replied_at' => 'زمان پاسخ',
        'staff_user_id' => 'کاربر پرسنل',
        'roles' => 'نقش‌ها',
        'last_login_at' => 'زمان آخرین ورود',
        'last_login_ip' => 'IP آخرین ورود',
        'remember_token' => 'مرا به خاطر بسپار (توکن نشست)',
        'remember' => 'مرا به خاطر بسپار',
        'password' => 'گذرواژه',
        'otp_code' => 'کد یک‌بارمصرف',
        'ip_address' => 'نشانی IP',
        'user_agent' => 'مرورگر / دستگاه کاربر',
        'auditable_type' => 'نوع موجودیت',
        'auditable_id' => 'شناسه موجودیت',
        'discount_id' => 'شناسه تخفیف',
        'blog_post_id' => 'شناسه مقاله',
        'schedule_exception_id' => 'شناسه استثنا',
        'working_hour_id' => 'شناسه ساعت کاری',
        'weekday' => 'روز هفته',
        'scope' => 'محدوده (شعبه/خدمت)',
        'is_holiday' => 'تعطیل',
        'exception_date' => 'تاریخ استثنا',
        'policy_number' => 'شماره بیمه‌نامه',
        'insured_person_name' => 'نام بیمه‌شده',
        'valid_from' => 'اعتبار از',
        'valid_until' => 'اعتبار تا',
        'clinic_name' => 'نام کلینیک',
        'booking_hold_minutes' => 'مدت نگهداری نوبت (دقیقه)',
        'default_currency' => 'واحد پول پیش‌فرض',
        'note' => 'یادداشت',
        'reason' => 'دلیل',
        'error' => 'خطا',
        'document_uploaded' => 'مدرک بارگذاری شد',
        'referral_uploaded' => 'نسخه/ارجاع بارگذاری شد',
        'pending_payments_cancelled' => 'پرداخت‌های معلق لغو شد',
        'refund_pending_rial' => 'استرداد در انتظار (ریال)',
        'value' => 'مقدار',
        'applies_to' => 'محدودهٔ کاربرد',
        'discount_type' => 'نوع تخفیف',
        'max_discount_amount' => 'سقف مبلغ تخفیف',
        'min_order_amount' => 'حداقل مبلغ سفارش',
        'usage_limit' => 'سقف تعداد استفاده',
        'per_patient_limit' => 'سقف استفادهٔ هر بیمار',
        'created_at' => 'زمان ثبت',
        'updated_at' => 'زمان آخرین ویرایش',
        // ---- v2 Hardening (Tracks 1–3) ----
        'resource' => 'منبع خروجی',
        'format' => 'قالب فایل',
        'rows' => 'تعداد ردیف‌ها',
        'rows_expected' => 'تعداد ردیف‌های مورد انتظار',
        'completed' => 'تکمیل‌شده',
        'role' => 'نقش',
        'role_label' => 'عنوان نقش',
        'permissions' => 'مجوزها',
        'permissions_count' => 'تعداد مجوزها',
        'added' => 'افزوده‌شده',
        'removed' => 'حذف‌شده',
        'images_ready_at' => 'زمان آماده‌شدن تصاویر',
        'report_ready_at' => 'زمان آماده‌شدن گزارش',
        'download_expires_at' => 'مهلت دانلود جواب',
        'file_category' => 'دستهٔ فایل',
        'publication_status' => 'وضعیت انتشار فایل',
        'notification_status' => 'وضعیت اطلاع‌رسانی',
        'is_emergency_slot' => 'نوبت اورژانسی',
        'authority' => 'شناسهٔ ارجاع درگاه (Authority)',
        'request_token' => 'کد یکتایی درخواست',
        'payment_attempt_id' => 'تلاش پرداخت',
        'gateway_status' => 'وضعیت پاسخ درگاه',
        'gateway_code' => 'کد پاسخ درگاه',
        'idempotency_key' => 'کلید یکتایی درخواست',
    ];

    /** Keys whose values are always masked in the diff table. */
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'remember_token', 'otp_code', 'otp', 'token',
        'api_token', 'api_key', 'secret', 'authorization', 'pin', 'cvv',
    ];

    /** Keys treated as booleans (accepts true/false, 1/0, '1'/'0', 'true'/'false'). */
    private const BOOLEAN_KEYS = [
        'is_active', 'is_bookable', 'is_visible_to_patient', 'is_primary', 'phone_call_completed',
        'online_booking_enabled', 'remember', 'is_holiday', 'is_public', 'document_uploaded',
        'referral_uploaded', 'pending_payments_cancelled', 'completed', 'is_emergency_slot',
    ];

    /** Date / datetime keys mapped to their Jalali display format. */
    private const DATE_KEYS = [
        'birth_date' => 'Y/m/d',
        'exception_date' => 'Y/m/d',
        'valid_from' => 'Y/m/d',
        'valid_until' => 'Y/m/d',
        'starts_at' => 'Y/m/d H:i:s',
        'ends_at' => 'Y/m/d H:i:s',
        'paid_at' => 'Y/m/d H:i:s',
        'processed_at' => 'Y/m/d H:i:s',
        'published_at' => 'Y/m/d H:i:s',
        'last_login_at' => 'Y/m/d H:i:s',
        'cancelled_at' => 'Y/m/d H:i:s',
        'confirmed_at' => 'Y/m/d H:i:s',
        'checked_in_at' => 'Y/m/d H:i:s',
        'completed_at' => 'Y/m/d H:i:s',
        'hold_expires_at' => 'Y/m/d H:i:s',
        'phone_call_completed_at' => 'Y/m/d H:i:s',
        'replied_at' => 'Y/m/d H:i:s',
        'created_at' => 'Y/m/d H:i:s',
        'updated_at' => 'Y/m/d H:i:s',
        'redeemed_at' => 'Y/m/d H:i:s',
        'images_ready_at' => 'Y/m/d H:i:s',
        'report_ready_at' => 'Y/m/d H:i:s',
        'download_expires_at' => 'Y/m/d H:i:s',
    ];

    /** Enum-like value translations per field key. */
    private const VALUE_LABELS = [
        'status' => [
            'pending' => 'در انتظار ثبت',
            'awaiting_call' => 'در انتظار تماس پذیرش',
            'confirmed' => 'تأیید شده',
            'checked_in' => 'پذیرش شده',
            'in_progress' => 'در حال تصویربرداری',
            'completed' => 'تکمیل شده',
            'cancelled' => 'لغو شده',
            'no_show' => 'عدم مراجعه',
            'paid' => 'پرداخت شده',
            'failed' => 'ناموفق',
            'refunded' => 'مسترد شده',
            'partially_refunded' => 'استرداد جزئی',
            'processed' => 'انجام شده',
            'planned' => 'برنامه‌ریزی شده',
            'queued' => 'در صف ارسال',
            'sent' => 'ارسال شده',
            'delivered' => 'تحویل شده',
            'success' => 'موفق',
            'draft' => 'پیش‌نویس',
            'published' => 'منتشر شده',
            'archived' => 'بایگانی شده',
            'new' => 'جدید',
            'read' => 'خوانده‌شده',
            'replied' => 'پاسخ داده‌شده',
            'approved' => 'تأیید شده',
            'rejected' => 'رد شده',
            'unknown' => 'نامشخص',
            'expired' => 'منقضی شده',
            'initiating' => 'در حال ایجاد',
        ],
        'appointment_status' => [
            'pending' => 'در انتظار ثبت',
            'awaiting_call' => 'در انتظار تماس پذیرش',
            'confirmed' => 'تأیید شده',
            'checked_in' => 'پذیرش شده',
            'in_progress' => 'در حال تصویربرداری',
            'completed' => 'تکمیل شده',
            'cancelled' => 'لغو شده',
            'no_show' => 'عدم مراجعه',
        ],
        'payment_status' => [
            'pending' => 'در انتظار پرداخت',
            'paid' => 'پرداخت شده',
            'failed' => 'ناموفق',
            'cancelled' => 'لغو شده',
            'refunded' => 'مسترد شده',
            'partially_refunded' => 'استرداد جزئی',
        ],
        'refund_status' => [
            'pending' => 'در انتظار استرداد',
            'approved' => 'تأیید شده',
            'rejected' => 'رد شده',
            'processed' => 'انجام شده',
            'failed' => 'ناموفق',
        ],
        'payment_method' => [
            'gateway' => 'درگاه آنلاین',
            'pos' => 'کارت‌خوان POS',
            'cash' => 'نقدی',
            'card_to_card' => 'کارت‌به‌کارت',
            'other' => 'سایر',
        ],
        'booking_source' => [
            'website' => 'وب‌سایت (رزرو آنلاین)',
            'staff' => 'پذیرش (ثبت دستی)',
            'phone' => 'تماس تلفنی',
            'api' => 'سرویس بیرونی (API)',
        ],
        'type' => [
            'deposit' => 'بیعانه',
            'settlement' => 'تسویه',
            'full' => 'پرداخت کامل',
            'other' => 'سایر',
            'closed' => 'تعطیل — کل روز',
            'blocked' => 'مسدود — حذف یک بازه',
            'extra_hours' => 'ساعات اضافه',
        ],
        'gender' => [
            'female' => 'زن',
            'male' => 'مرد',
            'other' => 'سایر',
            'unknown' => 'نامشخص',
        ],
        'applies_to' => [
            'online_booking' => 'رزرو آنلاین',
            'coupon' => 'کد کوپن',
            'loyalty' => 'باشگاه وفاداری',
            'service' => 'خدمت خاص',
            'all' => 'همهٔ نوبت‌ها',
        ],
        'discount_type' => [
            'percentage' => 'درصدی',
            'fixed' => 'مبلغ ثابت',
        ],
        'priority' => [
            'normal' => 'عادی',
            'urgent' => 'فوری',
            'emergency' => 'اورژانسی',
        ],
        'scope' => [
            'general' => 'عمومی',
            'branch' => 'شعبه',
            'service' => 'خدمت',
            'device' => 'دستگاه',
            'doctor' => 'پزشک',
        ],
        'weekday' => [
            '0' => 'یک‌شنبه',
            '1' => 'دوشنبه',
            '2' => 'سه‌شنبه',
            '3' => 'چهارشنبه',
            '4' => 'پنج‌شنبه',
            '5' => 'جمعه',
            '6' => 'شنبه',
        ],
        'resource' => [
            'appointments' => 'نوبت‌ها',
            'payments' => 'پرداخت‌ها',
            'insurances' => 'بیمه‌ها',
            'audit_logs' => 'لاگ حسابرسی',
        ],
        'format' => [
            'csv' => 'CSV (اکسل)',
        ],
        'file_category' => [
            'image' => 'تصویر',
            'report' => 'گزارش',
            'other' => 'سایر',
        ],
        'publication_status' => [
            'draft' => 'پیش‌نویس (منتشرنشده)',
            'published' => 'منتشر شده',
        ],
        'notification_status' => [
            'pending_provider' => 'در انتظار درگاه پیامک',
            'sent' => 'ارسال شده',
            'skipped' => 'ارسال نشد',
        ],
    ];

    /** Persian names for auditable model classes. */
    private const ENTITY_LABELS = [        'Appointment' => 'نوبت',
        'Patient' => 'بیمار',
        'Payment' => 'پرداخت',
        'Refund' => 'استرداد',
        'MedicalRecord' => 'جواب تصویربرداری',
        'MedicalRecordFile' => 'فایل جواب',
        'Discount' => 'کد تخفیف',
        'DiscountRedemption' => 'استفاده از تخفیف',
        'StaffUser' => 'حساب پرسنل',
        'ClinicBranch' => 'شعبه',
        'Service' => 'خدمت',
        'ServiceCategory' => 'دستهٔ خدمت',
        'BlogPost' => 'مقاله',
        'ContactMessage' => 'پیام تماس',
        'WorkingHour' => 'ساعت کاری',
        'ScheduleException' => 'استثنای برنامه',
        'Device' => 'دستگاه',
        'DoctorProfile' => 'پزشک',
        'InsuranceCompany' => 'شرکت بیمه',
        'PatientInsurance' => 'بیمهٔ بیمار',
        'CancellationPolicy' => 'قانون لغو نوبت',
        'ClinicSetting' => 'تنظیمات کلینیک',
    ];

    /** Fallback: entity part of an unknown dotted action (e.g. "discount" in "discount.created"). */
    private const ACTION_ENTITY_LABELS = [
        'appointment' => 'نوبت',
        'patient' => 'بیمار',
        'payment' => 'پرداخت',
        'refund' => 'استرداد',
        'discount' => 'کد تخفیف',
        'staff' => 'حساب پرسنل',
        'branch' => 'شعبه',
        'service' => 'خدمت',
        'doctor' => 'پزشک',
        'device' => 'دستگاه',
        'insurance' => 'بیمه',
        'settings' => 'تنظیمات کلینیک',
        'blog_post' => 'مقالهٔ وبلاگ',
        'contact_message' => 'پیام تماس',
        'medical_record' => 'جواب تصویربرداری',
        'working_hour' => 'ساعت کاری',
        'schedule_exception' => 'استثنای برنامه',
        'cancellation_policy' => 'قانون لغو نوبت',
        'export' => 'خروجی اکسل',
        'exports' => 'خروجی اکسل',
        'roles' => 'نقش‌ها و مدیران',
        'auth' => 'ورود مدیران',
    ];

    /** Fallback: verb part of an unknown dotted action (e.g. "created" in "discount.created"). */
    private const ACTION_VERB_LABELS = [
        'created' => 'ثبت',
        'updated' => 'ویرایش',
        'deleted' => 'حذف',
        'toggled' => 'تغییر وضعیت',
        'saved' => 'ذخیرهٔ',
        'viewed' => 'مشاهدهٔ',
        'exported' => 'تهیهٔ خروجی',
        'downloaded' => 'دریافت خروجی',
        'published' => 'انتشار',
        'unpublished' => 'لغو انتشار',
        'cancelled' => 'لغو',
        'confirmed' => 'تأیید',
        'uploaded' => 'آپلود',
        'processed' => 'پردازش',
        'failed' => 'ناموفق در',
        'rescheduled' => 'جابه‌جایی زمان',
    ];

    /**
     * GET /admin/audit-logs
     */
    public function index(Request $request): View
    {
        $action = trim(PersianDigits::toLatin((string) $request->query('action', '')));
        $staffUserId = $this->positiveIntOrNull($request->query('staff_user_id'));

        $branchRaw = trim(PersianDigits::toLatin((string) $request->query('branch', '')));
        $branchId = null;
        $branchGeneral = false;
        $branchParam = '';

        if ($branchRaw === 'general') {
            $branchGeneral = true;
            $branchParam = 'general';
        } elseif ($branchRaw !== '' && ctype_digit($branchRaw) && (int) $branchRaw > 0) {
            $branchId = (int) $branchRaw;
            $branchParam = (string) $branchId;
        }

        [$dateFrom, $dateFromJalali] = $this->resolveFilterDate($request, 'date_from');
        [$dateTo, $dateToJalali] = $this->resolveFilterDate($request, 'date_to');

        $query = AuditLog::query()->with([
            'staff_user' => static fn ($q) => $q->withTrashed(),
            'patient' => static fn ($q) => $q->withTrashed(),
        ]);

        if ($action !== '') {
            $query->where('action', $action);
        }

        if ($staffUserId !== null) {
            $query->where('staff_user_id', $staffUserId);
        }

        if ($branchId !== null) {
            $query->where(function (EloquentBuilder $q) use ($branchId): void {
                $q->where(function (EloquentBuilder $sub) use ($branchId): void {
                    $sub->where('auditable_type', Appointment::class)
                        ->whereIn('auditable_id', Appointment::query()->select('id')->where('clinic_branch_id', $branchId));
                })->orWhere(function (EloquentBuilder $sub) use ($branchId): void {
                    $sub->where('auditable_type', ClinicBranch::class)
                        ->where('auditable_id', $branchId);
                });
            });
        } elseif ($branchGeneral) {
            $query->where(function (EloquentBuilder $q): void {
                $q->whereNull('auditable_type')
                    ->orWhereNotIn('auditable_type', [Appointment::class, ClinicBranch::class])
                    ->orWhere(function (EloquentBuilder $sub): void {
                        $sub->where('auditable_type', Appointment::class)
                            ->whereIn('auditable_id', Appointment::query()->select('id')->whereNull('clinic_branch_id'));
                    });
            });
        }

        if ($dateFrom !== null) {
            $query->whereDate('created_at', '>=', $dateFrom->toDateString());
        }

        if ($dateTo !== null) {
            $query->whereDate('created_at', '<=', $dateTo->toDateString());
        }

        $logs = $query
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $branches = ClinicBranch::query()->orderBy('id')->get(['id', 'name']);
        $branchNames = [];

        foreach ($branches as $branch) {
            $branchNames[(int) $branch->id] = (string) $branch->name;
        }

        // Branch label for Appointment logs on this page (one query, no N+1).
        $appointmentIds = [];

        foreach ($logs as $log) {
            if ($log->auditable_type === Appointment::class && $log->auditable_id !== null) {
                $appointmentIds[] = (int) $log->auditable_id;
            }
        }

        $appointmentBranchMap = [];

        if ($appointmentIds !== []) {
            $appointmentBranchMap = Appointment::query()
                ->whereIn('id', array_values(array_unique($appointmentIds)))
                ->pluck('clinic_branch_id', 'id')
                ->all();
        }

        foreach ($logs as $log) {
            $this->presentLog($log, $branchNames, $appointmentBranchMap);
        }

        $staffOptions = StaffUser::withTrashed()
            ->orderBy('name')
            ->get(['id', 'name']);

        $actionOptions = AuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->limit(300)
            ->pluck('action')
            ->all();

        $allActions = array_values(array_unique(array_merge(
            $actionOptions,
            array_keys(self::ACTION_LABELS),
            $action !== '' ? [$action] : [],
        )));

        sort($allActions);

        $exportQuery = array_filter([
            'action' => $action !== '' ? $action : null,
            'staff_user_id' => $staffUserId,
            'branch' => $branchParam !== '' ? $branchParam : null,
            'date_from' => $dateFrom?->toDateString(),
            'date_to' => $dateTo?->toDateString(),
        ], static fn ($value) => $value !== null && $value !== '');

        return view('admin.pages.audit-logs.index', array_merge([
            'logs' => $logs,
            'staffOptions' => $staffOptions,
            'actionOptions' => $allActions,
            'actionLabels' => self::ACTION_LABELS,
            'action' => $action,
            'staffUserId' => $staffUserId,
            'branch' => $branchParam,
            'branches' => $branches,
            'dateFromJalali' => $dateFromJalali,
            'dateToJalali' => $dateToJalali,
            'dateFrom' => $dateFrom?->toDateString(),
            'dateTo' => $dateTo?->toDateString(),
            'exportQuery' => $exportQuery,
        ], $this->adminLayoutData()));
    }

    // ---------------------------------------------------------------------
    // Presentation helpers (Persian labels + readable diff)
    // ---------------------------------------------------------------------

    /**
     * Adds view-only attributes to the AuditLog model instance:
     * action_label, changes [{key,label,old,new}], entity_label, branch_label,
     * created_at_iso, created_at_jalali.
     *
     * @param  array<int, string>  $branchNames
     * @param  array<int, int|null>  $appointmentBranchMap
     */
    private function presentLog(AuditLog $log, array $branchNames, array $appointmentBranchMap): void
    {
        $action = (string) $log->action;

        $log->setAttribute('action_label', $this->actionLabel($action));
        $log->setAttribute('changes', $this->diffRows($log->old_values, $log->new_values));
        $log->setAttribute('entity_label', $this->entityLabel($log));

        $branchLabel = 'عمومی یا بدون شعبه';

        if ($log->auditable_type === Appointment::class && $log->auditable_id !== null) {
            $branchId = $appointmentBranchMap[(int) $log->auditable_id] ?? null;

            if ($branchId !== null && isset($branchNames[(int) $branchId])) {
                $branchLabel = $branchNames[(int) $branchId];
            }
        } elseif ($log->auditable_type === ClinicBranch::class && $log->auditable_id !== null) {
            $branchLabel = $branchNames[(int) $log->auditable_id]
                ?? ('شعبهٔ #' . PersianDigits::toPersian((string) $log->auditable_id));
        }

        $log->setAttribute('branch_label', $branchLabel);

        $createdAt = null;

        try {
            $createdAt = $log->created_at ? Carbon::parse((string) $log->created_at) : null;
        } catch (Throwable) {
            $createdAt = null;
        }

        $log->setAttribute('created_at_iso', $createdAt?->toIso8601String());
        $log->setAttribute('created_at_jalali', $createdAt !== null
            ? Money::toPersianDigits(JalaliDate::label($createdAt, 'Y/m/d H:i:s'))
            : '—');
    }

    private function actionLabel(string $action): string
    {
        if (isset(self::ACTION_LABELS[$action])) {
            return self::ACTION_LABELS[$action];
        }

        // Graceful fallback for actions added by future packages: entity.verb
        $parts = explode('.', $action);

        if (count($parts) === 2) {
            $verb = self::ACTION_VERB_LABELS[$parts[1]] ?? null;

            if ($verb !== null) {
                $entity = self::ACTION_ENTITY_LABELS[$parts[0]] ?? $parts[0];

                return trim($verb . ' ' . $entity);
            }
        }

        return $action;
    }

    private function entityLabel(AuditLog $log): string
    {
        if (! $log->auditable_type) {
            return '—';
        }

        $short = class_basename((string) $log->auditable_type);
        $label = self::ENTITY_LABELS[$short] ?? $short;

        if ($log->auditable_id === null) {
            return $label;
        }

        return $label . ' شمارهٔ ' . PersianDigits::toPersian((string) $log->auditable_id);
    }

    /**
     * Builds the «فیلد | قبل از عملیات | بعد از عملیات» rows from old_values / new_values.
     *
     * @return array<int, array{key: string, label: string, old: string, new: string}>
     */
    private function diffRows(mixed $oldValues, mixed $newValues): array
    {
        $old = is_array($oldValues) ? $oldValues : [];
        $new = is_array($newValues) ? $newValues : [];

        if ($old === [] && $new === []) {
            return [];
        }

        $oldIsList = $old !== [] && array_is_list($old);
        $newIsList = $new !== [] && array_is_list($new);

        // A plain list (no field names) — show it as one «مقادیر» row.
        if ($oldIsList || $newIsList) {
            return [[
                'key' => 'values',
                'label' => 'مقادیر',
                'old' => $old === [] ? '—' : $this->formatValue('values', $old),
                'new' => $new === [] ? '—' : $this->formatValue('values', $new),
            ]];
        }

        $keys = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));
        $rows = [];

        foreach ($keys as $key) {
            $keyString = (string) $key;

            $rows[] = [
                'key' => $keyString,
                'label' => self::FIELD_LABELS[$keyString] ?? $keyString,
                'old' => array_key_exists($key, $old) ? $this->formatValue($keyString, $old[$key]) : '—',
                'new' => array_key_exists($key, $new) ? $this->formatValue($keyString, $new[$key]) : '—',
            ];
        }

        return $rows;
    }

    private function formatValue(string $key, mixed $value): string
    {
        $normalizedKey = strtolower($key);

        if (in_array($normalizedKey, self::SENSITIVE_KEYS, true)) {
            return '•••••• (مخفی شده)';
        }

        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $this->booleanLabel($normalizedKey, $value);
        }

        if (is_array($value)) {
            if ($value === []) {
                return '—';
            }

            if (array_is_list($value)) {
                $parts = [];

                foreach ($value as $item) {
                    if (is_array($item) || is_object($item) || $item === null) {
                        $parts = null;
                        break;
                    }

                    $parts[] = $this->formatScalar($normalizedKey, $item);
                }

                if ($parts !== null) {
                    return implode('، ', $parts);
                }
            }

            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $encoded === false ? '—' : $encoded;
        }

        if (is_object($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $encoded === false ? '—' : $encoded;
        }

        return $this->formatScalar($normalizedKey, $value);
    }

    private function formatScalar(string $key, mixed $value): string
    {
        if (is_bool($value)) {
            return $this->booleanLabel($key, $value);
        }

        if ($value === null) {
            return '—';
        }

        if (is_array($value) || is_object($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $encoded === false ? '—' : $encoded;
        }

        $original = trim((string) $value);

        if ($original === '') {
            return '—';
        }

        $latin = trim(PersianDigits::toLatin($original));
        $lower = strtolower($latin);

        // Booleans stored as 1/0/'1'/'0'/'true'/'false'
        if (in_array($key, self::BOOLEAN_KEYS, true) && in_array($lower, ['1', '0', 'true', 'false'], true)) {
            return $this->booleanLabel($key, in_array($lower, ['1', 'true'], true));
        }

        // Enum-like values
        if (isset(self::VALUE_LABELS[$key][$latin])) {
            return self::VALUE_LABELS[$key][$latin];
        }

        // Dates / datetimes → Jalali (working_hours logs store time-only strings)
        if (isset(self::DATE_KEYS[$key])) {
            if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $latin) === 1) {
                return Money::toPersianDigits($latin);
            }

            try {
                return Money::toPersianDigits(JalaliDate::label(Carbon::parse($latin), self::DATE_KEYS[$key]));
            } catch (Throwable) {
                // fall through and show the raw value
            }
        }

        // Numbers
        if (preg_match('/^-?\d+(\.\d+)?$/', $latin) === 1) {
            return $this->formatNumber($key, $latin);
        }

        // Free text (names, notes, reasons…) stays exactly as stored.
        return $original;
    }

    private function booleanLabel(string $key, bool $value): string
    {
        return match ($key) {
            'is_active', 'online_booking_enabled' => $value ? 'فعال' : 'غیرفعال',
            'is_bookable' => $value ? 'نوبت‌پذیر' : 'غیرقابل نوبت‌دهی',
            'is_visible_to_patient' => $value ? 'قابل مشاهده برای بیمار' : 'پنهان از بیمار',
            'is_primary' => $value ? 'بله (بیمهٔ اصلی)' : 'خیر',
            'is_holiday' => $value ? 'تعطیل' : 'غیرتعطیل',
            'document_uploaded', 'referral_uploaded' => $value ? 'بارگذاری شد' : 'بارگذاری نشد',
            default => $value ? 'بله' : 'خیر',
        };
    }

    private function formatNumber(string $key, string $latinNumber): string
    {
        if (! $this->isMeasureKey($key)) {
            return Money::toPersianDigits($latinNumber);
        }

        $decimals = 0;

        if (str_contains($latinNumber, '.')) {
            $decimals = min(strlen(rtrim(explode('.', $latinNumber)[1], '0')), 2);
        }

        $formatted = Money::toPersianDigits(number_format((float) $latinNumber, $decimals, '٫', '٬'));

        if (str_ends_with($key, '_toman')) {
            return $formatted . ' تومان';
        }

        if (str_ends_with($key, '_rial')) {
            return $formatted . ' ریال';
        }

        if (str_ends_with($key, '_percent')) {
            return $formatted . '٪';
        }

        return $formatted;
    }

    private function isMeasureKey(string $key): bool
    {
        static $measureKeys = [
            'amount', 'price', 'value', 'discount_amount', 'discount_percent', 'insurance_share_amount',
            'final_price_snapshot', 'service_price_snapshot', 'deposit_snapshot', 'deposit_amount',
            'max_discount_amount', 'min_order_amount', 'online_discount_percent', 'duration_minutes',
            'refund_pending_rial',
        ];

        if (in_array($key, $measureKeys, true)) {
            return true;
        }

        foreach (['_rial', '_toman', '_amount', '_percent', '_snapshot'] as $suffix) {
            if (str_ends_with($key, $suffix)) {
                return true;
            }
        }

        return false;
    }

    // ---------------------------------------------------------------------
    // Filter helpers
    // ---------------------------------------------------------------------

    /**
     * Resolve a Jalali/Gregorian date filter (visible "{base}_jalali" + hidden "{base}").
     * Direct Gregorian or Jalali values in "{base}" are accepted as well.
     *
     * @return array{0: Carbon|null, 1: string} [parsed date, value shown in the Jalali input]
     */
    private function resolveFilterDate(Request $request, string $base): array
    {
        $jalaliRaw = $request->query($base . '_jalali');
        $hiddenRaw = $request->query($base);

        $jalaliInput = is_string($jalaliRaw) ? trim(PersianDigits::toLatin($jalaliRaw)) : '';
        $hiddenInput = is_string($hiddenRaw) ? trim(PersianDigits::toLatin($hiddenRaw)) : '';

        $parsed = null;

        if ($jalaliInput !== '') {
            $parsed = JalaliDate::parseInput($jalaliInput);
        }

        if ($parsed === null && $hiddenInput !== '') {
            $parsed = JalaliDate::parseInput($hiddenInput);
        }

        if ($parsed !== null) {
            $display = ($jalaliInput !== '' && JalaliDate::looksLikeJalali($jalaliInput))
                ? $jalaliInput
                : JalaliDate::toJalaliString($parsed, 'Y/m/d');
        } else {
            $display = $jalaliInput;
        }

        return [$parsed, $display];
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
