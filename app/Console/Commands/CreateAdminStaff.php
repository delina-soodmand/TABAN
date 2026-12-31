<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\StaffUser;
use App\Support\PersianDigits;
use Illuminate\Console\Command;

/**
 * Creates (or updates) a staff account with the real "admin" role so the
 * clinic can sign in at /admin/login immediately.
 *
 *   php artisan taban:make-admin
 *   php artisan taban:make-admin --name="مدیر کل" --phone=09121234567 --email=admin@example.com
 *
 * No password is ever hardcoded here or in any seeder: it is asked hidden
 * (interactive) or passed with --password. The StaffUser model casts
 * "password" => "hashed", so the plain value given to $staff->password is
 * hashed on save exactly once.
 */
class CreateAdminStaff extends Command
{
    protected $signature = 'taban:make-admin
        {--name= : نام و نام خانوادگی پرسنل}
        {--phone= : شماره موبایل پرسنل (یگانه، مثل 09121234567)}
        {--email= : ایمیل پرسنل (اختیاری)}
        {--password= : رمز عبور؛ اگر خالی باشد به‌صورت مخفی پرسیده می‌شود}';

    protected $description = 'ساخت یا به‌روزرسانی حساب مدیر کل با نقش admin برای پنل مدیران TABAN';

    public function handle(): int
    {
        $nameOption = $this->option('name');
        $phoneOption = $this->option('phone');
        $emailOption = $this->option('email');
        $passwordOption = $this->option('password');

        $fullyInteractive = $nameOption === null && $phoneOption === null && $passwordOption === null;

        $name = PersianDigits::normalizePersianText((string) ($nameOption ?? ''));

        if ($name === '') {
            if (! $this->input->isInteractive()) {
                $this->error('گزینه --name را بدهید.');
                return self::FAILURE;
            }

            $name = PersianDigits::normalizePersianText((string) $this->ask('نام و نام خانوادگی پرسنل'));
        }

        if ($name === '') {
            $this->error('نام نمی‌تواند خالی باشد.');
            return self::FAILURE;
        }

        if (str_contains($name, '?') || str_contains($name, '؟')) {
            $this->error('نام واردشده شامل «?» است؛ احتمالاً متن فارسی در PowerShell درست منتقل نشده. دستور را بدون --name (تعاملی) اجرا کن یا اول در PowerShell دستور chcp 65001 را بزن.');
            return self::FAILURE;
        }

        $phone = PersianDigits::normalizePhone((string) $phoneOption);

        if ($phone === '') {
            if (! $this->input->isInteractive()) {
                $this->error('گزینه --phone را بدهید.');
                return self::FAILURE;
            }

            $phone = PersianDigits::normalizePhone((string) $this->ask('شماره موبایل (مثلاً 09121234567)'));
        }

        if (preg_match('/^09\d{9}$/', $phone) !== 1) {
            $this->error('شماره موبایل باید با 09 شروع شود و ۱۱ رقم باشد. نمونه: 09121234567');
            return self::FAILURE;
        }

        $email = trim((string) $emailOption);

        if ($email === '' && $fullyInteractive) {
            $email = trim((string) $this->ask('ایمیل (اختیاری؛ برای نداشتن ایمیل خالی بگذارید)', ''));
        }

        $email = $email !== '' ? strtolower($email) : null;

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('ایمیل وارد شده معتبر نیست.');
            return self::FAILURE;
        }

        $password = (string) $passwordOption;
        $promptedPassword = false;

        if ($password === '') {
            if (! $this->input->isInteractive()) {
                $this->error('گزینه --password را بدهید.');
                return self::FAILURE;
            }

            $password = (string) $this->secret('رمز عبور (حداقل ۸ کاراکتر)');
            $promptedPassword = true;
        }

        if (mb_strlen($password) < 8) {
            $this->error('رمز عبور باید حداقل ۸ کاراکتر باشد.');
            return self::FAILURE;
        }

        if ($promptedPassword) {
            $passwordAgain = (string) $this->secret('تکرار رمز عبور');

            if ($passwordAgain !== $password) {
                $this->error('دو رمز عبور یکسان نیستند.');
                return self::FAILURE;
            }
        }

        $adminRole = Role::query()->where('name', 'admin')->first();

        if (! $adminRole) {
            $this->error('نقش admin در جدول roles پیدا نشد. اول سیدرها را اجرا کن: php artisan db:seed');
            return self::FAILURE;
        }

        $existing = StaffUser::withTrashed()->where('phone', $phone)->first();

        if ($email !== null) {
            $emailTaken = StaffUser::withTrashed()
                ->where('email', $email)
                ->when(
                    $existing !== null,
                    static fn ($query) => $query->where('id', '!=', $existing->getKey())
                )
                ->exists();

            if ($emailTaken) {
                $this->error('این ایمیل برای حساب پرسنلی دیگری ثبت شده است.');
                return self::FAILURE;
            }
        }

        if ($existing) {
            if (method_exists($existing, 'trashed') && $existing->trashed()) {
                $existing->restore();
            }

            $existing->name = $name;
            $existing->email = $email ?? $existing->email;
            $existing->password = $password; // hashed once by the StaffUser "hashed" cast
            $existing->is_active = true;
            $existing->save();

            $staff = $existing;
            $this->info('حساب پرسنلی موجود با این شماره پیدا شد و به‌روزرسانی شد.');
        } else {
            $staff = new StaffUser();
            $staff->name = $name;
            $staff->phone = $phone;
            $staff->email = $email;
            $staff->password = $password; // hashed once by the StaffUser "hashed" cast
            $staff->is_active = true;
            $staff->save();

            $this->info('حساب مدیر جدید ساخته شد.');
        }

        // Pivot table: role_staff_user (see 2026_01_01_000002_create_roles_and_permissions_tables).
        $staff->roles()->syncWithoutDetaching([$adminRole->getKey()]);

        $this->newLine();
        $this->line('شناسه: ' . $staff->getKey());
        $this->line('نام: ' . $staff->name);
        $this->line('موبایل: ' . $staff->phone);
        $this->line('ایمیل: ' . ($staff->email ?? '—'));
        $this->line('نقش: ' . $adminRole->label . ' (' . $adminRole->name . ')');
        $this->line('آدرس ورود: ' . url('/admin/login'));
        $this->newLine();
        $this->info('آماده است. حالا php artisan serve را اجرا کن و وارد شو.');

        return self::SUCCESS;
    }
}
