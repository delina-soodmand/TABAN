<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\DeviceMaintenanceStatus;
use App\Enums\NotificationStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Appointment;
use App\Models\AppointmentFormAnswer;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditLog;
use App\Models\BlogPost;
use App\Models\CancellationPolicy;
use App\Models\ClinicBranch;
use App\Models\ClinicSetting;
use App\Models\ContactMessage;
use App\Models\Device;
use App\Models\DeviceMaintenanceRecord;
use App\Models\Discount;
use App\Models\DiscountRedemption;
use App\Models\DoctorProfile;
use App\Models\ExternalIntegration;
use App\Models\FormQuestion;
use App\Models\FormTemplate;
use App\Models\InsuranceCompany;
use App\Models\IntegrationLog;
use App\Models\MedicalRecord;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Patient;
use App\Models\PatientInsurance;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Role;
use App\Models\ScheduleException;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\StaffUser;
use App\Models\WorkingHour;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * ---------------------------------------------------------------------------
 * TABAN — DemoDataSeeder (داده نمونه واقع‌گرایانه برای تست کامل پنل مدیریت)
 * ---------------------------------------------------------------------------
 * اجرا:
 *   php artisan db:seed --class=DemoDataSeeder --force
 *
 * ویژگی‌ها:
 *   - 100% idempotent: اجرای دوباره باعث خطای unique یا رکورد تکراری نمی‌شود.
 *   - داده واقعی ایرانی: کد ملی معتبر (الگوریتم mod-11)، موبایل 09xxxxxxxxx،
 *     نام‌های فارسی/مازندرانی، شعبه‌های واقعی ساری (جاده دریا / امیرمازندرانی).
 *   - SAFE: روی APP_ENV=production بدون --force اجرا نمی‌شود و DatabaseSeeder
 *     دست‌نخورده است (داده دمو هرگز به‌صورت اتفاقی در production اجرا نمی‌شود).
 *   - همه مبالغ به «ریال» (IRR) ذخیره می‌شوند؛ نمایش پنل آن‌ها را ÷ ۱۰ (تومان) می‌کند.
 *   - قوانین واقعی کلینیک (فرم دست‌نویس مدیریت تابان):
 *       CT / OPG / Mammo / Ultrasound = ۱۰ دقیقه، X-ray / DEXA = ۲۰ دقیقه،
 *       MRI متغیر (۲۰ تا ۴۵ دقیقه)، همه با buffer صفر؛
 *       requires_phone_call = true برای همه خدمات؛ بیعانه متفاوت برای هر خدمت؛
 *       دو دستگاه CT در شعبه جاده دریا؛ بیمه‌های دی/دانا/کوثر/ایران/آسیا و ...؛
 *       سیاست لغو پیش‌فرض = none (بدون امکان لغو/بازگشت وجه به‌صورت آنلاین)؛
 *       پیامک‌ها: تأیید نوبت، ورود به سایت (OTP)، یادآوری ۲۴ ساعته، آماده‌شدن جواب.
 *
 * داده‌ها با mt_srand(14051011) تولید می‌شوند تا بین اجراها یکنواخت بمانند.
 */
class DemoDataSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'Taban@1405';
    public const RANDOM_SEED = 14051011;
    public const AUDIT_MARKER = 'TabanDemoSeeder';

    private Carbon $now;
    private Carbon $today;
    private string $jy;

    /** @var array<string, ClinicBranch> */
    private array $branches = [];

    /** @var array<string, ServiceCategory> */
    private array $categories = [];

    /** @var array<string, Service> */
    private array $services = [];

    /** @var array<string, string> service code => category slug */
    private array $serviceCategoryByCode = [];

    /** @var array<string, string> service code => duration in minutes */
    private array $serviceDurationByCode = [];

    /** @var array<string, Device> */
    private array $devices = [];

    /** @var array<string, array<int, string>> service code => device codes */
    private array $serviceDevices = [];

    /** @var array<string, StaffUser> */
    private array $staff = [];

    /** @var array<string, DoctorProfile> */
    private array $doctorProfiles = [];

    /** @var array<string, string> doctor key => staff key */
    private array $doctorKeyByStaff = [];

    /** @var array<string, int> insurance code => id */
    private array $insurers = [];

    private int $nonePolicyId = 0;

    /** @var array<int, Patient> index 0..69 */
    private array $patients = [];

    /** @var array<int, array<int, array{id:int, company_id:int, is_primary:bool}>> */
    private array $patientInsurances = [];

    /** @var array<string, Discount> */
    private array $discounts = [];

    /** @var array<int, array<string, mixed>> */
    private array $workingHours = [];

    /** @var array<int, array<string, mixed>> */
    private array $exceptions = [];

    /** @var array<string, int> reason => schedule_exception id */
    private array $exceptionIds = [];

    /** @var array<string, array<string, FormQuestion>> template key => key => question */
    private array $formQuestions = [];

    /** @var array<string, int> template key => form_template id */
    private array $formTemplateIds = [];

    /** @var array<string, array{device_id:int, branch_id:int}> */
    private array $deviceInfo = [];

    /** @var array<int, Appointment> */
    private array $appointments = [];

    /** @var array<string, array<int, Appointment>> status => appointments */
    private array $appointmentsByStatus = [];

    /** @var array<int, array<string, mixed>> plans for discount_redemptions */
    private array $redemptionPlans = [];

    /** Counter to keep appointment_form_answers on ~40 appointments */
    private int $formAnswerAppointments = 0;

    /** @var array<int, array<string, mixed>> */
    private array $paymentRecords = [];

    /** @var array<int, array<string, mixed>> */
    private array $medicalRecords = [];

    /** @var array<int, BlogPost> */
    private array $blogPosts = [];

    /** @var array<string, ContactMessage> */
    private array $contactMessages = [];

    /** @var array<string, ExternalIntegration> */
    private array $integrations = [];

    /** @var array<string, array<int, array{start:int, end:int}>> device id => busy intervals */
    private array $deviceBusy = [];

    /** @var array<string, array<int, array{start:int, end:int}>> patient id => busy */
    private array $patientBusy = [];

    /** @var array<string, array<int, array{start:int, end:int}>> doctor profile id => busy */
    private array $doctorBusy = [];

    // ---------------------------------------------------------------------
    // Entry point
    // ---------------------------------------------------------------------

    public function run(): void
    {
        $force = false;

        if ($this->command !== null) {
            try {
                $force = (bool) $this->command->option('force');
            } catch (Throwable) {
                $force = false;
            }
        }

        $environment = app()->environment();
        $safeEnvironments = ['local', 'testing', 'staging', 'development'];

        if (! in_array($environment, $safeEnvironments, true) && ! $force) {
            $this->command?->warn('DemoDataSeeder aborted: APP_ENV=' . $environment . '. اجرای این سیدر فقط در local/testing/staging مجاز است یا با فلگ --force.');
            $this->command?->warn('هیچ داده‌ای نوشته نشد. برای اجرای اجباری: php artisan db:seed --class=DemoDataSeeder --force');
            return;
        }

        $this->now = Carbon::now();
        $this->today = Carbon::today();
        $this->jy = function_exists('verta') ? (string) verta($this->today)->format('Y') : $this->today->format('Y');

        mt_srand(self::RANDOM_SEED);

        // Seed the required base data first (idempotent seeders already in the repo).
        $baseSeeders = [
            RoleSeeder::class,
            PermissionSeeder::class,
            RolePermissionSeeder::class,
            ClinicBranchSeeder::class,
            ServiceCategorySeeder::class,
            ClinicSettingSeeder::class,
            DiscountSeeder::class,
        ];

        $existingBase = array_values(array_filter($baseSeeders, static fn (string $class): bool => class_exists($class)));

        if ($existingBase !== []) {
            $this->call($existingBase);
        }

        foreach (['TABAN-DARYA', 'TABAN-AMIR'] as $code) {
            $branch = ClinicBranch::query()->where('code', $code)->first();
            if ($branch === null) {
                throw new RuntimeException('شعبه ' . $code . ' پیدا نشد؛ ClinicBranchSeeder را بررسی کنید.');
            }
            $this->branches[$code] = $branch;
        }

        foreach (ServiceCategory::query()->get() as $category) {
            $this->categories[$category->slug] = $category;
        }

        $this->seedInsuranceCompanies();
        $this->seedCancellationPolicies();
        $this->seedServiceCategoriesAndServices();
        $this->seedDevices();
        $this->seedServiceDevices();
        $this->seedStaffAndDoctors();
        $this->seedWorkingHours();
        $this->seedScheduleExceptions();
        $this->seedFormTemplates();
        $this->seedDeviceMaintenance();
        $this->seedDiscounts();
        $this->seedPatients();
        $this->seedPatientInsurances();
        $this->seedAppointments();
        $this->seedDiscountRedemptions();
        $this->seedPayments();
        $this->seedRefunds();
        $this->seedMedicalRecords();
        $this->seedNotificationTemplatesAndLogs();
        $this->seedBlogPosts();
        $this->seedContactMessages();
        $this->seedExternalIntegrations();
        $this->seedAuditLogs();

        $this->printSummary();
    }

    // ---------------------------------------------------------------------
    // Small helpers
    // ---------------------------------------------------------------------

    private function lines(string ...$lines): string
    {
        return implode("\n", $lines);
    }

    private function jdate(Carbon $date): string
    {
        if (function_exists('verta')) {
            try {
                return (string) verta($date->copy())->format('Y/m/d');
            } catch (Throwable) {
                // fall through
            }
        }

        return $date->format('Y/m/d');
    }

    private function jdatetime(Carbon $date): string
    {
        if (function_exists('verta')) {
            try {
                return (string) verta($date->copy())->format('Y/m/d H:i');
            } catch (Throwable) {
                // fall through
            }
        }

        return $date->format('Y/m/d H:i');
    }

    private function makeNationalCode(int $seed): string
    {
        $base = 100000000 + (($seed * 7139123) % 900000000);

        if ($base > 999999999) {
            $base = (int) ($base % 900000000) + 100000000;
        }

        $digits = str_split((string) $base);
        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $sum += ((int) $digits[$i]) * (10 - $i);
        }

        $remainder = $sum % 11;
        $check = $remainder < 2 ? $remainder : 11 - $remainder;

        return (string) $base . $check;
    }

    private function timeToMinutes(string $time): int
    {
        $parts = explode(':', $time);

        return ((int) ($parts[0] ?? 0)) * 60 + (int) ($parts[1] ?? 0);
    }

    private function minutesToTime(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * Mirrors SlotAvailability::rangesFor() for our in-memory working_hours and
     * schedule_exceptions. Never applies the config fallback (so seeded
     * appointments are always inside explicitly configured working hours).
     *
     * @return array{ranges: array<int, array{start:int, end:int}>, blocked: array<int, array{start:int, end:int}>, closed: bool}
     */
    private function rangesForDay(int $branchId, int $serviceId, Carbon $day): array
    {
        $weekday = (int) $day->copy()->dayOfWeek;
        $dateString = $day->toDateString();

        $matching = [];

        foreach ($this->workingHours as $row) {
            if (! $row['is_active'] || $row['weekday'] !== $weekday) {
                continue;
            }

            if ($row['clinic_branch_id'] !== null && $row['clinic_branch_id'] !== $branchId) {
                continue;
            }

            if ($row['service_id'] !== null && $row['service_id'] !== $serviceId) {
                continue;
            }

            $matching[] = $row;
        }

        $serviceRows = array_values(array_filter($matching, static fn (array $r): bool => $r['service_id'] === $serviceId));
        $chosen = $serviceRows !== []
            ? $serviceRows
            : array_values(array_filter($matching, static fn (array $r): bool => $r['service_id'] === null));

        $ranges = [];

        foreach ($chosen as $row) {
            $start = $this->timeToMinutes($row['starts_at']);
            $end = $this->timeToMinutes($row['ends_at']);

            if ($end > $start) {
                $ranges[] = ['start' => $start, 'end' => $end];
            }
        }

        $blocked = [];
        $closed = false;

        foreach ($this->exceptions as $exception) {
            if ($exception['exception_date'] !== $dateString) {
                continue;
            }

            if ($exception['clinic_branch_id'] !== null && $exception['clinic_branch_id'] !== $branchId) {
                continue;
            }

            if ($exception['service_id'] !== null && $exception['service_id'] !== $serviceId) {
                continue;
            }

            if ($exception['type'] === 'closed') {
                $closed = true;
                continue;
            }

            if ($exception['type'] === 'extra_hours' && $exception['starts_at'] && $exception['ends_at']) {
                $start = $this->timeToMinutes($exception['starts_at']);
                $end = $this->timeToMinutes($exception['ends_at']);

                if ($end > $start) {
                    $ranges[] = ['start' => $start, 'end' => $end];
                }
                continue;
            }

            if ($exception['type'] === 'blocked') {
                $start = $exception['starts_at'] ? $this->timeToMinutes($exception['starts_at']) : 0;
                $end = $exception['ends_at'] ? $this->timeToMinutes($exception['ends_at']) : 1439;

                if ($end > $start) {
                    $blocked[] = ['start' => $start, 'end' => $end];
                }
            }
        }

        if ($closed) {
            return ['ranges' => [], 'blocked' => [], 'closed' => true];
        }

        return ['ranges' => $ranges, 'blocked' => $blocked, 'closed' => false];
    }

    /**
     * @param array<int, array{start:int, end:int}> $intervals
     */
    private function hasOverlap(array $intervals, int $start, int $end): bool
    {
        foreach ($intervals as $interval) {
            if ($start < $interval['end'] && $end > $interval['start']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Finds a free slot for the given day/branch/service/device/patient/doctor.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function findSlot(
        Carbon $day,
        int $branchId,
        int $serviceId,
        int $durationMinutes,
        int $deviceId,
        int $patientId,
        ?int $doctorProfileId
    ): ?array {
        $info = $this->rangesForDay($branchId, $serviceId, $day);

        if ($info['ranges'] === []) {
            return null;
        }

        $step = 30;
        $candidates = [];

        foreach ($info['ranges'] as $range) {
            for ($minute = $range['start']; $minute + $durationMinutes <= $range['end']; $minute += $step) {
                $blocked = false;

                foreach ($info['blocked'] as $block) {
                    if ($minute < $block['end'] && ($minute + $durationMinutes) > $block['start']) {
                        $blocked = true;
                        break;
                    }
                }

                if (! $blocked) {
                    $candidates[] = $minute;
                }
            }
        }

        if ($candidates === []) {
            return null;
        }

        $count = count($candidates);
        $offset = mt_rand(0, $count - 1);

        for ($k = 0; $k < $count; $k++) {
            $minute = $candidates[($offset + $k) % $count];
            $start = $day->copy()->setTime(intdiv($minute, 60), $minute % 60, 0);
            $end = $start->copy()->addMinutes($durationMinutes);
            $startTs = $start->timestamp;
            $endTs = $end->timestamp;

            $deviceKey = (string) $deviceId;
            $patientKey = (string) $patientId;
            $doctorKey = $doctorProfileId !== null ? (string) $doctorProfileId : null;

            if ($this->hasOverlap($this->deviceBusy[$deviceKey] ?? [], $startTs, $endTs)) {
                continue;
            }

            if ($this->hasOverlap($this->patientBusy[$patientKey] ?? [], $startTs, $endTs)) {
                continue;
            }

            if ($doctorKey !== null && $this->hasOverlap($this->doctorBusy[$doctorKey] ?? [], $startTs, $endTs)) {
                continue;
            }

            $this->deviceBusy[$deviceKey][] = ['start' => $startTs, 'end' => $endTs];
            $this->patientBusy[$patientKey][] = ['start' => $startTs, 'end' => $endTs];

            if ($doctorKey !== null) {
                $this->doctorBusy[$doctorKey][] = ['start' => $startTs, 'end' => $endTs];
            }

            return [$start, $end];
        }

        return null;
    }

    // ---------------------------------------------------------------------
    // Insurers
    // ---------------------------------------------------------------------

    private function seedInsuranceCompanies(): void
    {
        $insurers = [
            ['code' => 'TAMIN', 'name' => 'تأمین اجتماعی', 'phone' => '02164570000', 'is_active' => true],
            ['code' => 'SALAMAT-IRANIAN', 'name' => 'سلامت ایرانیان (خدمات درمانی)', 'phone' => '02188903344', 'is_active' => true],
            ['code' => 'NIRUHA', 'name' => 'نیروهای مسلح', 'phone' => '02188114500', 'is_active' => true],
            ['code' => 'DAY', 'name' => 'دی', 'phone' => '02189341000', 'is_active' => true],
            ['code' => 'DANA', 'name' => 'دانا', 'phone' => '02188551280', 'is_active' => true],
            ['code' => 'KOSAR', 'name' => 'کوثر', 'phone' => '02188990011', 'is_active' => true],
            ['code' => 'IRAN', 'name' => 'ایران', 'phone' => '02188608000', 'is_active' => true],
            ['code' => 'ASIA', 'name' => 'آسیا', 'phone' => '02188665500', 'is_active' => false],
        ];

        foreach ($insurers as $row) {
            $company = InsuranceCompany::query()->updateOrCreate(
                ['code' => $row['code']],
                [
                    'name' => $row['name'],
                    'phone' => $row['phone'],
                    'is_active' => $row['is_active'],
                ]
            );

            $this->insurers[$row['code']] = (int) $company->id;
        }
    }

    // ---------------------------------------------------------------------
    // Cancellation policies
    // ---------------------------------------------------------------------

    private function seedCancellationPolicies(): void
    {
        $none = CancellationPolicy::query()->updateOrCreate(
            ['name' => 'سیاست عدم امکان لغو آنلاین تابان'],
            [
                'free_cancellation_before_hours' => 24,
                'refund_type' => 'none',
                'refund_value' => 0,
                'is_active' => true,
            ]
        );

        $this->nonePolicyId = (int) $none->id;

        // Legacy/inactive policies kept for testing the CRUD/toggle UI.
        $legacy = [
            [
                'name' => 'بازگشت کامل مبلغ (سیاست قدیمی)',
                'free_cancellation_before_hours' => 48,
                'refund_type' => 'full',
                'refund_value' => 0,
                'is_active' => false,
            ],
            [
                'name' => 'بازگشت ۵۰ درصدی (سیاست قدیمی)',
                'free_cancellation_before_hours' => 24,
                'refund_type' => 'percentage',
                'refund_value' => 50,
                'is_active' => false,
            ],
            [
                'name' => 'بازگشت مبلغ ثابت ۵۰۰ هزار تومان (سیاست قدیمی)',
                'free_cancellation_before_hours' => 24,
                'refund_type' => 'fixed',
                'refund_value' => 5000000,
                'is_active' => false,
            ],
        ];

        foreach ($legacy as $row) {
            CancellationPolicy::query()->updateOrCreate(['name' => $row['name']], $row);
        }
    }

    // ---------------------------------------------------------------------
    // Service categories + services
    // ---------------------------------------------------------------------

    private function seedServiceCategoriesAndServices(): void
    {
        $categories = [
            'mri' => ['name' => 'ام‌آر‌آی', 'description' => 'تصویربرداری رزونانس مغناطیسی مغز، ستون فقرات و مفاصل'],
            'ct-scan' => ['name' => 'سی‌تی‌اسکن', 'description' => 'سی‌تی‌اسکن مغز، ریه، شکم و لگن و سینوس'],
            'ultrasound' => ['name' => 'سونوگرافی', 'description' => 'سونوگرافی شکم و لگن، تیروئید، بارداری و داپلر رنگی'],
            'xray' => ['name' => 'رادیوگرافی', 'description' => 'رادیوگرافی دیجیتال قفسه سینه و مفاصل'],
            'mammography' => ['name' => 'ماموگرافی', 'description' => 'ماموگرافی دیجیتال برای غربالگری و تشخیص بیماری‌های سینه'],
            'bone-density' => ['name' => 'سنجش تراکم استخوان', 'description' => 'سنجش تراکم استخوان (DEXA) ستون فقرات و گردن فمور'],
            'dental-imaging' => ['name' => 'تصویربرداری دندانپزشکی', 'description' => 'پانوراما (OPG) و سی‌بی‌سی‌تی (CBCT) فک و دندان'],
        ];

        foreach ($categories as $slug => $data) {
            $category = ServiceCategory::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'is_active' => true,
                ]
            );

            $this->categories[$slug] = $category;
        }

        $services = [
            [
                'code' => 'MRI-BRAIN',
                'category' => 'mri',
                'name' => 'ام‌آر‌آی مغز بدون تزریق',
                'description' => 'تصویربرداری دقیق از بافت مغز بدون ماده حاجب — مدت ۲۰ دقیقه',
                'prep' => $this->lines(
                    'لطفاً ۱۵ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.',
                    'لباس بدون فلز بپوشید؛ جواهرات، ساعت، گیره مو و کارت بانکی را همراه نداشته باشید.',
                    'اگر سابقه جراحی مغز، گیره فلزی، پیس‌میکر یا کاشت حلزون دارید حتماً به تکنسین اطلاع دهید.',
                    'اگر باردار هستید یا احتمال بارداری دارید، قبل از ورود به اتاق MRI به پذیرش اطلاع دهید.',
                    'نیازی به ناشتا بودن نیست؛ داروهای جاری خود را طبق معمول مصرف کنید.'
                ),
                'duration' => 20,
                'price' => 28000000,
                'deposit' => 5500000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'MRI-BRAIN-C',
                'category' => 'mri',
                'name' => 'ام‌آر‌آی مغز با تزریق',
                'description' => 'تصویربرداری مغز با ماده حاجب گادولینیوم — مدت ۳۵ دقیقه (نیازمند آزمایش کراتینین)',
                'prep' => $this->lines(
                    'لطفاً ۲۰ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.',
                    'نتیجه آزمایش کراتینین (حداکثر یک هفته اخیر) را همراه بیاورید.',
                    'اگر سابقه حساسیت به ماده حاجب، بیماری کلیوی یا مصرف متفورمین دارید حتماً اطلاع دهید.',
                    'لباس بدون فلز بپوشید و از همراه داشتن کارت بانکی و کلید فلزی خودداری کنید.',
                    'داروهای جاری خود را طبق معمول مصرف کنید؛ تا زمان جای‌گذاری کانول وریدی ناشتا نباشید.'
                ),
                'duration' => 35,
                'price' => 38000000,
                'deposit' => 7500000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'MRI-LSPINE',
                'category' => 'mri',
                'name' => 'ام‌آر‌آی ستون فقرات کمری',
                'description' => 'تصویربرداری از مهره‌های کمر و دیسک‌های بین‌مهره‌ای بدون تزریق — مدت ۲۵ دقیقه',
                'prep' => $this->lines(
                    'لطفاً ۱۵ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.',
                    'لباس بدون زیپ و دکمه فلزی بپوشید؛ کمربند و جواهرات را دربیاورید.',
                    'اگر سابقه جراحی ستون فقرات، پیچ و پلاک فلزی یا پیس‌میکر دارید به تکنسین اطلاع دهید.',
                    'اگر باردار هستید یا احتمال بارداری دارید به پذیرش اطلاع دهید.',
                    'نیازی به ناشتا بودن نیست.'
                ),
                'duration' => 25,
                'price' => 26000000,
                'deposit' => 5000000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'MRI-LSPINE-C',
                'category' => 'mri',
                'name' => 'ام‌آر‌آی کمر با تزریق',
                'description' => 'تصویربرداری ستون فقرات کمری با ماده حاجب — مدت ۴۵ دقیقه (نیازمند کراتینین)',
                'prep' => $this->lines(
                    'لطفاً ۲۰ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.',
                    'نتیجه آزمایش کراتینین (حداکثر یک هفته اخیر) را همراه بیاورید.',
                    'اگر بیماری کلیوی، حساسیت به گادولینیوم یا سابقه تشنج دارید اطلاع دهید.',
                    'لباس بدون فلز بپوشید و جواهرات را در خانه بگذارید.',
                    'داروهای خود را طبق معمول مصرف کنید و کانول وریدی در پذیرش چک شود.'
                ),
                'duration' => 45,
                'price' => 42000000,
                'deposit' => 8000000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'MRI-KNEE',
                'category' => 'mri',
                'name' => 'ام‌آر‌آی زانو',
                'description' => 'تصویربرداری از رباط‌ها، منیسک و غضروف زانو — مدت ۲۵ دقیقه',
                'prep' => $this->lines(
                    'لطفاً ۱۵ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.',
                    'لباس بدون فلز بپوشید؛ شلوار ورزشی یا لباس راحت مناسب است.',
                    'اگر سابقه جراحی زانو، پروتز یا پیچ فلزی دارید به تکنسین اطلاع دهید.',
                    'نسخه یا برگه ارجاع پزشک را همراه داشته باشید.',
                    'نیازی به ناشتا بودن نیست.'
                ),
                'duration' => 25,
                'price' => 24000000,
                'deposit' => 4500000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'MRI-SHOULDER',
                'category' => 'mri',
                'name' => 'ام‌آر‌آی شانه',
                'description' => 'تصویربرداری از تاندون روتاتور کاف و مفصل شانه — مدت ۳۰ دقیقه',
                'prep' => $this->lines(
                    'لطفاً ۱۵ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.',
                    'لباس بدون فلز بپوشید و از همراه داشتن ساعت مچی و دستبند خودداری کنید.',
                    'اگر سابقه جراحی شانه یا پروتز فلزی دارید به تکنسین اطلاع دهید.',
                    'اگر باردار هستید یا احتمال بارداری دارید به پذیرش اطلاع دهید.',
                    'نیازی به ناشتا بودن نیست.'
                ),
                'duration' => 30,
                'price' => 27500000,
                'deposit' => 5200000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'CT-BRAIN',
                'category' => 'ct-scan',
                'name' => 'سی‌تی‌اسکن مغز',
                'description' => 'سی‌تی‌اسکن بدون تزریق از مغز و جمجمه — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت در بخش سی‌تی حاضر باشید.',
                    'اگر باردار هستید یا احتمال بارداری دارید حتماً به تکنسین اطلاع دهید.',
                    'در صورت تزریق کنتراست، نتیجه آزمایش کراتینین همراه داشته باشید.',
                    'در طول اسکن سر را ثابت نگه دارید و حرکت نکنید.',
                    'نیازی به ناشتا بودن نیست.'
                ),
                'duration' => 10,
                'price' => 15000000,
                'deposit' => 2800000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'CT-LUNG',
                'category' => 'ct-scan',
                'name' => 'سی‌تی‌اسکن ریه (HRCT)',
                'description' => 'سی‌تی‌اسکن با رزولوشن بالا از ریه‌ها — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت در بخش سی‌تی حاضر باشید.',
                    'اگر آزمایش کراتینین دارید همراه بیاورید.',
                    'در صورت بارداری یا احتمال بارداری به پذیرش اطلاع دهید.',
                    'سیگار و دخانیات را حداقل ۲ ساعت قبل مصرف نکنید.',
                    'نسخه پزشک و شرح علائم تنفسی خود را همراه داشته باشید.'
                ),
                'duration' => 10,
                'price' => 18500000,
                'deposit' => 3400000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'CT-ABD-PELVIS',
                'category' => 'ct-scan',
                'name' => 'سی‌تی‌اسکن شکم و لگن',
                'description' => 'سی‌تی‌اسکن از حفره شکم و لگن با یا بدون تزریق — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت در بخش سی‌تی حاضر باشید.',
                    'برای تزریق کنتراست، نتیجه آزمایش کراتینین (حداکثر یک هفته اخیر) را همراه بیاورید.',
                    'در صورت حساسیت به ماده حاجب یا بیماری کلیوی به تکنسین اطلاع دهید.',
                    'در صورت نیاز به ناشتایی با پذیرش هماهنگ کنید.',
                    'لباس بدون زیپ و دکمه فلزی در ناحیه شکم بپوشید.'
                ),
                'duration' => 10,
                'price' => 21000000,
                'deposit' => 3900000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'CT-SINUS',
                'category' => 'ct-scan',
                'name' => 'سی‌تی‌اسکن سینوس',
                'description' => 'سی‌تی‌اسکن از سینوس‌های پارانازال — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت حاضر باشید.',
                    'برای کاهش احتقان بینی، داروهای خود را طبق نظر پزشک مصرف کنید.',
                    'اگر باردار هستید یا احتمال بارداری دارید به پذیرش اطلاع دهید.',
                    'در طول اسکن سر را ثابت نگه دارید.',
                    'نیازی به ناشتا بودن نیست.'
                ),
                'duration' => 10,
                'price' => 13000000,
                'deposit' => 2300000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 120,
            ],
            [
                'code' => 'US-ABD',
                'category' => 'ultrasound',
                'name' => 'سونوگرافی شکم و لگن',
                'description' => 'سونوگرافی کبد، کیسه صفرا، کلیه‌ها و مثانه — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'از ۶ ساعت قبل از نوبت ناشتا باشید (آب بدون گاز آزاد است).',
                    'قبل از مراجعه مثانه را خالی نکنید و مایعات کافی بنوشید.',
                    'داروهای جاری خود را با پزشک هماهنگ کنید.',
                    'نسخه پزشک و جواب آزمایش‌های اخیر را همراه داشته باشید.',
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت در بخش سونوگرافی حاضر باشید.'
                ),
                'duration' => 10,
                'price' => 9000000,
                'deposit' => 1800000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => false,
                'lead' => 30,
            ],
            [
                'code' => 'US-THYROID',
                'category' => 'ultrasound',
                'name' => 'سونوگرافی تیروئید و گردن',
                'description' => 'سونوگرافی تیروئید، بافت نرم گردن و غدد لنفاوی — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'نیازی به ناشتا بودن نیست.',
                    'پیراهن یا یقه باز بپوشید تا ناحیه گردن راحت معاینه شود.',
                    'اگر سابقه جراحی تیروئید یا مصرف داروی لووتیروکسین دارید اطلاع دهید.',
                    'جواب آزمایش TSH و آنتی‌بادی‌ها را در صورت وجود همراه بیاورید.',
                    'لطفاً ۱۰ دقیقه زودتر در بخش سونوگرافی حاضر باشید.'
                ),
                'duration' => 10,
                'price' => 6500000,
                'deposit' => 1350000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => false,
                'lead' => 30,
            ],
            [
                'code' => 'US-PREG',
                'category' => 'ultrasound',
                'name' => 'سونوگرافی بارداری',
                'description' => 'سونوگرافی رشد و سلامت جنین — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'برای سونوگرافی بارداری، مایعات کافی بنوشید و مثانه را خالی نکنید.',
                    'کارت بارداری و جواب سونوگرافی‌های قبلی را همراه داشته باشید.',
                    'تاریخ اولین روز آخرین قاعدگی خود را به پزشک سونوگرافی اعلام کنید.',
                    'لباس دو تکه یا راحت بپوشید.',
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت حاضر باشید.'
                ),
                'duration' => 10,
                'price' => 7500000,
                'deposit' => 1500000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => true,
                'lead' => 30,
            ],
            [
                'code' => 'US-DOPPLER',
                'category' => 'ultrasound',
                'name' => 'داپلر رنگی عروق',
                'description' => 'سونوگرافی داپلر از عروق گردن یا اندام‌ها — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'نیازی به ناشتا بودن نیست؛ در صورت درخواست پزشک ناشتایی را رعایت کنید.',
                    'سیگار را حداقل ۲ ساعت قبل از نوبت مصرف نکنید.',
                    'لباس راحت بپوشید تا ناحیه مورد بررسی در دسترس باشد.',
                    'داروهای رقیق‌کننده خون را طبق نظر پزشک مصرف کنید.',
                    'لطفاً ۱۰ دقیقه زودتر در بخش سونوگرافی حاضر باشید.'
                ),
                'duration' => 10,
                'price' => 14000000,
                'deposit' => 2700000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => false,
                'lead' => 30,
            ],
            [
                'code' => 'XR-CHEST',
                'category' => 'xray',
                'name' => 'رادیوگرافی قفسه سینه',
                'description' => 'رادیوگرافی دیجیتال قفسه سینه در دو نمای استاندارد — مدت ۲۰ دقیقه',
                'prep' => $this->lines(
                    'لباس بدون دکمه یا زیپ فلزی بپوشید؛ گردنبند و مدال را دربیاورید.',
                    'در صورت بارداری یا احتمال بارداری به تکنسین اطلاع دهید.',
                    'نسخه پزشک را همراه داشته باشید.',
                    'در طول تصویربرداری نفس را حبس کنید تا تصویر واضح ثبت شود.',
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت حاضر باشید.'
                ),
                'duration' => 20,
                'price' => 4500000,
                'deposit' => 900000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => false,
                'lead' => 30,
            ],
            [
                'code' => 'XR-JOINTS',
                'category' => 'xray',
                'name' => 'رادیوگرافی مفاصل (زانو یا شانه)',
                'description' => 'رادیوگرافی دیجیتال از مفصل در دو نما — مدت ۲۰ دقیقه',
                'prep' => $this->lines(
                    'لباس راحت بپوشید؛ زیورآلات و فلزات ناضیه مورد بررسی را دربیاورید.',
                    'در صورت بارداری یا احتمال بارداری به تکنسین اطلاع دهید.',
                    'نسخه پزشک و شرح علائم را همراه داشته باشید.',
                    'در طول تصویربرداری عضو را ثابت نگه دارید.',
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت حاضر باشید.'
                ),
                'duration' => 20,
                'price' => 5500000,
                'deposit' => 1100000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => false,
                'lead' => 30,
            ],
            [
                'code' => 'MAMMO-BILAT',
                'category' => 'mammography',
                'name' => 'ماموگرافی دوطرفه',
                'description' => 'ماموگرافی دیجیتال از هر دو سینه — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'بهتر است ماموگرافی بین روز هفتم تا دهم سیکل قاعدگی انجام شود.',
                    'از دئودورانت، تالک و کرم در ناحیه زیر بغل و سینه استفاده نکنید.',
                    'لباس دو تکه بپوشید و زیورآلات گردن را دربیاورید.',
                    'جواب ماموگرافی یا سونوگرافی‌های قبلی را همراه داشته باشید.',
                    'لطفاً ۱۰ دقیقه زودتر در بخش ماموگرافی حاضر باشید.'
                ),
                'duration' => 10,
                'price' => 12000000,
                'deposit' => 2400000,
                'online_discount_percent' => 15,
                'requires_referral' => true,
                'requires_extra_info_form' => false,
                'lead' => 30,
            ],
            [
                'code' => 'DEXA-SPINE-FEMUR',
                'category' => 'bone-density',
                'name' => 'سنجش تراکم استخوان (DEXA)',
                'description' => 'سنجش تراکم استخوان ستون فقرات و گردن فمور — مدت ۲۰ دقیقه',
                'prep' => $this->lines(
                    'از ۲۴ ساعت قبل مکمل کلسیم مصرف نکنید.',
                    'لباس بدون زیپ، دکمه فلزی و اشیای فلزی بپوشید.',
                    'در صورت بارداری یا احتمال بارداری به تکنسین اطلاع دهید.',
                    'جواب آزمایش‌های کلسیم و ویتامین D در صورت وجود همراه داشته باشید.',
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت حاضر باشید.'
                ),
                'duration' => 20,
                'price' => 11000000,
                'deposit' => 2000000,
                'online_discount_percent' => null,
                'requires_referral' => true,
                'requires_extra_info_form' => false,
                'lead' => 30,
            ],
            [
                'code' => 'DENT-OPG',
                'category' => 'dental-imaging',
                'name' => 'پانوراما فک و دندان (OPG)',
                'description' => 'رادیوگرافی پانورامیک از فک بالا و پایین و همه دندان‌ها — مدت ۱۰ دقیقه',
                'prep' => $this->lines(
                    'در زمان تصویربرداری دندان‌ها را روی هم قرار دهید و لب‌ها را جمع کنید.',
                    'اگر باردار هستید یا احتمال بارداری دارید به تکنسین اطلاع دهید.',
                    'در صورت امکان، تصویربرداری را در روزی که مراجعه دندانپزشکی دارید هماهنگ کنید.',
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت حاضر باشید.',
                    'لباس بدون زیورآلات و وسایل فلزی در ناحیه سر بپوشید.'
                ),
                'duration' => 10,
                'price' => 6000000,
                'deposit' => 1250000,
                'online_discount_percent' => null,
                'requires_referral' => false,
                'requires_extra_info_form' => false,
                'lead' => 0,
            ],
            [
                'code' => 'DENT-CBCT',
                'category' => 'dental-imaging',
                'name' => 'سی‌بی‌سی‌تی دندان (CBCT)',
                'description' => 'سی‌تی‌اسکن سه‌بعدی فک و دندان برای ایمپلنت و جراحی — مدت ۱۵ دقیقه',
                'prep' => $this->lines(
                    'نتیجه پانوراما یا رادیوگرافی قبلی خود را در صورت وجود همراه بیاورید.',
                    'اگر باردار هستید یا احتمال بارداری دارید به تکنسین اطلاع دهید.',
                    'لباس بدون زیورآلات و وسایل فلزی در ناحیه سر بپوشید.',
                    'در طول اسکن حرکت نکنید و چانه را روی تکیه‌گاه ثابت نگه دارید.',
                    'لطفاً ۱۰ دقیقه زودتر از ساعت نوبت حاضر باشید.'
                ),
                'duration' => 15,
                'price' => 8500000,
                'deposit' => 1750000,
                'online_discount_percent' => null,
                'requires_referral' => false,
                'requires_extra_info_form' => false,
                'lead' => 30,
            ],
        ];

        foreach ($services as $definition) {
            $category = $this->categories[$definition['category']] ?? null;

            $service = Service::query()->updateOrCreate(
                ['code' => $definition['code']],
                [
                    'service_category_id' => $category?->id,
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'prep_instructions' => $definition['prep'],
                    'duration_minutes' => $definition['duration'],
                    'buffer_before_minutes' => 0,
                    'buffer_after_minutes' => 0,
                    'capacity_per_slot' => 1,
                    'price' => $definition['price'],
                    'deposit_amount' => $definition['deposit'],
                    'online_discount_percent' => $definition['online_discount_percent'],
                    'requires_phone_call' => true,
                    'requires_extra_info_form' => $definition['requires_extra_info_form'],
                    'requires_referral' => $definition['requires_referral'],
                    'online_booking_enabled' => true,
                    'booking_lead_time_minutes' => $definition['lead'],
                    'cancellation_deadline_hours' => null,
                    'is_active' => true,
                ]
            );

            $this->services[$definition['code']] = $service;
            $this->serviceCategoryByCode[$definition['code']] = $definition['category'];
            $this->serviceDurationByCode[$definition['code']] = $definition['duration'];
        }
    }

    // ---------------------------------------------------------------------
    // Devices
    // ---------------------------------------------------------------------

    private function seedDevices(): void
    {
        $devices = [
            [
                'key' => 'DEV-DR-MRI1',
                'branch' => 'TABAN-DARYA',
                'name' => 'ام‌آر‌آی ۱.۵ تسلا زیمنس MAGNETOM Avanto',
                'type' => 'mri',
                'manufacturer' => 'Siemens',
                'model' => 'MAGNETOM Avanto',
                'serial' => 'SN-TBN-MRI-D01',
                'commissioned' => '2019-05-12',
                'notes' => 'دستگاه اصلی ام‌آر‌آی شعبه جاده دریا — ۱.۵ تسلا با فن‌آوری TIM',
            ],
            [
                'key' => 'DEV-DR-CT1',
                'branch' => 'TABAN-DARYA',
                'name' => 'سی‌تی‌اسکن ۱۶ اسلایس زیمنس SOMATOM Perspective',
                'type' => 'ct',
                'manufacturer' => 'Siemens',
                'model' => 'SOMATOM Perspective',
                'serial' => 'SN-TBN-CT-D01',
                'commissioned' => '2018-09-03',
                'notes' => 'دستگاه سی‌تی شماره ۱ شعبه جاده دریا',
            ],
            [
                'key' => 'DEV-DR-CT2',
                'branch' => 'TABAN-DARYA',
                'name' => 'سی‌تی‌اسکن ۶۴ اسلایس GE Revolution EVO',
                'type' => 'ct',
                'manufacturer' => 'GE Healthcare',
                'model' => 'Revolution EVO',
                'serial' => 'SN-TBN-CT-D02',
                'commissioned' => '2022-04-18',
                'notes' => 'دستگاه سی‌تی شماره ۲ شعبه جاده دریا — مناسب مطالعات عروقی و ریه',
            ],
            [
                'key' => 'DEV-DR-US1',
                'branch' => 'TABAN-DARYA',
                'name' => 'سونوگرافی GE Voluson S8',
                'type' => 'ultrasound',
                'manufacturer' => 'GE Healthcare',
                'model' => 'Voluson S8',
                'serial' => 'SN-TBN-US-D01',
                'commissioned' => '2020-06-25',
                'notes' => 'سونوگرافی عمومی، بارداری و داپلر — شعبه جاده دریا',
            ],
            [
                'key' => 'DEV-DR-XR1',
                'branch' => 'TABAN-DARYA',
                'name' => 'رادیولوژی دیجیتال سامسونگ GC85',
                'type' => 'xray',
                'manufacturer' => 'Samsung',
                'model' => 'GC85',
                'serial' => 'SN-TBN-XR-D01',
                'commissioned' => '2018-02-10',
                'notes' => 'رادیولوژی دیجیتال قفسه سینه و مفاصل — شعبه جاده دریا',
            ],
            [
                'key' => 'DEV-DR-MAM1',
                'branch' => 'TABAN-DARYA',
                'name' => 'ماموگرافی دیجیتال Hologic Selenia Dimensions',
                'type' => 'mammography',
                'manufacturer' => 'Hologic',
                'model' => 'Selenia Dimensions',
                'serial' => 'SN-TBN-MM-D01',
                'commissioned' => '2020-11-08',
                'notes' => 'ماموگرافی دیجیتال دوطرفه — شعبه جاده دریا',
            ],
            [
                'key' => 'DEV-AM-MRI1',
                'branch' => 'TABAN-AMIR',
                'name' => 'ام‌آر‌آی ۳ تسلا زیمنس MAGNETOM Prisma',
                'type' => 'mri',
                'manufacturer' => 'Siemens',
                'model' => 'MAGNETOM Prisma',
                'serial' => 'SN-TBN-MRI-A01',
                'commissioned' => '2023-01-20',
                'notes' => 'دستگاه پیشرفته ۳ تسلا — شعبه امیرمازندرانی',
            ],
            [
                'key' => 'DEV-AM-CT1',
                'branch' => 'TABAN-AMIR',
                'name' => 'سی‌تی‌اسکن ۱۶ اسلایس فیلیپس Ingenuity',
                'type' => 'ct',
                'manufacturer' => 'Philips',
                'model' => 'Ingenuity CT',
                'serial' => 'SN-TBN-CT-A01',
                'commissioned' => '2021-08-14',
                'notes' => 'دستگاه سی‌تی شعبه امیرمازندرانی — شیفت شبانه و جمعه فعال',
            ],
            [
                'key' => 'DEV-AM-US1',
                'branch' => 'TABAN-AMIR',
                'name' => 'سونوگرافی مایندری Resona 7',
                'type' => 'ultrasound',
                'manufacturer' => 'Mindray',
                'model' => 'Resona 7',
                'serial' => 'SN-TBN-US-A01',
                'commissioned' => '2022-09-30',
                'notes' => 'سونوگرافی عمومی و داپلر — شعبه امیرمازندرانی',
            ],
            [
                'key' => 'DEV-AM-BMD1',
                'branch' => 'TABAN-AMIR',
                'name' => 'سنجش تراکم استخوان Hologic Horizon DXA',
                'type' => 'other',
                'manufacturer' => 'Hologic',
                'model' => 'Horizon DXA',
                'serial' => 'SN-TBN-DX-A01',
                'commissioned' => '2021-03-11',
                'notes' => 'سنجش تراکم استخوان (DEXA) — شعبه امیرمازندرانی',
            ],
            [
                'key' => 'DEV-AM-DENT1',
                'branch' => 'TABAN-AMIR',
                'name' => 'پانوراما و CBCT دندانپزشکی Vatech PaX-i3D',
                'type' => 'other',
                'manufacturer' => 'Vatech',
                'model' => 'PaX-i3D Green',
                'serial' => 'SN-TBN-DN-A01',
                'commissioned' => '2023-06-06',
                'notes' => 'OPG و CBCT دندانپزشکی — شعبه امیرمازندرانی',
            ],
        ];

        foreach ($devices as $row) {
            $branch = $this->branches[$row['branch']] ?? null;

            if ($branch === null) {
                throw new RuntimeException('شعبه دستگاه ' . $row['key'] . ' پیدا نشد.');
            }

            $device = Device::query()->updateOrCreate(
                ['code' => $row['key']],
                [
                    'clinic_branch_id' => $branch->id,
                    'name' => $row['name'],
                    'type' => $row['type'],
                    'manufacturer' => $row['manufacturer'],
                    'model' => $row['model'],
                    'serial_number' => $row['serial'],
                    'capacity_per_slot' => 1,
                    'commissioned_at' => $row['commissioned'],
                    'is_active' => true,
                    'notes' => $row['notes'],
                ]
            );

            $this->devices[$row['key']] = $device;
            $this->deviceInfo[$row['key']] = [
                'device_id' => (int) $device->id,
                'branch_id' => (int) $branch->id,
            ];

            // Keep the DATE column plain (MySQL strict mode rejects "Y-m-d 00:00:00" on DATE).
            DB::table('devices')->where('id', $device->id)->update([
                'commissioned_at' => $row['commissioned'],
            ]);
        }
    }

    private function seedServiceDevices(): void
    {
        $map = [
            'mri' => ['DEV-DR-MRI1', 'DEV-AM-MRI1'],
            'ct' => ['DEV-DR-CT1', 'DEV-DR-CT2', 'DEV-AM-CT1'],
            'us' => ['DEV-DR-US1', 'DEV-AM-US1'],
            'xr' => ['DEV-DR-XR1'],
            'mammo' => ['DEV-DR-MAM1'],
            'dexa' => ['DEV-AM-BMD1'],
            'dental' => ['DEV-AM-DENT1'],
        ];

        $links = [];

        foreach ($this->services as $code => $service) {
            $category = $this->serviceCategoryByCode[$code] ?? '';

            if ($category === 'mri') {
                $deviceKeys = $map['mri'];
            } elseif ($category === 'ct-scan') {
                $deviceKeys = $map['ct'];
            } elseif ($category === 'ultrasound') {
                $deviceKeys = $map['us'];
            } elseif ($category === 'xray') {
                $deviceKeys = $map['xr'];
            } elseif ($category === 'mammography') {
                $deviceKeys = $map['mammo'];
            } elseif ($category === 'bone-density') {
                $deviceKeys = $map['dexa'];
            } elseif ($category === 'dental-imaging') {
                $deviceKeys = $map['dental'];
            } else {
                $deviceKeys = [];
            }

            $links[$code] = $deviceKeys;
            $this->serviceDevices[$code] = $deviceKeys;

            foreach ($deviceKeys as $position => $deviceKey) {
                $device = $this->devices[$deviceKey] ?? null;
                if ($device === null) {
                    continue;
                }

                DB::table('service_device')->updateOrInsert(
                    [
                        'service_id' => $service->id,
                        'device_id' => $device->id,
                    ],
                    [
                        'capacity_override' => null,
                        'is_default' => $position === 0,
                    ]
                );
            }
        }
    }

    // ---------------------------------------------------------------------
    // Staff & doctors
    // ---------------------------------------------------------------------

    private function seedStaffAndDoctors(): void
    {
        $roleIds = Role::query()->pluck('id', 'name');

        $nonDoctors = [
            [
                'key' => 'admin',
                'name' => 'سعید رستمی',
                'email' => 'admin@tabanclinic.ir',
                'phone' => '09111000001',
                'roles' => ['admin'],
                'last_login' => $this->now->copy()->subHours(2),
            ],
            [
                'key' => 'manager',
                'name' => 'فاطمه کاظمی',
                'email' => 'manager@tabanclinic.ir',
                'phone' => '09111000002',
                'roles' => ['clinic_manager'],
                'last_login' => $this->now->copy()->subHours(5),
            ],
            [
                'key' => 'reception1',
                'name' => 'نرگس محمدی',
                'email' => 'reception1@tabanclinic.ir',
                'phone' => '09111000003',
                'roles' => ['receptionist'],
                'last_login' => $this->now->copy()->subMinutes(35),
            ],
            [
                'key' => 'reception2',
                'name' => 'شبنم طاهری',
                'email' => 'reception2@tabanclinic.ir',
                'phone' => '09111000004',
                'roles' => ['receptionist'],
                'last_login' => $this->now->copy()->subDays(1)->subHours(3),
            ],
            [
                'key' => 'tech1',
                'name' => 'کامران نوری',
                'email' => 'tech1@tabanclinic.ir',
                'phone' => '09111000005',
                'roles' => ['technician'],
                'last_login' => $this->now->copy()->subHours(9),
            ],
            [
                'key' => 'tech2',
                'name' => 'مجید حسینی',
                'email' => 'tech2@tabanclinic.ir',
                'phone' => '09111000006',
                'roles' => ['technician'],
                'last_login' => $this->now->copy()->subDays(2)->subHours(2),
            ],
            [
                'key' => 'finance',
                'name' => 'مریم شریفی',
                'email' => 'finance@tabanclinic.ir',
                'phone' => '09111000007',
                'roles' => ['accountant'],
                'last_login' => $this->now->copy()->subHours(3),
            ],
            [
                'key' => 'content',
                'name' => 'الهام موسوی',
                'email' => 'content@tabanclinic.ir',
                'phone' => '09111000008',
                'roles' => ['content_editor'],
                'last_login' => $this->now->copy()->subDays(3),
            ],
        ];

        $doctors = [
            [
                'key' => 'doc_mri',
                'name' => 'دکتر مهدی رضایی',
                'email' => 'dr.rezaei@tabanclinic.ir',
                'phone' => '09111000009',
                'council' => '148234',
                'specialty' => 'رادیولوژی — تصویربرداری ام‌آر‌آی',
                'degree' => 'فوق تخصص رادیولوژی',
                'bio' => 'فوق تخصص رادیولوژی با تمرکز بر تصویربرداری مغز، ستون فقرات و ام‌آر‌آی با تزریق؛ همکار تمام‌وقت شعبه جاده دریا.',
                'bookable' => true,
                'last_login' => $this->now->copy()->subHours(6),
            ],
            [
                'key' => 'doc_ct',
                'name' => 'دکتر سحر کاظمی',
                'email' => 'dr.kazemi@tabanclinic.ir',
                'phone' => '09111000010',
                'council' => '152908',
                'specialty' => 'رادیولوژی — سی‌تی‌اسکن و ماموگرافی',
                'degree' => 'متخصص رادیولوژی',
                'bio' => 'متخصص رادیولوژی با تجربه در سی‌تی‌اسکن ریه، شکم و لگن و ماموگرافی دیجیتال.',
                'bookable' => true,
                'last_login' => $this->now->copy()->subDays(1),
            ],
            [
                'key' => 'doc_msk',
                'name' => 'دکتر علیرضا طاهری',
                'email' => 'dr.taheri@tabanclinic.ir',
                'phone' => '09111000011',
                'council' => '139877',
                'specialty' => 'رادیولوژی — اسکلتی عضلانی',
                'degree' => 'فلوشیپ ام‌آر‌آی اسکلتی عضلانی',
                'bio' => 'فلوشیپ ام‌آر‌آی اسکلتی عضلانی؛ مدرس دوره‌های تصویربرداری زانو و شانه.',
                'bookable' => true,
                'last_login' => $this->now->copy()->subDays(2),
            ],
            [
                'key' => 'doc_us',
                'name' => 'دکتر مریم نوری',
                'email' => 'dr.nouri@tabanclinic.ir',
                'phone' => '09111000012',
                'council' => '156441',
                'specialty' => 'رادیولوژی و سونوگرافی',
                'degree' => 'متخصص رادیولوژی',
                'bio' => 'متخصص رادیولوژی با گرایش سونوگرافی تیروئید، شکم و داپلر عروق.',
                'bookable' => true,
                'last_login' => $this->now->copy()->subHours(20),
            ],
            [
                'key' => 'doc_neuro',
                'name' => 'دکتر حسین مرادی',
                'email' => 'dr.moradi@tabanclinic.ir',
                'phone' => '09111000013',
                'council' => '121553',
                'specialty' => 'مغز و اعصاب',
                'degree' => 'متخصص مغز و اعصاب',
                'bio' => 'متخصص مغز و اعصاب؛ همکار مشاور بخش تصویربرداری برای تفسیر ام‌آر‌آی و سی‌تی‌اسکن مغز.',
                'bookable' => true,
                'last_login' => $this->now->copy()->subDays(4),
            ],
            [
                'key' => 'doc_ob',
                'name' => 'دکتر فرزانه شریفی',
                'email' => 'dr.sharifi@tabanclinic.ir',
                'phone' => '09111000014',
                'council' => '134982',
                'specialty' => 'زنان و زایمان',
                'degree' => 'متخصص زنان و زایمان',
                'bio' => 'متخصص زنان و زایمان با تجربه در سونوگرافی بارداری و سلامت جنین.',
                'bookable' => true,
                'last_login' => $this->now->copy()->subDays(1)->subHours(4),
            ],
            [
                'key' => 'doc_ortho',
                'name' => 'دکتر امیرحسین قاسمی',
                'email' => 'dr.ghasemi@tabanclinic.ir',
                'phone' => '09111000015',
                'council' => '128760',
                'specialty' => 'ارتوپدی',
                'degree' => 'متخصص ارتوپدی',
                'bio' => 'متخصص ارتوپدی؛ همکار مشاور بخش تصویربرداری مفاصل و ستون فقرات.',
                'bookable' => true,
                'last_login' => null,
            ],
            [
                'key' => 'doc_inactive',
                'name' => 'دکتر بهرام سلطانی',
                'email' => 'dr.soltani@tabanclinic.ir',
                'phone' => '09111000016',
                'council' => '143209',
                'specialty' => 'رادیولوژی',
                'degree' => 'متخصص رادیولوژی',
                'bio' => 'متخصص رادیولوژی (در حال حاضر رزرو آنلاین برای ایشان غیرفعال است).',
                'bookable' => false,
                'last_login' => null,
            ],
        ];

        $upsertStaff = function (array $row) use ($roleIds): StaffUser {
            /** @var StaffUser $staff */
            $staff = StaffUser::query()->updateOrCreate(
                ['phone' => $row['phone']],
                [
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'phone_verified_at' => $this->now->copy()->subDays(45),
                    'password' => self::DEMO_PASSWORD, // hashed once by the StaffUser "hashed" cast
                    'is_active' => true,
                    'last_login_at' => $row['last_login'] ?? null,
                ]
            );

            $ids = [];

            foreach ($row['roles'] as $roleName) {
                if (isset($roleIds[$roleName])) {
                    $ids[] = (int) $roleIds[$roleName];
                }
            }

            if ($ids !== []) {
                $staff->roles()->syncWithoutDetaching($ids);
            }

            return $staff;
        };

        foreach ($nonDoctors as $row) {
            $this->staff[$row['key']] = $upsertStaff($row);
        }

        foreach ($doctors as $row) {
            $staff = $upsertStaff([
                'name' => $row['name'],
                'email' => $row['email'],
                'phone' => $row['phone'],
                'roles' => ['doctor'],
                'last_login' => $row['last_login'],
            ]);

            $this->staff[$row['key']] = $staff;
            $this->doctorKeyByStaff[$row['key']] = $row['key'];

            /** @var DoctorProfile $profile */
            $profile = DoctorProfile::query()->updateOrCreate(
                ['staff_user_id' => $staff->id],
                [
                    'medical_council_code' => $row['council'],
                    'specialty' => $row['specialty'],
                    'degree' => $row['degree'],
                    'bio' => $row['bio'],
                    'is_bookable' => $row['bookable'],
                ]
            );

            $this->doctorProfiles[$row['key']] = $profile;
        }
    }

    // ---------------------------------------------------------------------
    // Working hours & schedule exceptions
    // ---------------------------------------------------------------------

    private function addWorkingHour(
        string $branchCode,
        int $weekday,
        string $start,
        string $end,
        ?string $serviceCode = null,
        ?string $deviceKey = null,
        ?string $doctorKey = null
    ): void {
        $branchId = (int) $this->branches[$branchCode]->id;
        $serviceId = $serviceCode !== null ? (int) ($this->services[$serviceCode]->id ?? 0) : null;
        $deviceId = $deviceKey !== null ? (int) ($this->devices[$deviceKey]->id ?? 0) : null;
        $doctorProfileId = $doctorKey !== null ? (int) ($this->doctorProfiles[$doctorKey]->id ?? 0) : null;

        $this->workingHours[] = [
            'clinic_branch_id' => $branchId,
            'service_id' => $serviceId,
            'device_id' => $deviceId,
            'doctor_profile_id' => $doctorProfileId,
            'weekday' => $weekday,
            'starts_at' => $start,
            'ends_at' => $end,
            'is_active' => true,
        ];

        $now = $this->now;

        DB::table('working_hours')->updateOrInsert(
            [
                'clinic_branch_id' => $branchId,
                'service_id' => $serviceId,
                'device_id' => $deviceId,
                'doctor_profile_id' => $doctorProfileId,
                'weekday' => $weekday,
                'starts_at' => $start . ':00',
                'ends_at' => $end . ':00',
            ],
            [
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
    }

    private function seedWorkingHours(): void
    {
        // Clean up the legacy SampleBookingSeeder 24h rows so they don't
        // produce midnight slots alongside the real clinic hours.
        DB::table('working_hours')
            ->whereNull('service_id')
            ->whereNull('device_id')
            ->whereNull('doctor_profile_id')
            ->where('starts_at', '00:00:00')
            ->where('ends_at', '23:59:00')
            ->update(['is_active' => false, 'updated_at' => $this->now]);

        // Remember to align ranges with what we insert.
        $this->workingHours = [];

        // TABAN-DARYA (جاده دریا): Saturday..Wednesday 09:00–21:00, Thursday 09:00–16:00 (Friday closed)
        foreach ([6, 0, 1, 2, 3] as $weekday) {
            $this->addWorkingHour('TABAN-DARYA', $weekday, '09:00', '21:00');
        }
        $this->addWorkingHour('TABAN-DARYA', 4, '09:00', '16:00');

        // TABAN-AMIR (امیرمازندرانی): every day 08:00–22:00 (including Friday — clinic website says 24h)
        foreach ([0, 1, 2, 3, 4, 5, 6] as $weekday) {
            $this->addWorkingHour('TABAN-AMIR', $weekday, '08:00', '22:00');
        }

        // Service-specific rows (SlotAvailability::rangesFor prefers these over branch rows).
        foreach ([6, 1, 3] as $weekday) {
            $this->addWorkingHour('TABAN-DARYA', $weekday, '09:00', '14:00', 'MRI-BRAIN-C');
        }
        foreach ([6, 0, 1, 2, 3] as $weekday) {
            $this->addWorkingHour('TABAN-AMIR', $weekday, '16:00', '21:00', 'CT-LUNG');
        }

        // Device-specific rows (subset of branch hours — safe for the slot engine).
        foreach ([6, 0, 2] as $weekday) {
            $this->addWorkingHour('TABAN-DARYA', $weekday, '09:00', '18:00', null, 'DEV-DR-MRI1');
        }
        foreach ([6, 1, 3] as $weekday) {
            $this->addWorkingHour('TABAN-DARYA', $weekday, '09:00', '15:00', null, 'DEV-DR-CT1');
        }
        foreach ([6, 2, 4] as $weekday) {
            $this->addWorkingHour('TABAN-AMIR', $weekday, '10:00', '20:00', null, 'DEV-AM-MRI1');
        }

        // Doctor-specific rows (subset of branch hours).
        foreach ([6, 1, 3] as $weekday) {
            $this->addWorkingHour('TABAN-DARYA', $weekday, '10:00', '14:00', null, null, 'doc_mri');
        }
        foreach ([0, 2] as $weekday) {
            $this->addWorkingHour('TABAN-DARYA', $weekday, '15:00', '19:00', null, null, 'doc_ct');
        }
        foreach ([0, 2, 4] as $weekday) {
            $this->addWorkingHour('TABAN-AMIR', $weekday, '09:00', '13:00', null, null, 'doc_us');
        }
        foreach ([6, 3] as $weekday) {
            $this->addWorkingHour('TABAN-AMIR', $weekday, '09:00', '14:00', null, null, 'doc_ob');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function addException(
        Carbon $date,
        string $type,
        string $reason,
        ?string $branchCode = null,
        ?string $start = null,
        ?string $end = null,
        ?string $serviceCode = null,
        ?string $deviceKey = null,
        ?string $doctorKey = null
    ): array {
        $clinicBranchId = $branchCode !== null ? (int) $this->branches[$branchCode]->id : null;
        $serviceId = $serviceCode !== null ? (int) $this->services[$serviceCode]->id : null;
        $deviceId = $deviceKey !== null ? (int) $this->devices[$deviceKey]->id : null;
        $doctorProfileId = $doctorKey !== null ? (int) $this->doctorProfiles[$doctorKey]->id : null;

        $row = [
            'clinic_branch_id' => $clinicBranchId,
            'service_id' => $serviceId,
            'device_id' => $deviceId,
            'doctor_profile_id' => $doctorProfileId,
            'exception_date' => $date->toDateString(),
            'starts_at' => $start !== null ? $start . ':00' : null,
            'ends_at' => $end !== null ? $end . ':00' : null,
            'type' => $type,
            'reason' => $reason,
        ];

        $this->exceptions[] = $row;

        DB::table('schedule_exceptions')->updateOrInsert(
            [
                'clinic_branch_id' => $clinicBranchId,
                'service_id' => $serviceId,
                'device_id' => $deviceId,
                'doctor_profile_id' => $doctorProfileId,
                'type' => $type,
                'reason' => $reason,
            ],
            [
                'exception_date' => $row['exception_date'],
                'starts_at' => $row['starts_at'],
                'ends_at' => $row['ends_at'],
                'created_at' => $this->now,
                'updated_at' => $this->now,
            ]
        );

        $id = (int) DB::table('schedule_exceptions')->where('reason', $reason)->value('id');
        $this->exceptionIds[$reason] = $id;

        $row['id'] = $id;

        return $row;
    }

    private function seedScheduleExceptions(): void
    {
        $this->exceptions = [];
        $this->exceptionIds = [];

        $today = $this->today->copy();
        $upcomingFriday = $today->dayOfWeek === Carbon::FRIDAY ? $today->copy() : $today->copy()->next(Carbon::FRIDAY);

        // 1) Past official holiday — Darya branch closed all day
        $this->addException($today->copy()->subDays(10), 'closed', 'تعطیلی رسمی کلینیک — شعبه جاده دریا (گذشته)', 'TABAN-DARYA');

        // 2) Upcoming official holiday — Darya branch closed all day
        $this->addException($today->copy()->addDays(5), 'closed', 'تعطیلی رسمی کلینیک — شعبه جاده دریا (پیش‌رو)', 'TABAN-DARYA');

        // 3) Planned MRI maintenance block (device)
        $this->addException(
            $today->copy()->addDays(2),
            'blocked',
            'سرویس دوره‌ای دستگاه ام‌آر‌آی — شعبه جاده دریا',
            'TABAN-DARYA',
            '09:00',
            '13:00',
            null,
            'DEV-DR-MRI1'
        );

        // 4) Past CT calibration block (device)
        $this->addException(
            $today->copy()->subDays(4),
            'blocked',
            'کالیبراسیون دستگاه سی‌تی‌اسکن — شعبه امیرمازندرانی',
            'TABAN-AMIR',
            '14:00',
            '18:00',
            null,
            'DEV-AM-CT1'
        );

        // 5) Friday special shift (extra hours) for Darya — also makes today
        //    (Friday) schedulable at Darya for the dashboard queue.
        $this->addException(
            $upcomingFriday,
            'extra_hours',
            'شیفت ویژه جمعه — شعبه جاده دریا',
            'TABAN-DARYA',
            '09:00',
            '20:00'
        );

        // 6) Doctor leave block (doctor)
        $this->addException(
            $today->copy()->addDays(8),
            'blocked',
            'مرخصی پزشک — دکتر مهدی رضایی',
            'TABAN-DARYA',
            '10:00',
            '13:00',
            null,
            null,
            'doc_mri'
        );
    }

    // ---------------------------------------------------------------------
    // Form templates & questions
    // ---------------------------------------------------------------------

    private function seedFormTemplates(): void
    {
        $templates = [
            'mri_screening' => [
                'service' => 'MRI-BRAIN',
                'category' => 'mri',
                'title' => 'فرم غربالگری پیش از ام‌آر‌آی',
                'questions' => [
                    ['key' => 'has_pacemaker', 'label' => 'آیا پیس‌میکر، دفیبریلاتور یا دستگاه الکترونیکی کاشته‌شده دارید؟', 'type' => 'boolean', 'options' => null, 'required' => true, 'sort' => 1],
                    ['key' => 'metal_implants', 'label' => 'کدام‌یک از موارد فلزی در بدن دارید؟', 'type' => 'multiselect', 'options' => ['پروتز مفصل', 'پیچ و پلاک فلزی', 'گیره فلزی مغزی', 'قطعه فلزی در چشم', 'هیچ‌کدام'], 'required' => true, 'sort' => 2],
                    ['key' => 'claustrophobia', 'label' => 'آیا از فضای بسته (تونل ام‌آر‌آی) می‌ترسید؟', 'type' => 'boolean', 'options' => null, 'required' => false, 'sort' => 3],
                    ['key' => 'pregnancy_status', 'label' => 'وضعیت بارداری', 'type' => 'select', 'options' => ['باردار نیستم', 'باردار هستم', 'احتمال بارداری'], 'required' => true, 'sort' => 4],
                    ['key' => 'last_creatinine_date', 'label' => 'تاریخ آخرین آزمایش کراتینین', 'type' => 'date', 'options' => null, 'required' => false, 'sort' => 5],
                    ['key' => 'additional_notes', 'label' => 'توضیحات تکمیلی (سابقه جراحی، داروها و ...)', 'type' => 'textarea', 'options' => null, 'required' => false, 'sort' => 6],
                ],
            ],
            'ct_contrast' => [
                'service' => 'CT-BRAIN',
                'category' => 'ct-scan',
                'title' => 'فرم حساسیت و آمادگی تزریق کنتراست سی‌تی',
                'questions' => [
                    ['key' => 'contrast_allergy', 'label' => 'آیا به ماده حاجب یددار حساسیت دارید؟', 'type' => 'boolean', 'options' => null, 'required' => true, 'sort' => 1],
                    ['key' => 'allergy_details', 'label' => 'جزئیات حساسیت یا واکنش قبلی به ماده حاجب', 'type' => 'textarea', 'options' => null, 'required' => false, 'sort' => 2],
                    ['key' => 'creatinine_value', 'label' => 'مقدار کراتینین خون (mg/dL)', 'type' => 'number', 'options' => null, 'required' => false, 'sort' => 3],
                    ['key' => 'kidney_disease', 'label' => 'سابقه بیماری کلیوی یا دیالیز دارید؟', 'type' => 'boolean', 'options' => null, 'required' => true, 'sort' => 4],
                    ['key' => 'diabetes_meds', 'label' => 'داروهای دیابت مصرفی', 'type' => 'select', 'options' => ['متفورمین', 'انسولین', 'هیچ‌کدام'], 'required' => false, 'sort' => 5],
                    ['key' => 'fasting_hours', 'label' => 'چند ساعت ناشتا بوده‌اید؟', 'type' => 'number', 'options' => null, 'required' => false, 'sort' => 6],
                ],
            ],
            'pregnancy_us' => [
                'service' => 'US-PREG',
                'category' => 'ultrasound',
                'title' => 'فرم بارداری و سونوگرافی',
                'questions' => [
                    ['key' => 'is_pregnant', 'label' => 'آیا باردار هستید؟', 'type' => 'boolean', 'options' => null, 'required' => true, 'sort' => 1],
                    ['key' => 'lmp_date', 'label' => 'تاریخ اولین روز آخرین قاعدگی', 'type' => 'date', 'options' => null, 'required' => true, 'sort' => 2],
                    ['key' => 'gestational_weeks', 'label' => 'هفته بارداری (تقریبی)', 'type' => 'number', 'options' => null, 'required' => false, 'sort' => 3],
                    ['key' => 'previous_complications', 'label' => 'سابقه عوارض بارداری قبلی', 'type' => 'multiselect', 'options' => ['سقط', 'زایمان زودرس', 'فشار خون بارداری', 'دیابت بارداری', 'هیچ‌کدام'], 'required' => false, 'sort' => 4],
                    ['key' => 'symptoms', 'label' => 'علائم فعلی یا توضیحات', 'type' => 'textarea', 'options' => null, 'required' => false, 'sort' => 5],
                ],
            ],
            'general_referral' => [
                'service' => 'XR-CHEST',
                'category' => null,
                'title' => 'فرم عمومی ارجاع و شرح حال',
                'questions' => [
                    ['key' => 'referring_doctor', 'label' => 'نام پزشک ارجاع‌کننده', 'type' => 'text', 'options' => null, 'required' => true, 'sort' => 1],
                    ['key' => 'referral_code', 'label' => 'کد رهگیری نسخه الکترونیک', 'type' => 'text', 'options' => null, 'required' => false, 'sort' => 2],
                    ['key' => 'chief_complaint', 'label' => 'شرح شکایت اصلی و علت مراجعه', 'type' => 'textarea', 'options' => null, 'required' => true, 'sort' => 3],
                    ['key' => 'symptoms_start_date', 'label' => 'تاریخ شروع علائم', 'type' => 'date', 'options' => null, 'required' => false, 'sort' => 4],
                    ['key' => 'pain_severity', 'label' => 'شدت درد', 'type' => 'select', 'options' => ['بدون درد', 'خفیف', 'متوسط', 'شدید'], 'required' => false, 'sort' => 5],
                    ['key' => 'prior_imaging', 'label' => 'آیا قبلاً تصویربرداری مشابه انجام داده‌اید؟', 'type' => 'boolean', 'options' => null, 'required' => false, 'sort' => 6],
                ],
            ],
        ];

        $this->formQuestions = [];
        $this->formTemplateIds = [];

        foreach ($templates as $templateKey => $definition) {
            $service = $this->services[$definition['service']] ?? null;

            if ($service === null) {
                throw new RuntimeException('خدمت فرم ' . $templateKey . ' پیدا نشد.');
            }

            $categoryId = $definition['category'] !== null
                ? ($this->categories[$definition['category']]->id ?? null)
                : null;

            /** @var FormTemplate $template */
            $template = FormTemplate::query()->updateOrCreate(
                [
                    'service_id' => $service->id,
                    'title' => $definition['title'],
                ],
                [
                    'service_category_id' => $categoryId,
                    'version' => 1,
                    'is_active' => true,
                ]
            );

            $this->formTemplateIds[$templateKey] = (int) $template->id;
            $this->formQuestions[$templateKey] = [];

            foreach ($definition['questions'] as $q) {
                /** @var FormQuestion $question */
                $question = FormQuestion::query()->updateOrCreate(
                    [
                        'form_template_id' => $template->id,
                        'key' => $q['key'],
                    ],
                    [
                        'label' => $q['label'],
                        'type' => $q['type'],
                        'options' => $q['options'],
                        'is_required' => $q['required'],
                        'sort_order' => $q['sort'],
                    ]
                );

                $this->formQuestions[$templateKey][$q['key']] = $question;
            }
        }
    }

    // ---------------------------------------------------------------------
    // Devices maintenance records
    // ---------------------------------------------------------------------

    private function seedDeviceMaintenance(): void
    {
        $records = [
            [
                'device' => 'DEV-DR-MRI1',
                'type' => 'preventive',
                'title' => 'سرویس دوره‌ای شش‌ماهه ام‌آر‌آی',
                'description' => 'بررسی سیستم خنک‌کننده، تعویض فیلترها و تست یکنواختی میدان مغناطیسی.',
                'starts' => $this->today->copy()->subDays(12)->setTime(9, 0),
                'ends' => $this->today->copy()->subDays(12)->setTime(13, 0),
                'cost' => 18500000,
                'vendor' => 'نمایندگی زیمنس سلامت پارس',
                'status' => 'completed',
                'by' => 'tech1',
            ],
            [
                'device' => 'DEV-DR-CT1',
                'type' => 'calibration',
                'title' => 'کالیبراسیون سالانه دوز و کیفیت تصویر CT',
                'description' => 'کالیبراسیون دوز تابشی و تست فانتوم کیفیت تصویر مطابق دستورالعمل مرکز.',
                'starts' => $this->today->copy()->subDays(4)->setTime(14, 0),
                'ends' => $this->today->copy()->subDays(4)->setTime(18, 0),
                'cost' => 12400000,
                'vendor' => 'مهندسی پزشکی آرین',
                'status' => 'completed',
                'by' => 'tech2',
            ],
            [
                'device' => 'DEV-AM-CT1',
                'type' => 'calibration',
                'title' => 'کالیبراسیون دستگاه سی‌تی — شعبه امیرمازندرانی',
                'description' => 'تست روزانه تیوب و کالیبراسیون آشکارساز پس از گزارش خطای گرم شدن.',
                'starts' => $this->today->copy()->subDays(4)->setTime(14, 0),
                'ends' => $this->today->copy()->subDays(4)->setTime(18, 0),
                'cost' => 9800000,
                'vendor' => 'فیلیپس ایران',
                'status' => 'completed',
                'by' => 'tech1',
            ],
            [
                'device' => 'DEV-DR-MAM1',
                'type' => 'inspection',
                'title' => 'بازرسی فصلی ماموگرافی و کنترل کیفیت DGQA',
                'description' => 'کنترل کیفیت تصویر، عملکرد کمپرس و آزمون دوز ورودی.',
                'starts' => $this->today->copy()->subDays(21)->setTime(10, 0),
                'ends' => $this->today->copy()->subDays(21)->setTime(12, 0),
                'cost' => 4500000,
                'vendor' => 'کارشناس فیزیک پزشکی تابان',
                'status' => 'completed',
                'by' => 'tech2',
            ],
            [
                'device' => 'DEV-DR-US1',
                'type' => 'preventive',
                'title' => 'سرویس و تمیزکاری پروب‌های سونوگرافی',
                'description' => 'بررسی سلامت پروب‌ها، کابل‌ها و ژل‌رسانی.',
                'starts' => $this->today->copy()->subDays(35)->setTime(8, 30),
                'ends' => $this->today->copy()->subDays(35)->setTime(10, 0),
                'cost' => 3200000,
                'vendor' => 'خدمات مهندسی پزشکی تابان',
                'status' => 'completed',
                'by' => 'tech1',
            ],
            [
                'device' => 'DEV-AM-MRI1',
                'type' => 'repair',
                'title' => 'تعمیر کویل زانوی ام‌آر‌آی ۳ تسلا',
                'description' => 'تعویض کانکتور معیوب کویل زانو و تست نویز تصویر.',
                'starts' => $this->today->copy()->subDays(8)->setTime(11, 0),
                'ends' => $this->today->copy()->subDays(8)->setTime(16, 30),
                'cost' => 26000000,
                'vendor' => 'نمایندگی زیمنس سلامت پارس',
                'status' => 'completed',
                'by' => 'tech1',
            ],
            [
                'device' => 'DEV-DR-XR1',
                'type' => 'inspection',
                'title' => 'بازرسی سالانه حفاظت اشعه رادیولوژی',
                'description' => 'کنترل نشت اشعه و سلامت حفاظ‌ها و چراغ نشانگر اتاق.',
                'starts' => $this->today->copy()->subDays(60)->setTime(9, 0),
                'ends' => $this->today->copy()->subDays(60)->setTime(11, 0),
                'cost' => 3800000,
                'vendor' => 'شرکت پرتو سلامت خزر',
                'status' => 'completed',
                'by' => 'tech2',
            ],
            [
                'device' => 'DEV-DR-MRI1',
                'type' => 'preventive',
                'title' => 'سرویس دوره‌ای ام‌آر‌آی — برنامه‌ریزی‌شده',
                'description' => 'سرویس دوره‌ای طبق قرارداد نگهداری؛ در این بازه نوبت‌دهی دستگاه مسدود است.',
                'starts' => $this->today->copy()->addDays(2)->setTime(9, 0),
                'ends' => $this->today->copy()->addDays(2)->setTime(13, 0),
                'cost' => 15000000,
                'vendor' => 'نمایندگی زیمنس سلامت پارس',
                'status' => 'planned',
                'by' => 'tech1',
            ],
            [
                'device' => 'DEV-AM-DENT1',
                'type' => 'inspection',
                'title' => 'بازرسی و تست کیفیت تصویر CBCT دندانپزشکی',
                'description' => 'تست فانتوم و بررسی نرم‌افزار بازسازی تصویر.',
                'starts' => $this->today->copy()->addDays(4)->setTime(10, 0),
                'ends' => $this->today->copy()->addDays(4)->setTime(12, 0),
                'cost' => 4200000,
                'vendor' => 'واتک ایران',
                'status' => 'planned',
                'by' => 'tech2',
            ],
            [
                'device' => 'DEV-DR-CT2',
                'type' => 'inspection',
                'title' => 'بررسی دمایی سیستم و تعویض فیلتر هوا — CT شماره ۲',
                'description' => 'بازرسی هفتگی روتین اتاق دستگاه.',
                'starts' => $this->today->copy()->addDays(6)->setTime(8, 0),
                'ends' => $this->today->copy()->addDays(6)->setTime(10, 0),
                'cost' => 2900000,
                'vendor' => 'مهندسی پزشکی آرین',
                'status' => 'planned',
                'by' => 'tech1',
            ],
            [
                'device' => 'DEV-DR-US1',
                'type' => 'calibration',
                'title' => 'کالیبراسیون پروب داپلر — در حال انجام',
                'description' => 'تنظیم فرکانس و حساسیت پروب داپلر عروق.',
                'starts' => $this->now->copy()->subHours(2),
                'ends' => $this->now->copy()->addHours(2),
                'cost' => 3500000,
                'vendor' => 'خدمات مهندسی پزشکی تابان',
                'status' => 'in_progress',
                'by' => 'tech2',
            ],
            [
                'device' => 'DEV-AM-BMD1',
                'type' => 'repair',
                'title' => 'تعمیر تخت دستگاه سنجش تراکم استخوان (لغو شد)',
                'description' => 'قطعه مورد نیاز در انبار موجود نبود و سرویس به زمان دیگری موکول شد.',
                'starts' => $this->today->copy()->addDays(9)->setTime(11, 0),
                'ends' => $this->today->copy()->addDays(9)->setTime(13, 0),
                'cost' => 7800000,
                'vendor' => 'هولوژیک ایران',
                'status' => 'cancelled',
                'by' => 'tech1',
            ],
        ];

        foreach ($records as $row) {
            $device = $this->devices[$row['device']] ?? null;

            if ($device === null) {
                continue;
            }

            $staff = $this->staff[$row['by']] ?? null;

            $record = DeviceMaintenanceRecord::query()->updateOrCreate(
                [
                    'device_id' => $device->id,
                    'title' => $row['title'],
                ],
                [
                    'created_by_staff_user_id' => $staff?->id,
                    'type' => $row['type'],
                    'description' => $row['description'],
                    'starts_at' => $row['starts'],
                    'ends_at' => $row['ends'],
                    'cost' => $row['cost'],
                    'vendor' => $row['vendor'],
                    'status' => $row['status'],
                ]
            );

            $created = $row['starts']->copy()->subDays(3);

            DB::table('device_maintenance_records')->where('id', $record->id)->update([
                'created_at' => $created,
                'updated_at' => $row['status'] === 'completed' ? $row['ends'] : $created,
            ]);
        }
    }

    // ---------------------------------------------------------------------
    // Discounts
    // ---------------------------------------------------------------------

    private function seedDiscounts(): void
    {
        /** @var Discount|null $online */
        $online = Discount::query()
            ->whereNull('code')
            ->where('applies_to', 'online_booking')
            ->where('name', 'تخفیف ۲۰ درصدی رزرو آنلاین')
            ->first();

        if ($online === null) {
            $online = Discount::query()->create([
                'name' => 'تخفیف ۲۰ درصدی رزرو آنلاین',
                'code' => null,
                'applies_to' => 'online_booking',
                'discount_type' => 'percentage',
                'value' => 20,
                'is_active' => true,
            ]);
        }

        $this->discounts['online'] = $online;

        $mriCategoryId = $this->categories['mri']->id ?? null;
        $usCategoryId = $this->categories['ultrasound']->id ?? null;

        $coded = [
            'nowruz10' => [
                'name' => 'کوپن تخفیف ۱۰ درصدی نوروز',
                'code' => 'NOWRUZ10',
                'applies_to' => 'coupon',
                'discount_type' => 'percentage',
                'value' => 10,
                'max_discount_amount' => 2000000,
                'min_order_amount' => 10000000,
                'service_category_id' => null,
                'service_id' => null,
                'usage_limit' => 200,
                'per_patient_limit' => 1,
                'starts_at' => $this->now->copy()->subDays(20),
                'ends_at' => $this->now->copy()->addDays(40),
                'is_active' => true,
            ],
            'gift500' => [
                'name' => 'کارت هدیه ۵۰۰ هزار تومانی',
                'code' => 'GIFT500',
                'applies_to' => 'coupon',
                'discount_type' => 'fixed',
                'value' => 5000000,
                'max_discount_amount' => null,
                'min_order_amount' => 15000000,
                'service_category_id' => null,
                'service_id' => null,
                'usage_limit' => 100,
                'per_patient_limit' => 1,
                'starts_at' => $this->now->copy()->subDays(10),
                'ends_at' => $this->now->copy()->addDays(60),
                'is_active' => true,
            ],
            'mri15' => [
                'name' => 'تخفیف ۱۵ درصدی خدمات ام‌آر‌آی',
                'code' => 'MRI15',
                'applies_to' => 'service',
                'discount_type' => 'percentage',
                'value' => 15,
                'max_discount_amount' => 4000000,
                'min_order_amount' => 15000000,
                'service_category_id' => $mriCategoryId,
                'service_id' => null,
                'usage_limit' => 150,
                'per_patient_limit' => 2,
                'starts_at' => $this->now->copy()->subDays(30),
                'ends_at' => $this->now->copy()->addDays(30),
                'is_active' => true,
            ],
            'winter20' => [
                'name' => 'کوپن منقضی‌شده زمستان',
                'code' => 'WINTER20',
                'applies_to' => 'coupon',
                'discount_type' => 'percentage',
                'value' => 20,
                'max_discount_amount' => 3000000,
                'min_order_amount' => null,
                'service_category_id' => null,
                'service_id' => null,
                'usage_limit' => 50,
                'per_patient_limit' => 1,
                'starts_at' => $this->now->copy()->subDays(120),
                'ends_at' => $this->now->copy()->subDays(20),
                'is_active' => true,
            ],
            'spring25' => [
                'name' => 'کوپن پیش‌فروش بهار',
                'code' => 'SPRING25',
                'applies_to' => 'coupon',
                'discount_type' => 'percentage',
                'value' => 25,
                'max_discount_amount' => 5000000,
                'min_order_amount' => null,
                'service_category_id' => null,
                'service_id' => null,
                'usage_limit' => 300,
                'per_patient_limit' => 1,
                'starts_at' => $this->now->copy()->addDays(10),
                'ends_at' => $this->now->copy()->addDays(70),
                'is_active' => true,
            ],
            'staff30' => [
                'name' => 'کوپن غیرفعال همکاران',
                'code' => 'STAFF30',
                'applies_to' => 'coupon',
                'discount_type' => 'percentage',
                'value' => 30,
                'max_discount_amount' => null,
                'min_order_amount' => null,
                'service_category_id' => null,
                'service_id' => null,
                'usage_limit' => null,
                'per_patient_limit' => null,
                'starts_at' => $this->now->copy()->subDays(40),
                'ends_at' => $this->now->copy()->addDays(40),
                'is_active' => false,
            ],
            'us10limited' => [
                'name' => 'کوپن محدود ۱۰ نفره سونوگرافی',
                'code' => 'US10LIMITED',
                'applies_to' => 'coupon',
                'discount_type' => 'percentage',
                'value' => 10,
                'max_discount_amount' => 2000000,
                'min_order_amount' => null,
                'service_category_id' => $usCategoryId,
                'service_id' => null,
                'usage_limit' => 10,
                'per_patient_limit' => 1,
                'starts_at' => $this->now->copy()->subDays(5),
                'ends_at' => $this->now->copy()->addDays(25),
                'is_active' => true,
            ],
        ];

        foreach ($coded as $key => $row) {
            /** @var Discount $discount */
            $discount = Discount::query()->updateOrCreate(
                ['code' => $row['code']],
                $row
            );

            $this->discounts[$key] = $discount;
        }

        /** @var Discount $loyalty */
        $loyalty = Discount::query()->updateOrCreate(
            [
                'name' => 'تخفیف وفاداری بیماران تابان',
                'applies_to' => 'loyalty',
                'code' => null,
            ],
            [
                'discount_type' => 'percentage',
                'value' => 8,
                'max_discount_amount' => 1500000,
                'min_order_amount' => null,
                'service_category_id' => null,
                'service_id' => null,
                'usage_limit' => null,
                'per_patient_limit' => 3,
                'starts_at' => null,
                'ends_at' => null,
                'is_active' => true,
            ]
        );

        $this->discounts['loyalty'] = $loyalty;
    }

    // ---------------------------------------------------------------------
    // Patients & their insurances
    // ---------------------------------------------------------------------

    private function seedPatients(): void
    {
        $femaleNames = [
            'فاطمه', 'زهرا', 'مریم', 'سارا', 'نرگس', 'معصومه', 'الهام', 'سمیرا', 'شیما', 'بهاره',
            'ندا', 'رویا', 'لیلا', 'فرزانه', 'اکرم', 'زینب', 'رقیه', 'هانیه', 'مینا', 'نازیلا',
            'شهرزاد', 'پریسا', 'ترانه', 'سمانه', 'هدیه', 'فرشته', 'آرزو', 'مهناز', 'زیبا', 'گلناز',
            'فریبا', 'شبنم', 'سحر', 'سپیده', 'مرضیه',
        ];

        $maleNames = [
            'علی', 'محمد', 'حسین', 'رضا', 'مهدی', 'امیر', 'حسن', 'سعید', 'مجید', 'مسعود',
            'بهرام', 'داریوش', 'فرهاد', 'کاظم', 'رحیم', 'جواد', 'ابوالفضل', 'حامد', 'پیمان', 'کامران',
            'نوید', 'ایمان', 'فرزاد', 'شهرام', 'بهزاد', 'مرتضی', 'مصطفی', 'یاسر', 'وحید', 'احسان',
            'رامین', 'بابک', 'آرش', 'سیاوش', 'کیوان',
        ];

        $lastNames = [
            'محمدی', 'حسینی', 'رضایی', 'موسوی', 'کریمی', 'اکبری', 'شریفی', 'طاهری', 'نوری', 'رحیمی',
            'صادقی', 'قاسمی', 'عباسی', 'یوسفی', 'امیری', 'مرادی', 'کاظمی', 'مهدوی', 'زمانی', 'سلطانی',
            'خدادادی', 'اسدی', 'ابراهیمی', 'فرهادی', 'نجفی', 'شاهی', 'کاووسی', 'درویشی', 'رضوانی', 'تقوی',
            'سلیمانی', 'قربانی', 'بابایی', 'آقاجانی', 'خسروی', 'شکری', 'یعقوبی', 'ویسی', 'قلی پور', 'نعمتی',
        ];

        $cities = ['ساری', 'ساری', 'ساری', 'ساری', 'قائم‌شهر', 'نکا', 'جویبار', 'بابل', 'سوادکوه'];
        $streets = [
            'خیابان فرهنگ', 'بلوار دانشگاه', 'خیابان امیرمازندرانی', 'بلوار خزر', 'خیابان جمهوری',
            'خیابان طالقانی', 'بلوار امام رضا', 'خیابان شهید بهشتی', 'خیابان ۱۸ دی', 'بلوار پاسداران',
        ];

        $notesPool = [
            null, null, null, null,
            'سابقه فشار خون بالا',
            'سابقه دیابت نوع ۲',
            'حساسیت به ماده حاجب یددار',
            'سابقه جراحی زانو — پروتز فلزی',
            'باردار — هفته ۲۴',
            'سابقه میگرن مزمن',
            'سابقه جراحی ستون فقرات',
            'مصرف روزانه آسپرین',
            'کلاستروفوبیا (ترس از فضای بسته)',
            'سابقه کم‌خونی',
        ];

        $allNames = array_merge($femaleNames, $maleNames);
        $reception = $this->staff['reception1'] ?? null;

        $this->patients = [];
        $usedCombos = [];

        for ($i = 0; $i < 70; $i++) {
            $firstName = $allNames[$i];
            $lastName = $lastNames[($i * 17 + 5) % count($lastNames)];

            // Guarantee unique full names
            $combo = $firstName . ' ' . $lastName;
            $shift = 1;
            while (isset($usedCombos[$combo])) {
                $lastName = $lastNames[($i * 17 + 5 + $shift) % count($lastNames)];
                $combo = $firstName . ' ' . $lastName;
                $shift++;
            }
            $usedCombos[$combo] = true;

            $gender = $i < count($femaleNames) ? 'female' : 'male';
            $nid = $this->makeNationalCode($i + 1);

            $birthYear = 1955 + (($i * 7 + 3) % 51); // 1955..2005
            $birthMonth = 1 + (($i * 5 + 2) % 12);
            $birthDay = 1 + (($i * 3 + 4) % 28);
            $birthDate = sprintf('%04d-%02d-%02d', $birthYear, $birthMonth, $birthDay);

            $city = $cities[$i % count($cities)];
            $street = $streets[$i % count($streets)];
            $address = 'مازندران، ' . $city . '، ' . $street . '، کوچه ' . (2 + $i % 19) . '، پلاک ' . (4 + $i * 3 % 80);

            $phonePrefixes = ['0911', '0912', '0935', '0901', '0921', '0936', '0919'];
            $phone = $phonePrefixes[$i % count($phonePrefixes)] . sprintf('%07d', 2350000 + $i * 911);
            $landline = $i % 3 === 0 ? '011' . sprintf('%08d', 33010000 + $i * 137) : null;

            /** @var Patient $patient */
            $patient = Patient::query()->updateOrCreate(
                ['national_code' => $nid],
                [
                    'patient_code' => 'TBN-' . $this->jy . '-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'phone' => $phone,
                    'email' => null,
                    'birth_date' => $birthDate,
                    'gender' => $gender,
                    'landline' => $landline,
                    'province' => 'مازندران',
                    'city' => $city,
                    'address' => $address,
                    'general_notes' => $notesPool[($i * 3) % count($notesPool)],
                    'phone_verified_at' => $i % 5 === 4 ? null : $this->now->copy()->subDays(20 + $i % 200),
                    'created_by_staff_user_id' => $reception?->id,
                ]
            );

            // Deterministic registration date (kept stable across re-runs on different days)
            $registeredAt = $this->now->copy()->subDays(400 - $i * 4)->setTime(9 + $i % 8, ($i * 7) % 60);
            DB::table('patients')->where('id', $patient->id)->update([
                'birth_date' => $birthDate, // plain DATE (MySQL strict-safe)
                'created_at' => $registeredAt,
                'updated_at' => $registeredAt,
            ]);

            $this->patients[$i] = $patient;
        }
    }

    private function seedPatientInsurances(): void
    {
        $this->patientInsurances = [];

        $activeCodes = ['TAMIN', 'SALAMAT-IRANIAN', 'NIRUHA', 'DAY', 'DANA', 'KOSAR', 'IRAN'];
        $allCodes = ['TAMIN', 'SALAMAT-IRANIAN', 'NIRUHA', 'DAY', 'DANA', 'KOSAR', 'IRAN', 'ASIA'];

        // 48 primary insurances for patients 0..47
        for ($i = 0; $i < 48; $i++) {
            $patient = $this->patients[$i];
            $companyCode = $activeCodes[$i % count($activeCodes)];
            $companyId = $this->insurers[$companyCode];

            $policyNumber = sprintf('POL-%s-%06d', $this->jy, 100000 + $i * 17);
            $validFrom = $this->today->copy()->subDays(120 + $i * 3)->toDateString();
            $validUntil = $this->today->copy()->addDays(240 + $i * 2)->toDateString();

            /** @var PatientInsurance $insurance */
            $insurance = PatientInsurance::query()->updateOrCreate(
                [
                    'patient_id' => $patient->id,
                    'insurance_company_id' => $companyId,
                    'policy_number' => $policyNumber,
                ],
                [
                    'insured_person_name' => $patient->first_name . ' ' . $patient->last_name,
                    'valid_from' => $validFrom,
                    'valid_until' => $validUntil,
                    'document_path' => null,
                    'is_primary' => true,
                ]
            );

            // Plain DATE strings for MySQL strict mode
            DB::table('patient_insurances')->where('id', $insurance->id)->update([
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
            ]);

            $this->patientInsurances[(int) $patient->id][] = [
                'id' => (int) $insurance->id,
                'company_id' => $companyId,
                'is_primary' => true,
            ];
        }

        // 7 secondary insurances (some expired) for patients 0..6 → total 55 rows
        for ($i = 0; $i < 7; $i++) {
            $patient = $this->patients[$i];
            $companyCode = $allCodes[($i + 3) % count($allCodes)];
            $companyId = $this->insurers[$companyCode];
            $policyNumber = sprintf('POL-%s-%06d', $this->jy, 500000 + $i * 23);

            $expired = $i % 2 === 0;
            $validFrom = $this->today->copy()->subDays(400 + $i * 10)->toDateString();
            $validUntil = $expired
                ? $this->today->copy()->subDays(30 + $i * 5)->toDateString()
                : $this->today->copy()->addDays(180 + $i * 7)->toDateString();

            /** @var PatientInsurance $insurance */
            $insurance = PatientInsurance::query()->updateOrCreate(
                [
                    'patient_id' => $patient->id,
                    'insurance_company_id' => $companyId,
                    'policy_number' => $policyNumber,
                ],
                [
                    'insured_person_name' => $patient->first_name . ' ' . $patient->last_name,
                    'valid_from' => $validFrom,
                    'valid_until' => $validUntil,
                    'document_path' => null,
                    'is_primary' => false,
                ]
            );

            DB::table('patient_insurances')->where('id', $insurance->id)->update([
                'valid_from' => $validFrom,
                'valid_until' => $validUntil,
            ]);

            $this->patientInsurances[(int) $patient->id][] = [
                'id' => (int) $insurance->id,
                'company_id' => $companyId,
                'is_primary' => false,
            ];
        }
    }

    // ---------------------------------------------------------------------
    // Appointments (180 across past 30 days / today / next 14 days)
    // ---------------------------------------------------------------------

    /**
     * Builds the appointment history rows for a given final status.
     *
     * @return array<int, array{old: ?string, new: string, staff: ?int, note: string, at: Carbon}>
     */
    private function buildHistory(
        string $finalStatus,
        string $source,
        Carbon $createdAt,
        Carbon $startsAt,
        Carbon $endsAt,
        ?Carbon $confirmedAt,
        ?Carbon $checkedInAt,
        ?Carbon $completedAt,
        ?Carbon $cancelledAt
    ): array {
        $receptionId = $this->staff['reception1']->id ?? null;
        $reception2Id = $this->staff['reception2']->id ?? null;
        $techId = $this->staff['tech1']->id ?? null;
        $managerId = $this->staff['manager']->id ?? null;

        $rows = [];
        $push = static function (?string $old, string $new, ?int $staffId, string $note, Carbon $at) use (&$rows): void {
            $rows[] = ['old' => $old, 'new' => $new, 'staff' => $staffId, 'note' => $note, 'at' => $at->copy()];
        };

        $initial = match ($source) {
            'website' => 'pending',
            'staff' => 'confirmed',
            default => 'awaiting_call',
        };

        if ($finalStatus === 'pending') {
            $push(null, 'pending', $source === 'website' ? null : $receptionId, $source === 'website' ? 'ثبت درخواست رزرو آنلاین — در انتظار پرداخت' : 'ثبت نوبت در انتظار تأیید', $createdAt);

            return $rows;
        }

        $push(null, $initial, $source === 'website' ? null : $receptionId, $source === 'website' ? 'ثبت درخواست رزرو آنلاین از وب‌سایت' : 'ثبت نوبت توسط پذیرش', $createdAt);

        $current = $initial;

        // Pending → awaiting_call (online payment completed / hold released)
        if ($current === 'pending') {
            $at = $createdAt->copy()->addMinutes(8);
            $push('pending', 'awaiting_call', null, 'پرداخت آنلاین بیعانه انجام شد', $at);
            $current = 'awaiting_call';
        }

        if ($finalStatus === 'awaiting_call') {
            return $rows;
        }

        // awaiting_call → confirmed
        if ($current === 'awaiting_call') {
            $confirmAt = $confirmedAt ?? $createdAt->copy()->addHours(2);
            $push('awaiting_call', 'confirmed', $receptionId, 'تأیید تلفنی و راهنمایی آمادگی توسط پذیرش', $confirmAt);
            $current = 'confirmed';
        } elseif ($current === 'confirmed' && $confirmedAt !== null && $confirmedAt->lt($startsAt)) {
            // already confirmed at creation (staff source)
        }

        if (in_array($finalStatus, ['confirmed'], true)) {
            return $rows;
        }

        if ($finalStatus === 'cancelled') {
            $cancelAt = $cancelledAt ?? $startsAt->copy()->subHours(3);
            $push($current, 'cancelled', $receptionId, 'لغو نوبت به درخواست بیمار', $cancelAt);

            return $rows;
        }

        if ($finalStatus === 'no_show') {
            $noShowAt = $startsAt->copy()->addMinutes(20);
            $push('confirmed', 'no_show', $reception2Id, 'بیمار در زمان مقرر مراجعه نکرد', $noShowAt);

            return $rows;
        }

        // checked_in / in_progress / completed
        $inAt = $checkedInAt ?? $startsAt->copy()->subMinutes(10);
        $push('confirmed', 'checked_in', $reception2Id, 'پذیرش حضوری بیمار و ثبت ورودی', $inAt);

        if ($finalStatus === 'checked_in') {
            return $rows;
        }

        if ($finalStatus === 'in_progress') {
            $inProgressAt = $startsAt->copy()->addMinutes(2);
            $push('checked_in', 'in_progress', $techId, 'آغاز تصویربرداری در اتاق دستگاه', $inProgressAt);

            return $rows;
        }

        // completed
        $doneAt = $completedAt ?? $endsAt->copy()->addMinutes(4);
        $push('checked_in', 'completed', $techId, 'اتمام تصویربرداری و ثبت در سامانه', $doneAt);

        return $rows;
    }

    private function seedAppointments(): void
    {
        $this->appointments = [];
        $this->appointmentsByStatus = [];
        $this->redemptionPlans = [];
        $this->formAnswerAppointments = 0;
        $this->deviceBusy = [];
        $this->patientBusy = [];
        $this->doctorBusy = [];

        // ---- Deterministic service mix (every service appears, weighted realistically) ----
        $counts = [
            'MRI-BRAIN' => 18,
            'MRI-BRAIN-C' => 9,
            'MRI-LSPINE' => 15,
            'MRI-LSPINE-C' => 7,
            'MRI-KNEE' => 13,
            'MRI-SHOULDER' => 7,
            'CT-BRAIN' => 13,
            'CT-LUNG' => 11,
            'CT-ABD-PELVIS' => 7,
            'CT-SINUS' => 6,
            'US-ABD' => 15,
            'US-THYROID' => 8,
            'US-PREG' => 8,
            'US-DOPPLER' => 6,
            'XR-CHEST' => 9,
            'XR-JOINTS' => 7,
            'MAMMO-BILAT' => 6,
            'DEXA-SPINE-FEMUR' => 6,
            'DENT-OPG' => 6,
            'DENT-CBCT' => 3,
        ];

        $sequence = [];

        foreach ($counts as $code => $count) {
            for ($k = 0; $k < $count; $k++) {
                $sequence[] = $code;
            }
        }

        if (count($sequence) !== 180) {
            throw new RuntimeException('تعداد خدمات نوبت‌ها باید دقیقاً ۱۸۰ باشد؛ فعلی: ' . count($sequence));
        }

        shuffle($sequence);

        // Coupon appointment overrides (indices 30..35 get specific services/discounts)
        $couponAssignments = [
            30 => ['service' => 'MRI-LSPINE', 'discount' => 'nowruz10', 'source' => 'website'],
            31 => ['service' => 'CT-LUNG', 'discount' => 'nowruz10', 'source' => 'website'],
            32 => ['service' => 'MRI-BRAIN', 'discount' => 'gift500', 'source' => 'website'],
            33 => ['service' => 'MRI-BRAIN-C', 'discount' => 'mri15', 'source' => 'website'],
            34 => ['service' => 'US-ABD', 'discount' => 'loyalty', 'source' => 'phone'],
            35 => ['service' => 'US-DOPPLER', 'discount' => 'us10limited', 'source' => 'phone'],
        ];

        foreach ($couponAssignments as $idx => $assignment) {
            $sequence[$idx] = $assignment['service'];
        }

        // ---- Status blueprint per bucket ----
        $pastStatuses = array_merge(
            array_fill(0, 82, 'completed'),
            array_fill(0, 16, 'cancelled'),
            array_fill(0, 12, 'no_show')
        );
        shuffle($pastStatuses);

        $todayStatuses = [
            'completed', 'completed', 'completed',
            'in_progress', 'in_progress',
            'checked_in', 'checked_in', 'checked_in', 'checked_in',
            'confirmed', 'confirmed', 'confirmed', 'confirmed', 'confirmed',
            'awaiting_call', 'awaiting_call', 'awaiting_call',
            'pending',
        ];
        shuffle($todayStatuses);

        $futureStatuses = array_merge(
            array_fill(0, 24, 'confirmed'),
            array_fill(0, 13, 'awaiting_call'),
            array_fill(0, 6, 'pending'),
            array_fill(0, 9, 'cancelled')
        );
        shuffle($futureStatuses);

        $statusBlueprint = array_merge($pastStatuses, $todayStatuses, $futureStatuses);

        $pastDays = [];
        for ($d = 30; $d >= 1; $d--) {
            $pastDays[] = $this->today->copy()->subDays($d);
        }

        $todayDays = [$this->today->copy()];

        $futureDays = [];
        for ($d = 1; $d <= 14; $d++) {
            $futureDays[] = $this->today->copy()->addDays($d);
        }

        $doctorCandidatesByCategory = [
            'mri' => ['doc_mri', 'doc_msk', 'doc_neuro', 'doc_ct'],
            'ct-scan' => ['doc_ct', 'doc_mri', 'doc_neuro'],
            'ultrasound' => ['doc_us', 'doc_ob'],
            'xray' => ['doc_msk', 'doc_ortho', 'doc_ct'],
            'mammography' => ['doc_ct', 'doc_ob'],
            'bone-density' => ['doc_ct', 'doc_msk'],
            'dental-imaging' => [],
        ];

        $referringDoctors = [
            'دکتر علی محمودی', 'دکتر زهرا سعادتی', 'دکتر رضا فرامرزی', 'دکتر شیوا قربانی',
            'دکتر ناصر رستگار', 'دکتر مریم ابراهیمی', 'دکتر حمیدرضا صالحی', 'دکتر نگار کیا',
        ];

        $patientNotes = [
            null, null, null, null, null,
            'نیاز به ویلچر دارم',
            'لطفاً درباره آمادگی تزریق با من تماس بگیرید',
            'همراه بیمار مراجعه می‌کند',
            'ساعت نوبت را کمی دیرتر می‌رسم',
            'حساسیت فصلی دارم',
        ];

        $staffNotes = [
            null, null, null, null,
            'بیمار تلفنی راهنمایی شد',
            'همراه بیمار تماس گرفت و تأیید شد',
            'نوبت با هماهنگی پزشک ارجاع ثبت شد',
        ];

        $cancellationReasons = [
            'درخواست خود بیمار',
            'عدم امکان حضور در تاریخ مقرر',
            'لغو تلفنی توسط بیمار',
            'جابه‌جایی نوبت به تاریخ دیگر',
            'بیمار در مراجعه اول تصویربرداری را انجام داده است',
            'انصراف از انجام خدمت',
        ];

        $existingDemoIds = Appointment::query()
            ->where('booking_code', 'like', 'TB-' . $this->jy . '-D%')
            ->pluck('id')
            ->all();

        if ($existingDemoIds !== []) {
            DB::table('appointment_status_histories')->whereIn('appointment_id', $existingDemoIds)->delete();
            DB::table('appointment_form_answers')->whereIn('appointment_id', $existingDemoIds)->delete();
        }

        for ($i = 0; $i < 180; $i++) {
            $serviceCode = $sequence[$i];
            $service = $this->services[$serviceCode] ?? null;

            if ($service === null) {
                throw new RuntimeException('خدمت ' . $serviceCode . ' برای نوبت ' . $i . ' پیدا نشد.');
            }

            $categorySlug = $this->serviceCategoryByCode[$serviceCode];
            $duration = $this->serviceDurationByCode[$serviceCode];
            $price = (float) $service->price;
            $deposit = (float) $service->deposit_amount;

            $finalStatus = $statusBlueprint[$i];

            // Booking source rule
            if (isset($couponAssignments[$i])) {
                $source = $couponAssignments[$i]['source'];
            } elseif ($i < 30) {
                $source = 'website';
            } else {
                $source = match ($i % 10) {
                    0, 1, 2, 3 => 'phone',
                    4, 5, 6, 7, 8 => 'staff',
                    default => 'api',
                };
            }

            // Patient rotation (deterministic, spreads across all 70 patients)
            $patientIndex = ($i * 17 + 5) % 70;
            $patient = $this->patients[$patientIndex];

            // Device/branch selection
            $linkedDevices = $this->serviceDevices[$serviceCode] ?? [];

            if ($linkedDevices === []) {
                throw new RuntimeException('دستگاه برای خدمت ' . $serviceCode . ' تعریف نشده است.');
            }

            $deviceKey = $linkedDevices[mt_rand(0, count($linkedDevices) - 1)];
            $device = $this->devices[$deviceKey];
            $deviceId = (int) $device->id;
            $branchId = (int) $device->clinic_branch_id;

            // Doctor selection (~60% when category has candidates)
            $doctorProfileId = null;
            $doctorKey = null;
            $candidates = $doctorCandidatesByCategory[$categorySlug] ?? [];

            if ($candidates !== [] && ($i % 10) < 6) {
                $doctorKey = $candidates[mt_rand(0, count($candidates) - 1)];
                if ($categorySlug === 'ultrasound' && $serviceCode === 'US-PREG') {
                    $doctorKey = 'doc_ob';
                }
                $doctorProfileId = (int) $this->doctorProfiles[$doctorKey]->id;
            }

            // Bucket days
            $dayPool = $i < 110 ? $pastDays : ($i < 128 ? $todayDays : $futureDays);

            $startOffset = mt_rand(0, count($dayPool) - 1);
            $slot = null;
            $slotDay = null;

            $poolCount = count($dayPool);

            for ($attempt = 0; $attempt < $poolCount; $attempt++) {
                $candidateDay = $dayPool[($startOffset + $attempt) % $poolCount];
                $found = $this->findSlot(
                    $candidateDay,
                    $branchId,
                    (int) $service->id,
                    $duration,
                    $deviceId,
                    (int) $patient->id,
                    $doctorProfileId
                );

                if ($found !== null) {
                    [$slot, $slotEnd] = $found;
                    $slotDay = $candidateDay;
                    break;
                }
            }

            if ($slot === null) {
                throw new RuntimeException('اسلات آزاد برای نوبت ' . $i . ' (خدمت ' . $serviceCode . ') پیدا نشد.');
            }

            /** @var Carbon $startsAt */
            $startsAt = $slot;
            $endsAt = $slotEnd;

            $createdAt = $startsAt->copy()->subDays(mt_rand(1, 8))->subMinutes(mt_rand(15, 720));

            if ($createdAt->gt($this->now)) {
                $createdAt = $this->now->copy()->subHours(mt_rand(1, 72));
            }

            // ---- Pricing ----
            $discountPercent = 0.0;
            $discountAmount = 0.0;
            $discountSource = null;
            $discountId = null;

            if ($i < 30) {
                $rule = $this->discounts['online'];
                $pct = $service->online_discount_percent !== null
                    ? (float) $service->online_discount_percent
                    : (float) $rule->value;

                $amount = round($price * $pct / 100);

                if ($rule->min_order_amount !== null && $price < (float) $rule->min_order_amount) {
                    $amount = 0.0;
                }
                if ($rule->max_discount_amount !== null) {
                    $amount = min($amount, (float) $rule->max_discount_amount);
                }

                $amount = (float) max(0, min($price, $amount));

                if ($amount > 0) {
                    $discountPercent = $pct;
                    $discountAmount = $amount;
                    $discountSource = 'online_booking';
                    $discountId = (int) $rule->id;
                }
            } elseif (isset($couponAssignments[$i])) {
                $rule = $this->discounts[$couponAssignments[$i]['discount']];
                $amount = $rule->discount_type === 'percentage'
                    ? round($price * (float) $rule->value / 100)
                    : (float) $rule->value;

                if ($rule->min_order_amount !== null && $price < (float) $rule->min_order_amount) {
                    $amount = 0.0;
                }
                if ($rule->max_discount_amount !== null) {
                    $amount = min($amount, (float) $rule->max_discount_amount);
                }

                $amount = (float) max(0, min($price, $amount));

                if ($amount > 0) {
                    $discountPercent = $rule->discount_type === 'percentage'
                        ? (float) $rule->value
                        : round($amount * 100 / max(1, $price), 2);
                    $discountAmount = $amount;
                    $discountSource = 'coupon';
                    $discountId = (int) $rule->id;
                }
            }

            // ---- Insurance share ----
            $patientInsuranceId = null;
            $insuranceShare = 0.0;
            $insuranceList = $this->patientInsurances[(int) $patient->id] ?? [];

            if ($insuranceList !== [] && ($i % 5) < 2 && $finalStatus !== 'pending') {
                $primary = $insuranceList[0];
                $patientInsuranceId = $primary['id'];
                $sharePct = 30 + (($i * 7) % 4) * 10; // 30, 40, 50, 60
                $insuranceShare = round(($price - $discountAmount) * $sharePct / 100 / 10000) * 10000;
                $insuranceShare = min($insuranceShare, max(0, $price - $discountAmount - $deposit));
            }

            $finalPrice = max(0.0, $price - $discountAmount - $insuranceShare);

            // ---- Timestamps by status ----
            $confirmedAt = null;
            $checkedInAt = null;
            $completedAt = null;
            $cancelledAt = null;
            $cancelledBy = null;
            $cancellationReason = null;
            $phoneCallCompleted = false;
            $phoneCallCompletedAt = null;

            $needsConfirm = in_array($finalStatus, ['confirmed', 'checked_in', 'in_progress', 'completed', 'no_show', 'cancelled'], true);

            if ($needsConfirm) {
                $confirmCandidate = $createdAt->copy()->addMinutes(mt_rand(20, 600));

                if ($finalStatus === 'cancelled' && $i % 4 === 0) {
                    // cancelled before confirmation
                    $confirmedAt = null;
                } else {
                    $latestConfirm = $startsAt->copy()->subMinutes(mt_rand(30, 720));
                    if ($confirmCandidate->gt($latestConfirm)) {
                        $confirmCandidate = $latestConfirm;
                    }
                    if ($confirmCandidate->lt($createdAt)) {
                        $confirmCandidate = $createdAt->copy()->addMinutes(10);
                    }
                    $confirmedAt = $confirmCandidate;
                }
            }

            if ($finalStatus === 'confirmed') {
                $phoneCallCompleted = ($i % 10) < 7;
            } elseif (in_array($finalStatus, ['checked_in', 'in_progress', 'completed', 'no_show'], true)) {
                $phoneCallCompleted = true;
            } elseif ($finalStatus === 'cancelled') {
                $phoneCallCompleted = $confirmedAt !== null;
            }

            if ($phoneCallCompleted) {
                $phoneCallCompletedAt = ($confirmedAt ?? $createdAt->copy()->addMinutes(30))->copy()->subMinutes(mt_rand(2, 25));
            }

            if (in_array($finalStatus, ['checked_in', 'in_progress', 'completed'], true)) {
                $checkedInAt = $startsAt->copy()->subMinutes(mt_rand(3, 20));
            }

            if ($finalStatus === 'completed') {
                $completedAt = $endsAt->copy()->addMinutes(mt_rand(2, 15));
            }

            if ($finalStatus === 'cancelled') {
                $cancelledAt = $startsAt->copy()->subHours(mt_rand(1, 36));
                if ($cancelledAt->lt($createdAt)) {
                    $cancelledAt = $createdAt->copy()->addMinutes(30);
                }
                $cancelledBy = $this->staff[($i % 2 === 0 ? 'reception1' : 'manager')]->id;
                $cancellationReason = $cancellationReasons[$i % count($cancellationReasons)];
            }

            $holdExpiresAt = null;
            if ($finalStatus === 'pending' && $source === 'website') {
                $holdExpiresAt = $this->now->copy()->addMinutes(15);
            }

            // ---- Notes / referral ----
            $patientNote = $patientNotes[$i % count($patientNotes)];
            $staffNote = $staffNotes[$i % count($staffNotes)];

            $referralCode = null;
            $referringDoctorName = null;

            if ($service->requires_referral && ($i % 5) !== 0) {
                $referralCode = 'REF-' . $this->jy . '-' . sprintf('%06d', 120000 + $i * 7);
                if ($i % 3 !== 0) {
                    $referringDoctorName = $referringDoctors[$i % count($referringDoctors)];
                }
            }

            $bookingCode = 'TB-' . $this->jy . '-D' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);

            /** @var Appointment $appointment */
            $appointment = Appointment::query()->updateOrCreate(
                ['booking_code' => $bookingCode],
                [
                    'patient_id' => $patient->id,
                    'patient_insurance_id' => $patientInsuranceId,
                    'service_id' => $service->id,
                    'clinic_branch_id' => $branchId,
                    'doctor_profile_id' => $doctorProfileId,
                    'device_id' => $deviceId,
                    'cancellation_policy_id' => $this->nonePolicyId,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'status' => $finalStatus,
                    'priority' => $i % 23 === 0 ? 'emergency' : ($i % 7 === 0 ? 'urgent' : 'normal'),
                    'booking_source' => $source,
                    'phone_call_completed' => $phoneCallCompleted,
                    'phone_call_completed_at' => $phoneCallCompletedAt,
                    'service_price_snapshot' => $price,
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $discountAmount,
                    'discount_source' => $discountSource,
                    'insurance_share_amount' => $insuranceShare,
                    'final_price_snapshot' => $finalPrice,
                    'currency' => 'IRR',
                    'deposit_snapshot' => $deposit,
                    'patient_note' => $patientNote,
                    'referral_tracking_code' => $referralCode,
                    'referring_doctor_name' => $referringDoctorName,
                    'referral_file_path' => null,
                    'staff_note' => $staffNote,
                    'confirmed_at' => $confirmedAt,
                    'checked_in_at' => $checkedInAt,
                    'completed_at' => $completedAt,
                    'cancelled_at' => $cancelledAt,
                    'cancelled_by_staff_user_id' => $cancelledBy,
                    'cancellation_reason' => $cancellationReason,
                    'hold_expires_at' => $holdExpiresAt,
                ]
            );

            $updatedAt = $completedAt ?? $cancelledAt ?? $checkedInAt ?? $confirmedAt ?? $createdAt;
            DB::table('appointments')->where('id', $appointment->id)->update([
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
            ]);

            $this->appointments[$i] = $appointment;
            $this->appointmentsByStatus[$finalStatus][] = $appointment;

            if ($discountAmount > 0 && $discountId !== null) {
                $this->redemptionPlans[$i] = [
                    'discount_id' => $discountId,
                    'patient_id' => (int) $patient->id,
                    'discount_amount' => $discountAmount,
                    'redeemed_at' => $createdAt->copy()->addMinutes(12),
                ];
            }

            // ---- Status history rows ----
            $historyRows = $this->buildHistory(
                $finalStatus,
                $source,
                $createdAt,
                $startsAt,
                $endsAt,
                $confirmedAt,
                $checkedInAt,
                $completedAt,
                $cancelledAt
            );

            foreach ($historyRows as $row) {
                $history = new AppointmentStatusHistory();
                $history->forceFill([
                    'appointment_id' => $appointment->id,
                    'old_status' => $row['old'],
                    'new_status' => $row['new'],
                    'changed_by_staff_user_id' => $row['staff'],
                    'note' => $row['note'],
                ]);
                $history->created_at = $row['at'];
                $history->save();
            }

            // ---- Form answers on ~40 appointments ----
            $templateKey = null;
            if (in_array($categorySlug, ['mri', 'ct-scan', 'ultrasound'], true)) {
                $templateKey = $categorySlug === 'mri'
                    ? 'mri_screening'
                    : ($categorySlug === 'ct-scan' ? 'ct_contrast' : 'pregnancy_us');
            } elseif ($serviceCode === 'XR-CHEST') {
                $templateKey = 'general_referral';
            }

            if ($templateKey !== null && $this->formAnswerAppointments < 40 && ($i % 2 === 0 || $finalStatus === 'completed')) {
                $this->seedFormAnswersForAppointment($appointment, $patient, $templateKey, $i);
                $this->formAnswerAppointments++;
            }
        }

        if (count($this->appointments) !== 180) {
            throw new RuntimeException('تعداد نوبت‌های ساخته‌شده ' . count($this->appointments) . ' است؛ انتظار ۱۸۰.');
        }
    }

    private function seedFormAnswersForAppointment(Appointment $appointment, Patient $patient, string $templateKey, int $i): void
    {
        $questions = $this->formQuestions[$templateKey] ?? [];

        if ($questions === []) {
            return;
        }

        $answers = [];

        if ($templateKey === 'mri_screening') {
            $answers = [
                'has_pacemaker' => $i % 7 === 0 ? 'بله' : 'خیر',
                'metal_implants' => $i % 5 === 0 ? 'پیچ و پلاک فلزی' : 'هیچ‌کدام',
                'claustrophobia' => $i % 11 === 0 ? 'بله' : 'خیر',
                'pregnancy_status' => $patient->gender === 'female' ? ($i % 9 === 0 ? 'احتمال بارداری' : 'باردار نیستم') : 'باردار نیستم',
                'last_creatinine_date' => $this->jdate($this->today->copy()->subDays(2 + $i % 5)),
                'additional_notes' => $i % 4 === 0 ? 'سابقه جراحی زانو با پیچ فلزی؛ هماهنگی با تکنسین انجام شد.' : 'داروی خاصی مصرف نمی‌کنم.',
            ];
        } elseif ($templateKey === 'ct_contrast') {
            $answers = [
                'contrast_allergy' => $i % 9 === 0 ? 'بله' : 'خیر',
                'allergy_details' => $i % 9 === 0 ? 'واکنش خفیف پوستی به ماده حاجب در سال گذشته' : 'سابقه حساسیت به ماده حاجب ندارم',
                'creatinine_value' => number_format(0.8 + ($i % 5) * 0.1, 1),
                'kidney_disease' => $i % 13 === 0 ? 'بله' : 'خیر',
                'diabetes_meds' => $i % 8 === 0 ? 'متفورمین' : 'هیچ‌کدام',
                'fasting_hours' => (string) ($i % 4 === 0 ? 6 : 3),
            ];
        } elseif ($templateKey === 'pregnancy_us') {
            $answers = [
                'is_pregnant' => $patient->gender === 'female' ? 'بله' : 'خیر',
                'lmp_date' => $this->jdate($this->today->copy()->subDays(80 + $i % 60)),
                'gestational_weeks' => (string) (12 + $i % 16),
                'previous_complications' => $i % 6 === 0 ? 'فشار خون بارداری' : 'هیچ‌کدام',
                'symptoms' => $i % 3 === 0 ? 'احساس حرکت جنین از هفته گذشته شروع شده است.' : 'حال عمومی خوب است و شکایت خاصی وجود ندارد.',
            ];
        } else {
            $answers = [
                'referring_doctor' => $i % 3 === 0 ? 'دکتر رضا فرامرزی' : 'دکتر علی محمودی',
                'referral_code' => 'EP-' . $this->jy . '-' . sprintf('%05d', 20000 + $i * 13),
                'chief_complaint' => $i % 2 === 0 ? 'سرفه خشک و تنگی نفس از دو هفته پیش' : 'درد قفسه سینه هنگام فعالیت بدنی',
                'symptoms_start_date' => $this->jdate($this->today->copy()->subDays(10 + $i % 20)),
                'pain_severity' => ['بدون درد', 'خفیف', 'متوسط', 'شدید'][$i % 4],
                'prior_imaging' => $i % 5 === 0 ? 'بله' : 'خیر',
            ];
        }

        foreach ($questions as $key => $question) {
            $answer = $answers[$key] ?? null;

            if ($answer === null) {
                continue;
            }

            AppointmentFormAnswer::query()->updateOrCreate(
                [
                    'appointment_id' => $appointment->id,
                    'form_question_id' => $question->id,
                ],
                [
                    'answer' => $answer,
                    'filled_by_staff_user_id' => null,
                ]
            );
        }
    }

    private function seedDiscountRedemptions(): void
    {
        foreach ($this->redemptionPlans as $i => $plan) {
            $appointment = $this->appointments[$i] ?? null;

            if ($appointment === null) {
                continue;
            }

            DiscountRedemption::query()->updateOrCreate(
                [
                    'discount_id' => $plan['discount_id'],
                    'appointment_id' => $appointment->id,
                ],
                [
                    'patient_id' => $plan['patient_id'],
                    'discount_amount' => $plan['discount_amount'],
                    'redeemed_at' => $plan['redeemed_at'],
                ]
            );
        }
    }

    // ---------------------------------------------------------------------
    // Payments & refunds
    // ---------------------------------------------------------------------

    private function createPayment(
        Appointment $appointment,
        float $amount,
        string $type,
        string $method,
        string $status,
        ?Carbon $paidAt,
        Carbon $createdAt,
        int $sequence,
        int $appointmentIndex,
        ?string $failureMessage = null
    ): Payment {
        $isGateway = $method === 'gateway';
        $gateway = $isGateway ? 'zarinpal' : null;

        $gatewayTxnId = $isGateway
            ? sprintf('ZP-%s-%08d', $this->jy, 10000000 + $sequence * 37)
            : null;

        $authority = $isGateway
            ? 'A' . strtoupper(substr(md5('taban-demo-authority-' . $appointmentIndex . '-' . $sequence), 0, 35))
            : null;

        $refId = null;
        $response = null;

        if ($status === 'paid') {
            if ($isGateway) {
                $refId = sprintf('%09d', 310000000 + $sequence * 17);
                $response = [
                    'code' => 100,
                    'message' => 'عملیات با موفقیت انجام شد',
                    'status' => 'success',
                    'ref_id' => $refId,
                    'card_pan' => '6037-****-' . sprintf('%04d', 1000 + ($sequence * 13) % 9000),
                ];
            } elseif ($method === 'pos') {
                $refId = sprintf('%09d', 450000000 + $sequence * 29);
                $response = [
                    'code' => 0,
                    'message' => 'تراکنش موفق POS',
                    'status' => 'success',
                    'terminal' => 'POS-TBN-0' . (1 + $sequence % 4),
                    'ref_id' => $refId,
                ];
            } elseif ($method === 'cash') {
                $refId = 'RC-' . $this->jy . '-' . sprintf('%05d', 100 + $sequence);
                $response = [
                    'status' => 'success',
                    'receipt_no' => sprintf('%06d', 700 + $sequence * 3),
                    'recorded_at' => $paidAt?->toDateTimeString(),
                ];
            } elseif ($method === 'card_to_card') {
                $refId = 'CT-' . $this->jy . '-' . sprintf('%07d', 2000000 + $sequence * 41);
                $response = [
                    'status' => 'success',
                    'bank_trace' => $refId,
                    'message' => 'کارت به کارت تأیید شد',
                ];
            } else {
                $refId = sprintf('%09d', 510000000 + $sequence * 19);
                $response = ['status' => 'success'];
            }
        } elseif ($status === 'failed') {
            $response = [
                'code' => -51,
                'message' => $failureMessage ?? 'تراکنش ناموفق یا لغو شده توسط کاربر',
                'status' => 'failed',
            ];
        } elseif ($status === 'pending') {
            $response = ['code' => 0, 'message' => 'در انتظار پرداخت', 'status' => 'pending'];
        } elseif ($status === 'cancelled') {
            $response = ['code' => -54, 'message' => 'مهلت پرداخت به پایان رسید', 'status' => 'cancelled'];
        }

        $recordedBy = null;
        if (! $isGateway && $status === 'paid') {
            $recordedBy = $this->staff[$sequence % 2 === 0 ? 'reception1' : 'finance']->id;
        }

        $idempotencyKey = 'demo-seed-pay-' . str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);

        /** @var Payment $payment */
        $payment = Payment::query()->updateOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'appointment_id' => $appointment->id,
                'gateway' => $gateway,
                'gateway_transaction_id' => $gatewayTxnId,
                'authority' => $authority,
                'ref_id' => $refId,
                'amount' => $amount,
                'currency' => 'IRR',
                'type' => $type,
                'payment_method' => $method,
                'status' => $status,
                'paid_at' => $paidAt,
                'recorded_by_staff_user_id' => $recordedBy,
                'gateway_response' => $response,
            ]
        );

        DB::table('payments')->where('id', $payment->id)->update([
            'created_at' => $createdAt,
            'updated_at' => $paidAt ?? $createdAt,
        ]);

        return $payment;
    }

    private function seedPayments(): void
    {
        $this->paymentRecords = [];
        $sequence = 0;

        foreach ($this->appointments as $i => $appointment) {
            $status = $appointment->status instanceof AppointmentStatus ? $appointment->status->value : (string) $appointment->status;
            $source = (string) $appointment->booking_source;
            $final = (float) $appointment->final_price_snapshot;
            $deposit = min((float) $appointment->deposit_snapshot, $final);
            $startsAt = $appointment->starts_at instanceof Carbon ? $appointment->starts_at : Carbon::parse((string) $appointment->starts_at);
            $endsAt = $appointment->ends_at instanceof Carbon ? $appointment->ends_at : Carbon::parse((string) $appointment->ends_at);
            $createdAt = DB::table('appointments')->where('id', $appointment->id)->value('created_at');
            $created = $createdAt ? Carbon::parse($createdAt) : $startsAt->copy()->subDays(3);

            $plan = []; // list of payment specs

            $methodForInPerson = function (int $seed) use ($source): array {
                $roll = $seed % 10;
                if ($source === 'website' && $roll < 4) {
                    return ['gateway', null];
                }
                if ($roll < 4) {
                    return ['pos', null];
                }
                if ($roll < 7) {
                    return ['card_to_card', null];
                }
                if ($roll < 9) {
                    return ['cash', null];
                }

                return ['gateway', null];
            };

            if ($status === 'completed') {
                if ($source === 'website' && $i % 2 === 0 && $final > $deposit) {
                    $plan[] = [
                        'amount' => $deposit,
                        'type' => 'deposit',
                        'method' => 'gateway',
                        'status' => 'paid',
                        'paid_at' => $created->copy()->addMinutes(12),
                        'created_at' => $created,
                    ];
                    $plan[] = [
                        'amount' => $final - $deposit,
                        'type' => 'settlement',
                        'method' => $i % 4 === 0 ? 'pos' : 'card_to_card',
                        'status' => 'paid',
                        'paid_at' => $startsAt->copy()->addMinutes(12),
                        'created_at' => $startsAt->copy()->addMinutes(10),
                    ];
                } else {
                    [$method] = $methodForInPerson($i);
                    $method = $source === 'website' ? 'gateway' : $method;
                    $plan[] = [
                        'amount' => $final,
                        'type' => 'full',
                        'method' => $method,
                        'status' => 'paid',
                        'paid_at' => $method === 'gateway' ? $created->copy()->addMinutes(15) : $startsAt->copy()->addMinutes(8),
                        'created_at' => $method === 'gateway' ? $created : $startsAt->copy()->subMinutes(5),
                    ];
                }
            } elseif (in_array($status, ['checked_in', 'in_progress'], true)) {
                [$method] = $methodForInPerson($i + 3);
                $plan[] = [
                    'amount' => $final,
                    'type' => 'full',
                    'method' => $source === 'website' ? 'gateway' : $method,
                    'status' => 'paid',
                    'paid_at' => $startsAt->copy()->subMinutes(mt_rand(5, 40)),
                    'created_at' => $startsAt->copy()->subMinutes(45),
                ];
            } elseif ($status === 'confirmed') {
                if ($i % 20 < 12) {
                    [$method] = $methodForInPerson($i + 5);
                    $plan[] = [
                        'amount' => $deposit,
                        'type' => 'deposit',
                        'method' => $source === 'website' ? 'gateway' : ($method === 'cash' ? 'card_to_card' : $method),
                        'status' => 'paid',
                        'paid_at' => $created->copy()->addMinutes(18),
                        'created_at' => $created,
                    ];
                }
            } elseif ($status === 'awaiting_call') {
                if ($i % 20 < 8) {
                    $plan[] = [
                        'amount' => $deposit,
                        'type' => 'deposit',
                        'method' => $source === 'website' ? 'gateway' : 'card_to_card',
                        'status' => 'paid',
                        'paid_at' => $created->copy()->addMinutes(14),
                        'created_at' => $created,
                    ];
                }
            } elseif ($status === 'pending') {
                if ($i % 5 === 0) {
                    $plan[] = [
                        'amount' => $deposit,
                        'type' => 'deposit',
                        'method' => 'gateway',
                        'status' => 'pending',
                        'paid_at' => null,
                        'created_at' => $this->now->copy()->subMinutes(3 + $i % 20),
                    ];
                }
            } elseif ($status === 'cancelled') {
                if ($i % 10 < 5) {
                    $plan[] = [
                        'amount' => $deposit,
                        'type' => 'deposit',
                        'method' => $source === 'website' ? 'gateway' : (($i % 4 === 0) ? 'gateway' : 'card_to_card'),
                        'status' => 'paid',
                        'paid_at' => $created->copy()->addMinutes(16),
                        'created_at' => $created,
                    ];
                } elseif ($i % 10 === 5) {
                    $plan[] = [
                        'amount' => $deposit,
                        'type' => 'deposit',
                        'method' => 'gateway',
                        'status' => 'failed',
                        'paid_at' => null,
                        'created_at' => $created->copy()->addMinutes(5),
                        'failure' => 'تراکنش ناموفق — مهلت پرداخت به پایان رسید',
                    ];
                } elseif ($i % 10 === 6) {
                    $plan[] = [
                        'amount' => $deposit,
                        'type' => 'deposit',
                        'method' => 'gateway',
                        'status' => 'cancelled',
                        'paid_at' => null,
                        'created_at' => $created->copy()->addMinutes(3),
                    ];
                }
            } elseif ($status === 'no_show') {
                if ($i % 10 < 5) {
                    $plan[] = [
                        'amount' => $deposit,
                        'type' => 'deposit',
                        'method' => $source === 'website' ? 'gateway' : (($i % 4 === 0) ? 'card_to_card' : 'pos'),
                        'status' => 'paid',
                        'paid_at' => $created->copy()->addMinutes(16),
                        'created_at' => $created,
                    ];
                } elseif ($i % 10 === 5) {
                    $plan[] = [
                        'amount' => $deposit,
                        'type' => 'deposit',
                        'method' => 'gateway',
                        'status' => 'failed',
                        'paid_at' => null,
                        'created_at' => $created->copy()->addMinutes(4),
                        'failure' => 'خطای درگاه بانکی — اتصال با بانک برقرار نشد',
                    ];
                }
            }

            foreach ($plan as $spec) {
                $sequence++;

                $paidAt = $spec['paid_at'] instanceof Carbon ? $spec['paid_at']->copy() : null;
                if ($paidAt !== null && $paidAt->gt($this->now)) {
                    $paidAt = $this->now->copy()->subMinutes(mt_rand(5, 240));
                }

                $payment = $this->createPayment(
                    $appointment,
                    (float) $spec['amount'],
                    (string) $spec['type'],
                    (string) $spec['method'],
                    (string) $spec['status'],
                    $paidAt,
                    $spec['created_at'] instanceof Carbon ? $spec['created_at']->copy() : $created,
                    $sequence,
                    $i,
                    $spec['failure'] ?? null
                );

                $this->paymentRecords[] = [
                    'id' => (int) $payment->id,
                    'appointment_index' => $i,
                    'appointment_id' => (int) $appointment->id,
                    'status' => (string) $spec['status'],
                    'amount' => (float) $spec['amount'],
                    'type' => (string) $spec['type'],
                    'method' => (string) $spec['method'],
                    'paid_at' => $paidAt,
                    'appointment_status' => $status,
                ];
            }
        }
    }

    private function seedRefunds(): void
    {
        $cancelledDeposits = [];
        $completedFull = [];
        $otherPaid = [];

        foreach ($this->paymentRecords as $k => $record) {
            if ($record['status'] !== 'paid') {
                continue;
            }

            if ($record['appointment_status'] === 'cancelled' && $record['type'] === 'deposit') {
                $cancelledDeposits[] = $k;
            } elseif ($record['appointment_status'] === 'completed') {
                $completedFull[] = $k;
            } else {
                $otherPaid[] = $k;
            }
        }

        $chosen = [];
        $pick = static function (array $pool, int $limit, array &$chosen): array {
            $picked = [];
            foreach ($pool as $candidate) {
                if (count($picked) >= $limit) {
                    break;
                }
                if (isset($chosen[$candidate])) {
                    continue;
                }
                $chosen[$candidate] = true;
                $picked[] = $candidate;
            }

            return $picked;
        };

        $fullProcessed = $pick($cancelledDeposits, 5, $chosen);
        $partialProcessed = $pick($completedFull, 3, $chosen);
        $partialCancelled = $pick($cancelledDeposits, 1, $chosen);
        if ($partialCancelled === []) {
            $partialCancelled = $pick($completedFull, 1, $chosen);
        }
        $pendingPool = array_merge($cancelledDeposits, $otherPaid, $completedFull);
        $pendingRefunds = $pick($pendingPool, 4, $chosen);
        $failedRefunds = $pick(array_merge($cancelledDeposits, $completedFull), 2, $chosen);

        $refundPlans = [];

        foreach ($fullProcessed as $k) {
            $refundPlans[] = ['payment_key' => $k, 'status' => 'processed', 'amount' => $this->paymentRecords[$k]['amount'], 'percent' => null, 'reason' => 'لغو نوبت توسط بیمار و بازگشت کامل بیعانه'];
        }

        foreach ($partialProcessed as $position => $k) {
            $refundPlans[] = ['payment_key' => $k, 'status' => 'processed', 'amount' => null, 'percent' => 50 - ($position % 2) * 20, 'reason' => 'توافق با بیمار برای بازگشت بخشی از مبلغ خدمات'];
        }

        foreach ($partialCancelled as $k) {
            $refundPlans[] = ['payment_key' => $k, 'status' => 'processed', 'amount' => null, 'percent' => 40, 'reason' => 'کسر مبلغ هزینه اداری و بازگشت باقی‌مانده بیعانه'];
        }

        foreach ($pendingRefunds as $k) {
            $refundPlans[] = ['payment_key' => $k, 'status' => 'pending', 'amount' => null, 'percent' => 100, 'reason' => 'درخواست بازگشت وجه — در انتظار بررسی مالی'];
        }

        foreach ($failedRefunds as $k) {
            $refundPlans[] = ['payment_key' => $k, 'status' => 'failed', 'amount' => null, 'percent' => 100, 'reason' => 'خطای درگاه در ثبت بازپرداخت — نیازمند اقدام دستی', 'error' => true];
        }

        $seq = 0;
        $paymentStatusUpdates = [];

        foreach ($refundPlans as $plan) {
            $seq++;
            $paymentRecord = $this->paymentRecords[$plan['payment_key']];
            $paymentId = $paymentRecord['id'];
            $paymentAmount = (float) $paymentRecord['amount'];

            $amount = $plan['amount'] !== null
                ? (float) $plan['amount']
                : (float) (round($paymentAmount * ((int) $plan['percent']) / 100 / 1000) * 1000);

            $amount = max(1000, min($paymentAmount, $amount));

            $createdFrom = $paymentRecord['paid_at'] ?? $this->now->copy()->subDays(2);
            $createdAt = $createdFrom->copy()->addHours(4 + $seq * 3);

            if ($createdAt->gt($this->now)) {
                $createdAt = $this->now->copy()->subMinutes(30 + $seq * 7);
            }

            $processedAt = $plan['status'] === 'processed'
                ? $createdAt->copy()->addHours(2 + $seq % 5)
                : null;

            if ($processedAt !== null && $processedAt->gt($this->now)) {
                $processedAt = $this->now->copy()->subMinutes(10 + $seq * 2);
            }

            $gatewayRefundId = $plan['status'] === 'processed'
                ? 'RF-' . $this->jy . '-' . sprintf('%06d', 500000 + $seq * 13)
                : null;

            $response = $plan['status'] === 'processed'
                ? ['code' => 100, 'message' => 'بازپرداخت با موفقیت ثبت شد', 'status' => 'success', 'refund_id' => $gatewayRefundId]
                : ($plan['status'] === 'pending'
                    ? ['code' => 0, 'message' => 'در انتظار تأیید مالی', 'status' => 'pending']
                    : ['code' => -12, 'message' => 'خطای درگاه در ثبت بازپرداخت', 'status' => 'failed']);

            /** @var Refund $refund */
            $refund = Refund::query()->updateOrCreate(
                ['payment_id' => $paymentId],
                [
                    'amount' => $amount,
                    'gateway_refund_id' => $gatewayRefundId,
                    'status' => $plan['status'],
                    'reason' => $plan['reason'],
                    'processed_at' => $processedAt,
                    'gateway_response' => $response,
                ]
            );

            DB::table('refunds')->where('id', $refund->id)->update([
                'created_at' => $createdAt,
                'updated_at' => $processedAt ?? $createdAt,
            ]);

            if ($plan['status'] === 'processed') {
                $paymentStatusUpdates[$paymentId] = ($paymentStatusUpdates[$paymentId] ?? 0) + $amount;
            }
        }

        // Recompute parent payment statuses for processed refunds.
        foreach ($paymentStatusUpdates as $paymentId => $refundedAmount) {
            $payment = Payment::query()->find($paymentId);

            if ($payment === null) {
                continue;
            }

            $payment->status = $refundedAmount >= ((float) $payment->amount - 0.01)
                ? 'refunded'
                : 'partially_refunded';

            $payment->save();
        }
    }

    // ---------------------------------------------------------------------
    // Medical records (35 Persian radiology reports)
    // ---------------------------------------------------------------------

    /**
     * @return array{findings: string, impression: string}
     */
    private function reportContent(string $categorySlug, int $variant): array
    {
        $mri = [
            ['سیگنال طبیعی ماده سفید و خاکستری؛ ضایعه کانونی با افزایش یا کاهش سیگنال دیده نمی‌شود. سیستم بطنی در حد طبیعی و قرینه است. شیفت میدلاین وجود ندارد.', 'ام‌آر‌آی مغز بدون یافته غیرطبیعی حاد.'],
            ['دیسک‌های بین‌مهره‌ای L4-L5 و L5-S1 دچار کاهش ارتفاع و برجستگی خلفی خفیف هستند؛ کانال نخاعی تنگ نشده است. سیگنال طناب نخاعی طبیعی است.', 'دژنراسیون خفیف دیسک‌های L4-L5 و L5-S1 بدون تحت فشار قرار گرفتن ریشه اعصاب.'],
            ['پارگی نسبی منیسک داخلی در بخش خلفی و افیوژن مختصر در کیسه فوق‌کشککی مشاهده می‌شود. رباط‌های صلیبی سالم هستند.', 'پارگی نسبی منیسک داخلی زانو همراه با افیوژن خفیف.'],
            ['تاندون روتاتور کاف شانه سالم است؛ درگیری التهابی خفیف در بورس ساب‌آکرومیال گزارش می‌شود. مفصل آکرومیوکلاویکولار طبیعی است.', 'تاندینوپاتی خفیف روتاتور کاف بدون پارگی.'],
        ];

        $ct = [
            ['در بررسی مغز، خونریزی حاد داخل‌کرانی، ضایعه ایسکمیک جدید یا جابه‌جایی خط وسط مشاهده نمی‌شود. سیستم بطنی متناسب با سن است.', 'سی‌تی‌اسکن مغز بدون یافته غیرطبیعی حاد.'],
            ['ریه‌ها فاقد انفیلتراسیون یا ندول قابل توجه هستند؛ برونش‌های اصلی باز و پلور بدون افیوژن است. مدیاستن نرمال است.', 'سی‌تی‌اسکن ریه بدون یافته پاتولوژیک قابل توجه.'],
            ['کبد و طحال در محدوده طبیعی هستند؛ کلیه‌ها بدون هیدرونفروز و سنگ‌های رادیواپک مشاهده نمی‌شود. روده‌ها بدون اتساع پاتولوژیک هستند.', 'سی‌تی‌اسکن شکم و لگن بدون ضایعه حاد.'],
            ['سینوس‌های ماگزیلاری و اتموئید هواگذر بوده و ضخامت مخاطی مختصر در سینوس ماگزیلاری راست دیده می‌شود؛ سینوس فرونتال و اسفنوئید طبیعی است.', 'افزایش مختصر ضخامت مخاط سینوس ماگزیلاری راست (سینوزیت خفیف).'],
        ];

        $us = [
            ['کبد با اکوژنیسیتی طبیعی و اندازه نرمال؛ کیسه صفرا بدون سنگ یا ضخامت دیواره؛ کلیه‌ها بدون هیدرونفروز و سنگ. مثانه با دیواره صاف.', 'سونوگرافی شکم و لگن طبیعی.'],
            ['هر دو لوب تیروئید اندازه طبیعی دارند؛ یک ندول اکوژنیک ۶ میلی‌متری در لوب راست بدون شکایت بالینی دیده می‌شود. غدد لنفاوی گردن طبیعی هستند.', 'ندول بی‌خطر ۶ میلی‌متری تیروئید (TIRADS 2).'],
            ['جنین به صورت تک‌قلویی با فعالیت قلبی منظم و حرکات خودبه‌خودی مشاهده می‌شود. مقدار مایع آمنیوتیک و جفت در محدوده طبیعی است.', 'سونوگرافی بارداری طبیعی متناسب با سن حاملگی.'],
            ['جریان خون شریان‌های کاروتید قرینه و بدون پلاک یا تنگی همودینامیک مهم است. سرعت جریان خون در محدوده طبیعی.', 'داپلر عروق گردن بدون تنگی پاتولوژیک.'],
        ];

        $xray = [
            ['ریه‌ها در هر دو طرف واضح هستند؛ ضایعه انفیلتراتیو، ندول یا افیوژن پلور مشاهده نمی‌شود. سایه قلب در محدوده طبیعی است. زاویه کوستوفرنیک تیز است.', 'رادیوگرافی قفسه سینه طبیعی.'],
            ['ترازبندی مفصل زانو حفظ شده و فاصله مفصلی متناسب است؛ تغییرات دژنراتیو خفیف در کندیل داخلی و استخوان‌سازی خفیف مشاهده می‌شود. شکستگی حاد ندارد.', 'آرتروز خفیف زانو بدون شکستگی حاد.'],
        ];

        $mammo = [
            ['بافت سینه از نوع فیبروگلاندولار متراکم است؛ توده مشکوک، میکروکلسیفیکاسیون کلاستردار یا کشیدگی پوست مشاهده نمی‌شود. غدد لنفاوی زیربغل طبیعی هستند.', 'ماموگرافی دوطرفه — BIRADS 2 (مطمئناً خوش‌خیم).'],
            ['بافت سینه همگن است و گره‌های خوش‌خیم کوچک دوطرفه دیده می‌شود. بدون تغییرات بدخیمی مشکوک.', 'ماموگرافی دوطرفه — BIRADS 1 (طبیعی).'],
        ];

        $dexa = [
            ['میانگین T-score در ستون فقرات کمری ۱٫۸- و در گردن فمور ۱٫۵- است؛ نسبت به سن پایین‌تر از حد مورد انتظار قرار دارد.', 'استئوپنی خفیف (Osteopenia) در ستون فقرات و گردن فمور.'],
            ['میانگین T-score در ستون فقرات کمری ۰٫۹- و در گردن فمور ۰٫۷- است.', 'تراکم استخوان در محدوده طبیعی برای سن (T-score بالاتر از ۲٫۵-).'],
        ];

        $dental = [
            ['فک بالا و پایین از نظر وجود دندان‌های پرشده، کشیده‌شده و ایمپلنت بررسی شد؛ ضایعه رادیولوسنت پاتولوژیک در فک‌ها مشاهده نمی‌شود. مفصل TMJ نرمال است.', 'پانوراما دندان‌ها بدون یافته پاتولوژیک قابل توجه.'],
            ['در بررسی CBCT، استخوان آلوئولار فک پایین در ناحیه مولر اول راست از نظر حجم و ارتفاع برای ایمپلنت مناسب است؛ فاصله از عصب آلوئولار تحتانی کافی است.', 'شرایط استخوانی مناسب برای ایمپلنت در ناحیه مولر اول راست فک پایین.'],
        ];

        $pool = match ($categorySlug) {
            'mri' => $mri,
            'ct-scan' => $ct,
            'ultrasound' => $us,
            'xray' => $xray,
            'mammography' => $mammo,
            'bone-density' => $dexa,
            'dental-imaging' => $dental,
            default => $xray,
        };

        return [
            'findings' => $pool[$variant % count($pool)][0],
            'impression' => $pool[$variant % count($pool)][1],
        ];
    }

    private function seedMedicalRecords(): void
    {
        $this->medicalRecords = [];

        $completed = $this->appointmentsByStatus['completed'] ?? [];
        $chosen = [];
        $needed = 35;

        foreach ($completed as $position => $appointment) {
            if (count($chosen) >= $needed) {
                break;
            }
            if ($position % 2 === 0) {
                $chosen[] = $appointment;
            }
        }

        if (count($chosen) < $needed) {
            foreach ($completed as $appointment) {
                if (count($chosen) >= $needed) {
                    break;
                }
                if (! in_array($appointment, $chosen, true)) {
                    $chosen[] = $appointment;
                }
            }
        }

        $recordTypes = ['report', 'report', 'report', 'imaging', 'report', 'consultation', 'report', 'other'];

        foreach ($chosen as $n => $appointment) {
            $patient = Patient::query()->find($appointment->patient_id);
            $service = Service::query()->withTrashed()->find($appointment->service_id);

            if ($patient === null || $service === null) {
                continue;
            }

            $serviceCode = (string) $service->code;
            $categorySlug = $this->serviceCategoryByCode[$serviceCode] ?? 'xray';
            $report = $this->reportContent($categorySlug, $n);

            $endsAt = $appointment->ends_at instanceof Carbon ? $appointment->ends_at : Carbon::parse((string) $appointment->ends_at);
            $recordedAt = $endsAt->copy()->addHours(2 + ($n % 18))->addMinutes(($n * 7) % 60);

            if ($recordedAt->gt($this->now)) {
                $recordedAt = $this->now->copy()->subMinutes(20 + $n);
            }

            $reportingDoctorKey = match ($categorySlug) {
                'mri' => ($n % 2 === 0 ? 'doc_mri' : 'doc_msk'),
                'ct-scan' => 'doc_ct',
                'ultrasound' => ($serviceCode === 'US-PREG' ? 'doc_ob' : 'doc_us'),
                'mammography' => 'doc_ct',
                'bone-density' => 'doc_ct',
                'dental-imaging' => 'doc_ct',
                default => 'doc_msk',
            };

            $doctorProfile = $this->doctorProfiles[$reportingDoctorKey] ?? null;
            $doctorStaffId = $doctorProfile?->staff_user_id;
            $doctorStaff = $doctorStaffId !== null ? StaffUser::query()->find($doctorStaffId) : null;

            $published = $n < 24;
            $publishedAt = $published ? $recordedAt->copy()->addHours(1 + $n % 4) : null;

            if ($publishedAt !== null && $publishedAt->gt($this->now)) {
                $publishedAt = $this->now->copy()->subMinutes(15 + $n);
            }

            $title = 'گزارش ' . $service->name;

            $content = $this->lines(
                'بیمار: ' . $patient->first_name . ' ' . $patient->last_name . ' | کد ملی: ' . $patient->national_code,
                'نوع مطالعه: ' . $service->name . ' | تاریخ بررسی: ' . $this->jdate($recordedAt),
                'شرح بالینی: ' . ($n % 3 === 0 ? 'درد و ناراحتی موضعی از چند هفته پیش، برای بررسی دقیق‌تر ارجاع شده است.' : ($n % 3 === 1 ? 'پیگیری درمان قبلی و بررسی پاسخ به درمان.' : 'غربالگری و بررسی علائم بالینی خفیف.')),
                'یافته‌ها: ' . $report['findings'],
                'نتیجه‌گیری: ' . $report['impression'],
                'پزشک گزارش‌دهنده: ' . ($doctorStaff?->name ?? 'دکتر مهدی رضایی') . ($doctorProfile?->medical_council_code ? ' — کد نظام پزشکی: ' . $doctorProfile->medical_council_code : '')
            );

            /** @var MedicalRecord $record */
            $record = MedicalRecord::query()->updateOrCreate(
                [
                    'appointment_id' => $appointment->id,
                    'title' => $title,
                ],
                [
                    'patient_id' => $patient->id,
                    'created_by_staff_user_id' => $doctorStaffId ?? ($this->staff['tech1']->id ?? null),
                    'record_type' => $recordTypes[$n % count($recordTypes)],
                    'content' => $content,
                    'recorded_at' => $recordedAt,
                    'is_visible_to_patient' => $published,
                    'published_at' => $publishedAt,
                    'published_by_staff_user_id' => $published ? ($doctorStaffId ?? ($this->staff['manager']->id ?? null)) : null,
                ]
            );

            DB::table('medical_records')->where('id', $record->id)->update([
                'created_at' => $recordedAt,
                'updated_at' => $publishedAt ?? $recordedAt,
            ]);

            $this->medicalRecords[] = [
                'id' => (int) $record->id,
                'patient_id' => (int) $patient->id,
                'appointment_id' => (int) $appointment->id,
                'service_id' => (int) $service->id,
                'service_name' => $service->name,
                'title' => $title,
                'published' => $published,
                'recorded_at' => $recordedAt,
            ];
        }
    }

    // ---------------------------------------------------------------------
    // Notification templates & logs (4 real clinic SMS scenarios)
    // ---------------------------------------------------------------------

    private function seedNotificationTemplatesAndLogs(): void
    {
        $templates = [
            'appointment_confirmed' => [
                'channel' => 'sms',
                'subject' => null,
                'body' => '{patient_name} عزیز، نوبت شما برای {service_name} در {branch} تاریخ {date} ساعت {time} تأیید شد. لطفاً ۱۵ دقیقه زودتر مراجعه کنید. تابان',
            ],
            'otp_login' => [
                'channel' => 'sms',
                'subject' => null,
                'body' => 'کد ورود شما به سامانه تابان: {code} — این کد تا ۲ دقیقه اعتبار دارد. آن را در اختیار دیگران قرار ندهید.',
            ],
            'appointment_reminder_24h' => [
                'channel' => 'sms',
                'subject' => null,
                'body' => 'یادآوری: نوبت {service_name} شما در تابان فردا {date} ساعت {time} در {branch} است. لطفاً پیش از مراجعه آمادگی‌های لازم را مطالعه کنید.',
            ],
            'result_ready' => [
                'channel' => 'sms',
                'subject' => null,
                'body' => '{patient_name} عزیز، جواب تصویربرداری شما ({service_name}) آماده است. برای مشاهده وارد سامانه تابان شوید یا برای دریافت تصاویر و گزارش به کلینیک مراجعه کنید.',
            ],
        ];

        $templateModels = [];

        foreach ($templates as $key => $row) {
            /** @var NotificationTemplate $model */
            $model = NotificationTemplate::query()->updateOrCreate(
                ['key' => $key],
                [
                    'channel' => $row['channel'],
                    'subject' => $row['subject'],
                    'body' => $row['body'],
                    'is_active' => true,
                ]
            );

            $templateModels[$key] = $model;
        }

        // Remove previous demo logs only (marked with provider_message_id = DEMO-SMS-...)
        DB::table('notification_logs')->where('provider_message_id', 'like', 'DEMO-SMS-%')->delete();

        $statuses = array_merge(
            array_fill(0, 15, 'delivered'),
            array_fill(0, 5, 'sent'),
            array_fill(0, 3, 'failed'),
            array_fill(0, 2, 'queued')
        );
        shuffle($statuses);

        $confirmedAppointments = array_merge(
            array_slice($this->appointmentsByStatus['confirmed'] ?? [], 0, 4),
            array_slice($this->appointmentsByStatus['completed'] ?? [], 0, 4)
        );

        $reminderAppointments = array_merge(
            array_slice($this->appointmentsByStatus['confirmed'] ?? [], 0, 4),
            array_slice($this->appointmentsByStatus['awaiting_call'] ?? [], 0, 3)
        );

        $logIndex = 0;

        // 8 confirmation messages
        foreach (array_slice($confirmedAppointments, 0, 8) as $appointment) {
            $this->insertNotificationLog(
                $templateModels['appointment_confirmed'],
                $appointment,
                $statuses[$logIndex],
                $this->fillAppointmentMessage($templateModels['appointment_confirmed']->body, $appointment),
                $logIndex
            );
            $logIndex++;
        }

        // 7 reminder-24h messages
        foreach (array_slice($reminderAppointments, 0, 7) as $appointment) {
            $this->insertNotificationLog(
                $templateModels['appointment_reminder_24h'],
                $appointment,
                $statuses[$logIndex],
                $this->fillAppointmentMessage($templateModels['appointment_reminder_24h']->body, $appointment),
                $logIndex
            );
            $logIndex++;
        }

        // 6 result-ready messages (published records)
        $publishedRecords = array_values(array_filter($this->medicalRecords, static fn (array $r): bool => $r['published']));
        for ($k = 0; $k < 6; $k++) {
            $record = $publishedRecords[$k] ?? null;
            if ($record === null) {
                break;
            }
            $patient = $this->patients[$k % count($this->patients)];
            $appointment = $this->appointmentsByStatus['completed'][$k] ?? null;
            $message = str_replace(
                ['{patient_name}', '{service_name}'],
                [$patient->first_name . ' ' . $patient->last_name, $record['service_name']],
                $templateModels['result_ready']->body
            );
            $this->insertNotificationLog(
                $templateModels['result_ready'],
                $appointment,
                $statuses[$logIndex],
                $message,
                $logIndex,
                $patient
            );
            $logIndex++;
        }

        // 4 OTP login messages
        for ($k = 0; $k < 4; $k++) {
            $patient = $this->patients[$k * 7 % count($this->patients)];
            $code = (string) (100000 + (($k + 1) * 137917) % 900000);
            $message = str_replace('{code}', $code, $templateModels['otp_login']->body);
            $this->insertNotificationLog(
                $templateModels['otp_login'],
                null,
                $statuses[$logIndex],
                $message,
                $logIndex,
                $patient
            );
            $logIndex++;
        }
    }

    private function fillAppointmentMessage(string $body, Appointment $appointment): string
    {
        $patient = Patient::query()->withTrashed()->find($appointment->patient_id);
        $service = Service::query()->withTrashed()->find($appointment->service_id);
        $branch = $appointment->clinic_branch_id ? ClinicBranch::query()->find($appointment->clinic_branch_id) : null;
        $startsAt = $appointment->starts_at instanceof Carbon ? $appointment->starts_at : Carbon::parse((string) $appointment->starts_at);

        return str_replace(
            ['{patient_name}', '{service_name}', '{branch}', '{date}', '{time}'],
            [
                $patient ? ($patient->first_name . ' ' . $patient->last_name) : 'بیمار عزیز',
                $service?->name ?? 'تصویربرداری',
                $branch?->name ?? 'تابان',
                $this->jdate($startsAt),
                $startsAt->format('H:i'),
            ],
            $body
        );
    }

    private function insertNotificationLog(
        NotificationTemplate $template,
        ?Appointment $appointment,
        string $status,
        string $message,
        int $index,
        ?Patient $patient = null
    ): void {
        if ($patient === null && $appointment !== null) {
            $patient = Patient::query()->withTrashed()->find($appointment->patient_id);
        }

        $createdAt = $this->now->copy()->subHours(($index * 13) % 300 + 2)->subMinutes(($index * 17) % 60);
        $sentAt = in_array($status, ['sent', 'delivered', 'failed'], true) ? $createdAt->copy()->addMinutes(1) : null;
        $deliveredAt = $status === 'delivered' ? ($sentAt?->copy()->addMinutes(1)) : null;

        $error = match ($status) {
            'failed' => $index % 2 === 0 ? 'شماره گیرنده در شبکه مسدود است' : 'عدم پاسخ اپراتور پیامک پس از ۳ تلاش',
            default => null,
        };

        $log = new NotificationLog();
        $log->forceFill([
            'patient_id' => $patient?->id,
            'staff_user_id' => null,
            'appointment_id' => $appointment?->id,
            'notification_template_id' => $template->id,
            'channel' => 'sms',
            'recipient' => $patient?->phone ?? '09110000000',
            'message' => $message,
            'status' => $status,
            'provider_message_id' => 'DEMO-SMS-' . str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
            'error_message' => $error,
            'sent_at' => $sentAt,
            'delivered_at' => $deliveredAt,
        ]);
        $log->created_at = $createdAt;
        $log->updated_at = $deliveredAt ?? $sentAt ?? $createdAt;
        $log->save();
    }

    // ---------------------------------------------------------------------
    // Blog posts
    // ---------------------------------------------------------------------

    private function seedBlogPosts(): void
    {
        $this->blogPosts = [];

        $posts = [
            [
                'slug' => 'راهنمای-آمادگی-برای-ام-آر-آی-مغز',
                'title' => 'راهنمای کامل آمادگی برای ام‌آر‌آی مغز',
                'excerpt' => 'چه لباسی بپوشیم، چه وسایلی را همراه نداشته باشیم و اگر پیس‌میکر یا پروتز داریم چه کنیم؟',
                'status' => 'published',
                'days_ago' => 5,
                'body' => $this->lines(
                    'ام‌آر‌آی مغز یکی از دقیق‌ترین روش‌های تصویربرداری از بافت مغز است و برخلاف سی‌تی‌اسکن هیچ پرتو یونی به بدن وارد نمی‌کند. با این حال، به دلیل میدان مغناطیسی قوی، رعایت چند نکته پیش از مراجعه ضروری است.',
                    'اولین و مهم‌ترین نکته، اطلاع‌رسانی درباره هرگونه فلز یا وسیله الکترونیکی در بدن است. پیس‌میکر، دفیبریلاتور، کاشت حلزون، گیره فلزی مغزی و برخی پروتزهای قدیمی ممکن است با دستگاه ام‌آر‌آی سازگار نباشند. تکنسین تابان پیش از شروع، پرسش‌نامه غربالگری را با شما مرور می‌کند.',
                    'لباس بدون زیپ و دکمه فلزی بپوشید و ساعت، جواهرات، گیره مو و کارت بانکی را در خانه بگذارید. اگر کلاستروفوبیا دارید، حتماً هنگام رزرو یا در پذیرش اعلام کنید تا با هماهنگی بیشتر و توضیح مراحل، تصویربرداری راحت‌تر انجام شود.',
                    'برای ام‌آر‌آی بدون تزریق نیازی به ناشتا بودن نیست، اما برای ام‌آر‌آی با تزریق باید نتیجه آزمایش کراتینین حداکثر یک هفته اخیر را همراه داشته باشید. لطفاً ۱۵ تا ۲۰ دقیقه زودتر از ساعت نوبت در شعبه حاضر شوید.',
                    'در صورت داشتن هرگونه سؤال درباره آمادگی این خدمت، پیش از زمان نوبت با پذیرش تابان تماس بگیرید تا همکاران ما شما را راهنمایی کنند.'
                ),
            ],
            [
                'slug' => 'تفاوت-سی-تی-اسکن-و-ام-آر-آی',
                'title' => 'تفاوت سی‌تی‌اسکن و ام‌آر‌آی؛ کدام برای کدام مشکل مناسب است؟',
                'excerpt' => 'سی‌تی‌اسکن و ام‌آر‌آی هر دو تصویربرداری مقطعی هستند اما کاربرد و محدودیت‌های متفاوتی دارند.',
                'status' => 'published',
                'days_ago' => 12,
                'body' => $this->lines(
                    'بسیاری از بیماران می‌پرسند چرا پزشک برای یک مشکل، ام‌آر‌آی تجویز می‌کند و برای مشکلی دیگر سی‌تی‌اسکن. پاسخ در نوع بافت و جزئیاتی است که هر روش تصویر می‌کند.',
                    'سی‌تی‌اسکن با استفاده از پرتو ایکس و بازسازی کامپیوتری انجام می‌شود و زمان آن بسیار کوتاه (حدود ۱۰ دقیقه) است؛ به همین دلیل برای بررسی‌های اورژانسی مانند ضربه به سر، خونریزی مغزی و ضایعات ریه بسیار مناسب است.',
                    'ام‌آر‌آی از میدان مغناطیسی و امواج رادیویی استفاده می‌کند و جزئیات بافت نرم مانند مغز، دیسک‌های ستون فقرات، رباط‌ها و منیسک زانو را با دقت بالاتری نشان می‌دهد. زمان ام‌آر‌آی به ناحیه مورد بررسی بستگی دارد و معمولاً بین ۲۰ تا ۴۵ دقیقه است.',
                    'انتخاب روش تصویربرداری را پزشک بر اساس شرح حال و معاینه تعیین می‌کند. اگر بیماری کلیوی، بارداری یا حساسیت به ماده حاجب دارید، حتماً قبل از نوبت به پذیرش اطلاع دهید.'
                ),
            ],
            [
                'slug' => 'شرایط-سونوگرافی-بارداری-و-آمادگی',
                'title' => 'سونوگرافی بارداری؛ چه ساعتی و با چه آمادگی مراجعه کنیم؟',
                'excerpt' => 'آمادگی‌های لازم برای سونوگرافی بارداری، نکات مربوط به مثانه و همراه داشتن جواب‌های قبلی.',
                'status' => 'published',
                'days_ago' => 19,
                'body' => $this->lines(
                    'سونوگرافی یکی از اصلی‌ترین ابزارهای پایش سلامت مادر و جنین در دوران بارداری است. در تابان این خدمت در مدت تقریبی ۱۰ دقیقه و با دستگاه‌های پیشرفته انجام می‌شود.',
                    'برای بررسی‌های اولیه بارداری، نوشیدن مایعات کافی و پر بودن مثانه کمک می‌کند تصویر واضح‌تری از رحم و جنین داشته باشیم. در هفته‌های بالاتر بارداری، پزشک سونوگرافی ممکن است وضعیت قرارگیری جنین را بهتر بررسی کند.',
                    'همراه داشتن کارت بارداری، جواب سونوگرافی‌های قبلی و تاریخ اولین روز آخرین قاعدگی به تعیین دقیق سن حاملگی کمک می‌کند. اگر سابقه عوارض بارداری مانند فشار خون بارداری یا دیابت بارداری دارید به پزشک اطلاع دهید.',
                    'پذیرش تابان پیش از نوبت با شما تماس می‌گیرد تا شرایط و آمادگی‌های لازم را دوباره یادآوری کند. در صورت داشتن هرگونه علامت نگران‌کننده، بدون انتظار برای نوبت به پزشک خود مراجعه کنید.'
                ),
            ],
            [
                'slug' => 'پرسش-های-رایج-درباره-بیمه-تکمیلی-در-تابان',
                'title' => 'پرسش‌های رایج درباره بیمه تکمیلی و معرفی‌نامه در تابان',
                'excerpt' => 'کدام بیمه‌ها پذیرش می‌شوند، معرفی‌نامه چه زمانی لازم است و چطور سهم بیمه محاسبه می‌شود؟',
                'status' => 'published',
                'days_ago' => 26,
                'body' => $this->lines(
                    'مرکز تصویربرداری تابان با بیمه‌های تأمین اجتماعی، سلامت ایرانیان (خدمات درمانی)، نیروهای مسلح، دی، دانا، کوثر، ایران و آسیا همکاری دارد. برای استفاده از پوشش بیمه، همراه داشتن کارت بیمه و معرفی‌نامه معتبر ضروری است.',
                    'بعضی خدمات مانند ام‌آر‌آی، سی‌تی‌اسکن و سونوگرافی نیاز به معرفی‌نامه پزشک دارند. پیش از مراجعه بررسی کنید که معرفی‌نامه از نظر تاریخ اعتبار و نوع خدمت با نوبت شما مطابقت داشته باشد.',
                    'سهم بیمه بر اساس نوع بیمه، تعهدات قرارداد و شماره بیمه‌نامه محاسبه می‌شود. همکاران مالی تابان در زمان مراجعه یا تماس تلفنی، مبلغ سهم بیمه و مبلغ قابل پرداخت بیمار را به‌صورت شفاف اعلام می‌کنند.',
                    'در صورت نداشتن بیمه یا expired شدن تاریخ اعتبار بیمه‌نامه، مبلغ پرداختی به‌صورت آزاد محاسبه می‌شود. برای پیگیری یا بارگذاری مدارک بیمه می‌توانید با پذیرش شعبه تماس بگیرید.'
                ),
            ],
            [
                'slug' => 'چرا-تماس-پذیرش-قبل-از-نوبت-مهم-است',
                'title' => 'چرا تماس پذیرش پیش از نوبت تصویربرداری مهم است؟',
                'excerpt' => 'تأیید تلفنی نوبت، یادآوری آمادگی‌ها و هماهنگی دستگاه‌ها باعث می‌شود نوبت شما بدون معطلی انجام شود.',
                'status' => 'published',
                'days_ago' => 33,
                'body' => $this->lines(
                    'در تابان همه نوبت‌ها پس از ثبت، توسط پذیرش به‌صورت تلفنی بررسی و تأیید می‌شوند. این تماس کوتاه چند دقیقه‌ای از معطلی و لغو نوبت جلوگیری می‌کند.',
                    'در این تماس، همکاران پذیرش نوع خدمت، آمادگی‌های لازم (ناشتایی، همراه داشتن کراتینین، نسخه پزشک و ...) و زمان دقیق حضور را با شما مرور می‌کنند. همچنین در صورت نیاز به آزمایش یا هماهنگی خاص، پیش از مراجعه اطلاع می‌دهند.',
                    'اگر پس از ثبت نوبت آنلاین، پرداخت بیعانه انجام شود، ظرفیت شما در تقویم دستگاه رزرو می‌شود. توجه داشته باشید که امکان لغو آنلاین نوبت وجود ندارد و هرگونه تغییر باید از طریق تماس با پذیرش پیگیری شود.',
                    'لطفاً شماره موبایل خود را به‌روز نگه دارید تا پیامک تأیید نوبت، یادآوری ۲۴ ساعته و اطلاع‌رسانی آماده شدن جواب به‌درستی به شما برسد.'
                ),
            ],
            [
                'slug' => 'آمادگی-قبل-از-سی-تی-اسکن-با-کنتراست',
                'title' => 'آمادگی قبل از سی‌تی‌اسکن با کنتراست: کراتینین، حساسیت و ناشتایی',
                'excerpt' => 'اگر برای شما سی‌تی‌اسکن با تزریق تجویز شده، این نکات را قبل از مراجعه بخوانید.',
                'status' => 'published',
                'days_ago' => 40,
                'body' => $this->lines(
                    'ماده کنتراست حاوی ید است و از طریق کلیه‌ها دفع می‌شود. به همین دلیل پیش از تزریق، نتیجه آزمایش کراتینین خون (حداکثر یک هفته اخیر) بررسی می‌شود.',
                    'اگر سابقه حساسیت به ماده حاجب، بیماری کلیوی، دیالیز یا مصرف متفورمین دارید، حتماً هنگام ثبت نوبت و قبل از تزریق به تکنسین و پزشک اطلاع دهید. در برخی موارد پزشک داروی متفورمین را چند ساعت قبل و بعد از تزریق قطع می‌کند.',
                    'برای بیشتر سی‌تی‌اسکن‌ها نیازی به ناشتایی طولانی نیست، اما اگر پزشک ناشتایی خاصی تجویز کرده یا خدمت شامل بررسی شکم است، با پذیرش هماهنگ کنید. نوشیدن آب در حد معمول قبل از تزریق اشکالی ندارد.',
                    'در صورت بارداری یا احتمال بارداری، حتماً پیش از انجام سی‌تی‌اسکن به تکنسین اطلاع دهید تا بررسی‌های لازم انجام شود.'
                ),
            ],
            [
                'slug' => 'پیش-نویس-تجهیزات-جدید-تابان',
                'title' => 'به‌زودی: نصب نسل جدید دستگاه سونوگرافی در تابان',
                'excerpt' => 'این مقاله پیش‌نویس است و پس از تکمیل توسط ادمین محتوا منتشر می‌شود.',
                'status' => 'draft',
                'days_ago' => 2,
                'body' => $this->lines(
                    'متن پیش‌نویس مقاله درباره تجهیزات جدید و ارتقای خدمات تصویربرداری در مرکز تابان.',
                    'این پیش‌نویس پس از بازبینی و تأیید مدیر اجرایی منتشر خواهد شد.'
                ),
            ],
            [
                'slug' => 'آرشیو-راهنمای-مراجعه-سال-قبل',
                'title' => 'راهنمای مراجعه به تابان (نسخه آرشیو شده)',
                'excerpt' => 'نسخه قدیمی راهنمای مراجعه که بایگانی شده است.',
                'status' => 'archived',
                'days_ago' => 90,
                'body' => $this->lines(
                    'این متن مربوط به نسخه قدیمی راهنمای مراجعه به مرکز تصویربرداری تابان است و بایگانی شده است.',
                    'برای اطلاعات به‌روز، لطفاً از راهنماهای جدیدتر استفاده کنید.'
                ),
            ],
        ];

        foreach ($posts as $position => $row) {
            $publishedAt = $row['status'] === 'published'
                ? $this->now->copy()->subDays($row['days_ago'])->setTime(10, 15)
                : null;
            $createdAt = $this->now->copy()->subDays($row['days_ago'] + 2)->setTime(9, 30);

            /** @var BlogPost $post */
            $post = BlogPost::query()->updateOrCreate(
                ['slug' => $row['slug']],
                [
                    'author_staff_user_id' => $this->staff[$position % 2 === 0 ? 'content' : 'manager']->id ?? null,
                    'title' => $row['title'],
                    'excerpt' => $row['excerpt'],
                    'body' => $row['body'],
                    'cover_image_path' => null,
                    'meta_title' => $row['title'] . ' | مرکز تصویربرداری تابان',
                    'meta_description' => $row['excerpt'],
                    'status' => $row['status'],
                    'published_at' => $publishedAt,
                ]
            );

            DB::table('blog_posts')->where('id', $post->id)->update([
                'created_at' => $createdAt,
                'updated_at' => $publishedAt ?? $createdAt,
            ]);

            $this->blogPosts[$row['slug']] = $post;
        }
    }

    // ---------------------------------------------------------------------
    // Contact messages
    // ---------------------------------------------------------------------

    private function seedContactMessages(): void
    {
        $this->contactMessages = [];

        $messages = [
            [
                'name' => 'فاطمه احمدی', 'phone' => '09113000001', 'email' => 'f.ahmadi@gmail.com',
                'subject' => 'هزینه ام‌آر‌آی مغز با تزریق', 'status' => 'new',
                'message' => 'سلام، برای ام‌آر‌آی مغز با تزریق چه مبلغی باید پرداخت کنیم؟ آیا نتیجه آزمایش کراتینین باید همراه باشد؟',
                'branch' => 'TABAN-DARYA', 'days_ago' => 1, 'handled_by' => null, 'note' => null,
            ],
            [
                'name' => 'رضا مرادی', 'phone' => '09113000002', 'email' => null,
                'subject' => 'تغییر زمان نوبت ام‌آر‌آی کمر', 'status' => 'new',
                'message' => 'سلام، نوبت من برای ساعت ۱۱ صبح ثبت شده ولی نمی‌توانم آن ساعت بیایم. امکان جابه‌جایی به بعدازظهر وجود دارد؟',
                'branch' => 'TABAN-AMIR', 'days_ago' => 1, 'handled_by' => null, 'note' => null,
            ],
            [
                'name' => 'مریم رضایی', 'phone' => '09113000003', 'email' => null,
                'subject' => 'پذیرش بیمه دی برای ماموگرافی', 'status' => 'new',
                'message' => 'سلام، آیا بیمه دی برای ماموگرافی دوطرفه معرفی‌نامه می‌پذیرد؟ لطفاً بفرمایید چه مدارکی لازم است.',
                'branch' => 'TABAN-DARYA', 'days_ago' => 2, 'handled_by' => null, 'note' => null,
            ],
            [
                'name' => 'حسن نوری', 'phone' => '09113000004', 'email' => null,
                'subject' => 'شرایط ناشتایی سی‌تی‌اسکن شکم', 'status' => 'new',
                'message' => 'سلام، برای سی‌تی‌اسکن شکم و لگن چند ساعت قبل باید ناشتا باشم؟',
                'branch' => 'TABAN-AMIR', 'days_ago' => 3, 'handled_by' => null, 'note' => null,
            ],
            [
                'name' => 'زهرا کاظمی', 'phone' => '09113000005', 'email' => 'z.kazemi@gmail.com',
                'subject' => 'وقت سونوگرافی بارداری', 'status' => 'read',
                'message' => 'سلام، هفته ۲۲ بارداری هستم. برای سونوگرافی بارداری چه زمانی نوبت خالی دارید؟',
                'branch' => 'TABAN-AMIR', 'days_ago' => 4, 'handled_by' => 'reception1', 'note' => 'با بیمار تماس گرفته شد و نوبت مناسب هماهنگ شد.',
            ],
            [
                'name' => 'علی محمدی', 'phone' => '09113000006', 'email' => null,
                'subject' => 'سؤال درباره سنجش تراکم استخوان', 'status' => 'read',
                'message' => 'سلام، برای سنجش تراکم استخوان (DEXA) آیا باید داروی کلسیم را قطع کنم؟ نسخه پزشک لازم است؟',
                'branch' => 'TABAN-AMIR', 'days_ago' => 5, 'handled_by' => 'reception2', 'note' => 'راهنمایی آمادگی و لزوم همراه داشتن نسخه اعلام شد.',
            ],
            [
                'name' => 'نرگس شریفی', 'phone' => '09113000007', 'email' => null,
                'subject' => 'ارسال جواب تصویربرداری از طریق سامانه', 'status' => 'read',
                'message' => 'سلام، جواب ام‌آر‌آی زانوی من آماده است؟ چطور می‌توانم از سامانه دریافتش کنم؟',
                'branch' => 'TABAN-DARYA', 'days_ago' => 6, 'handled_by' => 'reception1', 'note' => 'وضعیت انتشار جواب بررسی شد.',
            ],
            [
                'name' => 'سعید اکبری', 'phone' => '09113000008', 'email' => null,
                'subject' => 'گزارش مشکل تعطیلی شعبه', 'status' => 'replied',
                'message' => 'سلام، امروز شعبه جاده دریا تعطیل بود. لطفاً ساعات کاری شعبه‌ها را اعلام کنید تا نوبت‌گیری درست انجام شود.',
                'branch' => 'TABAN-DARYA', 'days_ago' => 3, 'handled_by' => 'manager',
                'note' => 'ساعات کاری اعلام و برای تعطیلی عذرخواهی شد.', 'replied_after_hours' => 4,
            ],
            [
                'name' => 'الهام موسوی', 'phone' => '09113000009', 'email' => 'e.mousavi@gmail.com',
                'subject' => 'هماهنگی همکاری با کلینیک', 'status' => 'replied',
                'message' => 'سلام، مدیر یک مطب تخصصی هستم و برای ارسال بیماران برای ام‌آر‌آی و سی‌تی‌اسکن درخواست هماهنگی دارم.',
                'branch' => 'TABAN-AMIR', 'days_ago' => 7, 'handled_by' => 'manager',
                'note' => 'شماره تماس مدیریت ثبت و در ساعات اداری پاسخ داده شد.', 'replied_after_hours' => 6,
            ],
            [
                'name' => 'محمد قاسمی', 'phone' => '09113000010', 'email' => null,
                'subject' => 'سؤال درباره هزینه پانوراما دندان', 'status' => 'replied',
                'message' => 'سلام، هزینه پانوراما (OPG) چقدر است و آیا بدون نسخه پزشک هم انجام می‌شود؟',
                'branch' => 'TABAN-AMIR', 'days_ago' => 9, 'handled_by' => 'reception2',
                'note' => 'هزینه و امکان انجام بدون نسخه اعلام شد.', 'replied_after_hours' => 2,
            ],
            [
                'name' => 'سمیرا رحیمی', 'phone' => '09113000011', 'email' => null,
                'subject' => 'پیگیری استرداد وجه لغو نوبت', 'status' => 'archived',
                'message' => 'سلام، نوبت من لغو شد. لطفاً وضعیت بازگشت بیعانه را بررسی کنید.',
                'branch' => 'TABAN-DARYA', 'days_ago' => 14, 'handled_by' => 'finance',
                'note' => 'استرداد ثبت و به بیمار اطلاع داده شد؛ پیام بایگانی شد.',
            ],
            [
                'name' => 'کامران یوسفی', 'phone' => '09113000012', 'email' => null,
                'subject' => 'پرسش تکراری درباره ساعات کاری', 'status' => 'archived',
                'message' => 'سلام، ساعات کاری شعبه امیرمازندرانی تا چه ساعتی است؟',
                'branch' => 'TABAN-AMIR', 'days_ago' => 18, 'handled_by' => 'reception1',
                'note' => 'پاسخ داده شد و پیام بایگانی شد.',
            ],
        ];

        foreach ($messages as $row) {
            $branch = $this->branches[$row['branch']] ?? null;
            $handler = $row['handled_by'] ? ($this->staff[$row['handled_by']] ?? null) : null;
            $createdAt = $this->now->copy()->subDays($row['days_ago'])->subHours(2 + $row['days_ago'] % 5);
            $repliedAt = $row['status'] === 'replied' && isset($row['replied_after_hours'])
                ? $createdAt->copy()->addHours($row['replied_after_hours'])
                : null;

            if ($repliedAt !== null && $repliedAt->gt($this->now)) {
                $repliedAt = $this->now->copy()->subMinutes(30);
            }

            /** @var ContactMessage $message */
            $message = ContactMessage::query()->updateOrCreate(
                [
                    'phone' => $row['phone'],
                    'subject' => $row['subject'],
                ],
                [
                    'clinic_branch_id' => $branch?->id,
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'message' => $row['message'],
                    'status' => $row['status'],
                    'handled_by_staff_user_id' => $handler?->id,
                    'staff_note' => $row['note'],
                    'replied_at' => $repliedAt,
                ]
            );

            DB::table('contact_messages')->where('id', $message->id)->update([
                'created_at' => $createdAt,
                'updated_at' => $repliedAt ?? $createdAt,
            ]);

            $this->contactMessages[$row['subject']] = $message;
        }
    }

    // ---------------------------------------------------------------------
    // External integrations (مهر HIS/PACS/RIS planned + Zarinpal + Kavenegar)
    // ---------------------------------------------------------------------

    private function seedExternalIntegrations(): void
    {
        $this->integrations = [];

        $definitions = [
            'mehr' => [
                'system_name' => 'مهر',
                'integration_type' => 'HIS/PACS/RIS',
                'base_url' => null,
                'is_enabled' => false,
                'settings' => [
                    'status' => 'planned',
                    'note' => 'اتصال سامانه مهر (HIS/PACS/RIS) هنوز راه‌اندازی نشده و در انتظار تحویل مستندات API است.',
                ],
                'secret_encrypted' => null,
                'last_success_at' => null,
            ],
            'zarinpal' => [
                'system_name' => 'زرین‌پال',
                'integration_type' => 'payment',
                'base_url' => 'https://sandbox.zarinpal.com',
                'is_enabled' => true,
                'settings' => [
                    'mode' => 'sandbox',
                    'merchant_id' => 'sandbox-demo-taban',
                    'callback_path' => '/panel/payments/callback',
                ],
                'secret_encrypted' => null,
                'last_success_at' => $this->now->copy()->subHours(1),
            ],
            'kavenegar' => [
                'system_name' => 'کاوه‌نگار',
                'integration_type' => 'sms',
                'base_url' => 'https://api.kavenegar.com/v1',
                'is_enabled' => true,
                'settings' => [
                    'sender' => '10004346',
                    'mode' => 'demo',
                    'templates' => ['appointment_confirmed', 'otp_login', 'appointment_reminder_24h', 'result_ready'],
                ],
                'secret_encrypted' => null,
                'last_success_at' => $this->now->copy()->subMinutes(25),
            ],
        ];

        foreach ($definitions as $key => $row) {
            /** @var ExternalIntegration $integration */
            $integration = ExternalIntegration::query()->updateOrCreate(
                ['system_name' => $row['system_name']],
                [
                    'integration_type' => $row['integration_type'],
                    'base_url' => $row['base_url'],
                    'is_enabled' => $row['is_enabled'],
                    'settings' => $row['settings'],
                    'secret_encrypted' => $row['secret_encrypted'],
                    'last_success_at' => $row['last_success_at'],
                ]
            );

            $this->integrations[$key] = $integration;
        }

        DB::table('integration_logs')->where('external_reference', 'like', 'DEMO-INT-%')->delete();

        $logs = [
            ['integration' => 'mehr', 'direction' => 'outbound', 'event' => 'patient.sync', 'status' => 'pending', 'error' => null, 'request' => ['scheduled' => true, 'count' => 70, 'note' => 'همگام‌سازی بیماران با سامانه مهر پس از راه‌اندازی'], 'response' => null, 'hours_ago' => 1],
            ['integration' => 'mehr', 'direction' => 'outbound', 'event' => 'imaging_report.push', 'status' => 'failed', 'error' => 'اتصال به سامانه مهر برقرار نشد — در انتظار راه‌اندازی', 'request' => ['count' => 1, 'report' => 'demo'], 'response' => null, 'hours_ago' => 3],
            ['integration' => 'mehr', 'direction' => 'inbound', 'event' => 'worklist.fetch', 'status' => 'failed', 'error' => 'سرویس مهر فعال نیست', 'request' => null, 'response' => null, 'hours_ago' => 5],
            ['integration' => 'zarinpal', 'direction' => 'outbound', 'event' => 'payment.request', 'status' => 'success', 'error' => null, 'request' => ['amount' => 5500000, 'currency' => 'IRR'], 'response' => ['code' => 100, 'authority' => 'A000000000000000000000000000000000001'], 'hours_ago' => 2],
            ['integration' => 'zarinpal', 'direction' => 'inbound', 'event' => 'payment.verify', 'status' => 'success', 'error' => null, 'request' => ['authority' => 'A000000000000000000000000000000000001'], 'response' => ['code' => 100, 'ref_id' => '310000017'], 'hours_ago' => 1],
            ['integration' => 'zarinpal', 'direction' => 'inbound', 'event' => 'payment.verify', 'status' => 'failed', 'error' => 'تراکنش ناموفق یا لغو شده توسط کاربر', 'request' => ['authority' => 'A000000000000000000000000000000000002'], 'response' => ['code' => -51], 'hours_ago' => 6],
            ['integration' => 'kavenegar', 'direction' => 'outbound', 'event' => 'sms.send', 'status' => 'success', 'error' => null, 'request' => ['receptor' => '09112350000', 'template' => 'appointment_confirmed'], 'response' => ['status' => 5, 'messageid' => '879001234'], 'hours_ago' => 2],
            ['integration' => 'kavenegar', 'direction' => 'outbound', 'event' => 'sms.send', 'status' => 'success', 'error' => null, 'request' => ['receptor' => '09122350000', 'template' => 'result_ready'], 'response' => ['status' => 5, 'messageid' => '879001235'], 'hours_ago' => 4],
            ['integration' => 'kavenegar', 'direction' => 'outbound', 'event' => 'sms.send', 'status' => 'failed', 'error' => 'اعتبار پنل پیامک کافی نیست', 'request' => ['receptor' => '09012350000', 'template' => 'appointment_reminder_24h'], 'response' => ['status' => 418], 'hours_ago' => 8],
        ];

        foreach ($logs as $position => $row) {
            $integration = $this->integrations[$row['integration']] ?? null;

            if ($integration === null) {
                continue;
            }

            $createdAt = $this->now->copy()->subHours($row['hours_ago'])->subMinutes(7 + $position * 3);
            $processedAt = $row['status'] === 'pending' ? null : $createdAt->copy()->addSeconds(2);

            $log = new IntegrationLog();
            $log->forceFill([
                'external_integration_id' => $integration->id,
                'direction' => $row['direction'],
                'event' => $row['event'],
                'external_reference' => 'DEMO-INT-' . str_pad((string) ($position + 1), 4, '0', STR_PAD_LEFT),
                'status' => $row['status'],
                'request_payload' => $row['request'],
                'response_payload' => $row['response'],
                'error_message' => $row['error'],
                'processed_at' => $processedAt,
            ]);
            $log->created_at = $createdAt;
            $log->updated_at = $processedAt ?? $createdAt;
            $log->save();
        }
    }

    // ---------------------------------------------------------------------
    // Audit logs (real actions + rich old/new JSON for the diff table)
    // ---------------------------------------------------------------------

    /**
     * @param array<int, Appointment> $list
     */
    private function pickAppointment(array $statuses, int $position): ?Appointment
    {
        $pool = [];

        foreach ($statuses as $status) {
            foreach ($this->appointmentsByStatus[$status] ?? [] as $appointment) {
                $pool[] = $appointment;
            }
        }

        if ($pool === []) {
            return null;
        }

        return $pool[$position % count($pool)];
    }

    private function seedAuditLogs(): void
    {
        // Remove only our own demo audit rows (identified by the hidden marker in user_agent)
        DB::table('audit_logs')->where('user_agent', 'like', '%' . self::AUDIT_MARKER . '%')->delete();

        $agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 | ' . self::AUDIT_MARKER;

        $logs = [];

        $staffActor = fn (string $key): ?StaffUser => $this->staff[$key] ?? null;

        $completed = $this->pickAppointment(['completed'], 0);
        $confirmed = $this->pickAppointment(['confirmed'], 0);
        $awaiting = $this->pickAppointment(['awaiting_call'], 0);
        $cancelled = $this->pickAppointment(['cancelled'], 0);
        $future = $this->pickAppointment(['confirmed', 'awaiting_call'], 2);
        $todayAppt = $this->appointments[110] ?? $completed;
        $patient1 = $this->patients[0];
        $patient2 = $this->patients[1];
        $patient3 = $this->patients[2];

        $apptSamples = array_slice($this->appointmentsByStatus['completed'] ?? [], 0, 6);
        $confirmedSamples = array_slice($this->appointmentsByStatus['confirmed'] ?? [], 0, 6);
        $cancelledSamples = array_slice($this->appointmentsByStatus['cancelled'] ?? [], 0, 3);
        $awaitingSamples = array_slice($this->appointmentsByStatus['awaiting_call'] ?? [], 0, 3);

        $paymentSamples = array_values(array_filter($this->paymentRecords, static fn (array $p): bool => $p['status'] === 'paid'));

        // --- staff.login (4) ---
        foreach (['admin', 'manager', 'reception1', 'finance'] as $pos => $key) {
            $actor = $staffActor($key);
            $logs[] = [
                'action' => 'staff.login',
                'staff' => $actor,
                'patient' => null,
                'auditable_type' => StaffUser::class,
                'auditable_id' => $actor?->id,
                'old' => null,
                'new' => [
                    'last_login_at' => $this->now->copy()->subHours(2 + $pos * 3)->toDateTimeString(),
                    'remember' => false,
                ],
            ];
        }

        // --- staff.logout (1) ---
        $logs[] = [
            'action' => 'staff.logout',
            'staff' => $staffActor('reception1'),
            'patient' => null,
            'auditable_type' => StaffUser::class,
            'auditable_id' => $staffActor('reception1')?->id,
            'old' => null,
            'new' => ['logged_out_at' => $this->now->copy()->subHours(4)->toDateTimeString()],
        ];

        // --- staff.login_failed (1) ---
        $logs[] = [
            'action' => 'staff.login_failed',
            'staff' => null,
            'patient' => null,
            'auditable_type' => StaffUser::class,
            'auditable_id' => null,
            'old' => null,
            'new' => ['phone' => '09111000007', 'reason' => 'رمز عبور نادرست'],
        ];

        // --- appointment.created (4) ---
        foreach ($apptSamples as $pos => $appt) {
            if ($pos >= 4) {
                break;
            }
            $logs[] = [
                'action' => 'appointment.created',
                'staff' => $staffActor($pos % 2 === 0 ? 'reception1' : 'reception2'),
                'patient' => Patient::query()->find($appt->patient_id),
                'auditable_type' => Appointment::class,
                'auditable_id' => $appt->id,
                'old' => null,
                'new' => [
                    'appointment_id' => $appt->id,
                    'booking_code' => $appt->booking_code,
                    'patient_id' => $appt->patient_id,
                    'service_id' => $appt->service_id,
                    'status' => 'confirmed',
                    'booking_source' => $appt->booking_source,
                    'starts_at' => optional($appt->starts_at)->toDateTimeString(),
                ],
            ];
        }

        // --- appointment.status_changed (6) ---
        $statusChanges = [
            ['completed', 'confirmed', 'checked_in', 'پذیرش حضوری بیمار'],
            ['completed', 'checked_in', 'completed', 'اتمام تصویربرداری و ثبت گزارش'],
            ['in_progress', 'confirmed', 'checked_in', 'پذیرش حضوری بیمار'],
            ['checked_in', 'checked_in', 'in_progress', 'آغاز تصویربرداری'],
            ['completed', 'checked_in', 'completed', 'اتمام تصویربرداری'],
            ['confirmed', 'awaiting_call', 'confirmed', 'تأیید تلفنی نوبت توسط پذیرش'],
        ];

        foreach ($statusChanges as $pos => [$statusBucket, $oldStatus, $newStatus, $note]) {
            $appt = $this->pickAppointment([$statusBucket], $pos);
            if ($appt === null) {
                continue;
            }
            $logs[] = [
                'action' => 'appointment.status_changed',
                'staff' => $staffActor($pos % 3 === 0 ? 'tech1' : ($pos % 3 === 1 ? 'reception1' : 'reception2')),
                'patient' => Patient::query()->find($appt->patient_id),
                'auditable_type' => Appointment::class,
                'auditable_id' => $appt->id,
                'old' => ['status' => $oldStatus],
                'new' => [
                    'appointment_id' => $appt->id,
                    'status' => $newStatus,
                    'note' => $note,
                ],
            ];
        }

        // --- appointment.phone_call_confirmed (3) ---
        foreach ($awaitingSamples as $pos => $appt) {
            $logs[] = [
                'action' => 'appointment.phone_call_confirmed',
                'staff' => $staffActor('reception1'),
                'patient' => Patient::query()->find($appt->patient_id),
                'auditable_type' => Appointment::class,
                'auditable_id' => $appt->id,
                'old' => [
                    'status' => 'awaiting_call',
                    'phone_call_completed' => false,
                ],
                'new' => [
                    'appointment_id' => $appt->id,
                    'status' => 'confirmed',
                    'phone_call_completed' => true,
                    'phone_call_completed_at' => $this->now->copy()->subHours(1 + $pos)->toDateTimeString(),
                ],
            ];
        }

        // --- appointment.cancelled (3) ---
        foreach ($cancelledSamples as $pos => $appt) {
            $logs[] = [
                'action' => 'appointment.cancelled',
                'staff' => $staffActor($pos % 2 === 0 ? 'reception1' : 'manager'),
                'patient' => Patient::query()->find($appt->patient_id),
                'auditable_type' => Appointment::class,
                'auditable_id' => $appt->id,
                'old' => [
                    'status' => 'confirmed',
                    'cancelled_at' => null,
                ],
                'new' => [
                    'appointment_id' => $appt->id,
                    'status' => 'cancelled',
                    'cancelled_at' => optional($appt->cancelled_at)->toDateTimeString(),
                    'cancellation_reason' => $appt->cancellation_reason,
                ],
            ];
        }

        // --- payment.recorded (3) ---
        foreach (array_slice($paymentSamples, 0, 3) as $pos => $pay) {
            $appt = $this->appointments[$pay['appointment_index']] ?? null;
            $logs[] = [
                'action' => 'payment.recorded',
                'staff' => $staffActor($pos % 2 === 0 ? 'reception1' : 'finance'),
                'patient' => $appt ? Patient::query()->find($appt->patient_id) : null,
                'auditable_type' => Payment::class,
                'auditable_id' => $pay['id'],
                'old' => null,
                'new' => [
                    'payment_id' => $pay['id'],
                    'appointment_id' => $pay['appointment_id'],
                    'amount' => $pay['amount'],
                    'currency' => 'IRR',
                    'payment_method' => $pay['method'],
                    'type' => $pay['type'],
                    'status' => 'paid',
                    'paid_at' => $pay['paid_at']?->toDateTimeString(),
                ],
            ];
        }

        // --- refund.created (2) ---
        $refunds = Refund::query()->orderBy('id')->limit(2)->get();
        foreach ($refunds as $pos => $refund) {
            $payment = Payment::query()->find($refund->payment_id);
            $appt = $payment ? Appointment::query()->find($payment->appointment_id) : null;
            $logs[] = [
                'action' => 'refund.created',
                'staff' => $staffActor('finance'),
                'patient' => $appt ? Patient::query()->find($appt->patient_id) : null,
                'auditable_type' => Refund::class,
                'auditable_id' => $refund->id,
                'old' => null,
                'new' => [
                    'refund_id' => $refund->id,
                    'payment_id' => $refund->payment_id,
                    'amount' => (float) $refund->amount,
                    'status' => $refund->status instanceof RefundStatus ? $refund->status->value : (string) $refund->status,
                    'reason' => $refund->reason,
                ],
            ];
        }

        // --- medical_record.created (2) ---
        foreach (array_slice($this->medicalRecords, 0, 2) as $pos => $record) {
            $logs[] = [
                'action' => 'medical_record.created',
                'staff' => $staffActor('doc_mri'),
                'patient' => Patient::query()->find($record['patient_id']),
                'auditable_type' => MedicalRecord::class,
                'auditable_id' => $record['id'],
                'old' => null,
                'new' => [
                    'medical_record_id' => $record['id'],
                    'appointment_id' => $record['appointment_id'],
                    'record_type' => 'report',
                    'title' => $record['title'],
                    'is_visible_to_patient' => false,
                ],
            ];
        }

        // --- medical_record.published (3) ---
        $publishedList = array_values(array_filter($this->medicalRecords, static fn (array $r): bool => $r['published']));
        foreach (array_slice($publishedList, 0, 3) as $pos => $record) {
            $logs[] = [
                'action' => 'medical_record.published',
                'staff' => $staffActor($pos % 2 === 0 ? 'doc_mri' : 'doc_ct'),
                'patient' => Patient::query()->find($record['patient_id']),
                'auditable_type' => MedicalRecord::class,
                'auditable_id' => $record['id'],
                'old' => [
                    'is_visible_to_patient' => false,
                    'published_at' => null,
                ],
                'new' => [
                    'medical_record_id' => $record['id'],
                    'is_visible_to_patient' => true,
                    'published_at' => $this->jdatetime($record['recorded_at']->copy()->addHours(1)),
                    'published_by_staff_user_id' => $staffActor('doc_mri')?->id,
                ],
            ];
        }

        // --- patient.created (2) ---
        foreach ([$patient1, $patient2] as $pos => $patient) {
            $logs[] = [
                'action' => 'patient.created',
                'staff' => $staffActor('reception1'),
                'patient' => $patient,
                'auditable_type' => Patient::class,
                'auditable_id' => $patient->id,
                'old' => null,
                'new' => [
                    'patient_id' => $patient->id,
                    'patient_code' => $patient->patient_code,
                    'first_name' => $patient->first_name,
                    'last_name' => $patient->last_name,
                    'phone' => $patient->phone,
                    'national_code' => $patient->national_code,
                    'city' => $patient->city,
                ],
            ];
        }

        // --- patient.updated (2) ---
        $logs[] = [
            'action' => 'patient.updated',
            'staff' => $staffActor('reception2'),
            'patient' => $patient3,
            'auditable_type' => Patient::class,
            'auditable_id' => $patient3->id,
            'old' => [
                'phone' => $patient3->phone,
                'city' => 'نکا',
                'address' => 'مازندران، نکا، خیابان امام، پلاک ۱۲',
            ],
            'new' => [
                'patient_id' => $patient3->id,
                'phone' => $patient3->phone,
                'city' => $patient3->city,
                'address' => $patient3->address,
            ],
        ];
        $logs[] = [
            'action' => 'patient.updated',
            'staff' => $staffActor('reception1'),
            'patient' => $this->patients[4],
            'auditable_type' => Patient::class,
            'auditable_id' => $this->patients[4]->id,
            'old' => [
                'general_notes' => null,
            ],
            'new' => [
                'patient_id' => $this->patients[4]->id,
                'general_notes' => 'سابقه فشار خون بالا — هماهنگی با پزشک انجام شد',
            ],
        ];

        // --- service.updated (2) with price/duration diff ---
        $mriBrain = $this->services['MRI-BRAIN'];
        $usAbd = $this->services['US-ABD'];
        $logs[] = [
            'action' => 'service.updated',
            'staff' => $staffActor('manager'),
            'patient' => null,
            'auditable_type' => Service::class,
            'auditable_id' => $mriBrain->id,
            'old' => [
                'price' => 25000000.0,
                'deposit_amount' => 4000000.0,
                'duration_minutes' => 30,
                'online_discount_percent' => null,
                'is_active' => true,
                'online_booking_enabled' => true,
            ],
            'new' => [
                'service_id' => $mriBrain->id,
                'code' => 'MRI-BRAIN',
                'price' => (float) $mriBrain->price,
                'deposit_amount' => (float) $mriBrain->deposit_amount,
                'duration_minutes' => (int) $mriBrain->duration_minutes,
                'online_discount_percent' => $mriBrain->online_discount_percent,
                'is_active' => true,
                'online_booking_enabled' => true,
            ],
        ];
        $logs[] = [
            'action' => 'service.updated',
            'staff' => $staffActor('manager'),
            'patient' => null,
            'auditable_type' => Service::class,
            'auditable_id' => $usAbd->id,
            'old' => [
                'price' => 9500000.0,
                'deposit_amount' => 2000000.0,
                'duration_minutes' => 20,
                'is_active' => true,
            ],
            'new' => [
                'service_id' => $usAbd->id,
                'code' => 'US-ABD',
                'price' => (float) $usAbd->price,
                'deposit_amount' => (float) $usAbd->deposit_amount,
                'duration_minutes' => (int) $usAbd->duration_minutes,
                'is_active' => true,
            ],
        ];

        // --- service.toggled (1) ---
        $logs[] = [
            'action' => 'service.toggled',
            'staff' => $staffActor('manager'),
            'patient' => null,
            'auditable_type' => Service::class,
            'auditable_id' => $usAbd->id,
            'old' => ['is_active' => false],
            'new' => ['service_id' => $usAbd->id, 'is_active' => true],
        ];

        // --- device.toggled (1) ---
        $device = $this->devices['DEV-AM-BMD1'];
        $logs[] = [
            'action' => 'device.toggled',
            'staff' => $staffActor('manager'),
            'patient' => null,
            'auditable_type' => Device::class,
            'auditable_id' => $device->id,
            'old' => ['is_active' => true],
            'new' => ['device_id' => $device->id, 'is_active' => true],
        ];

        // --- doctor.bookable_toggled (1) ---
        $inactiveDoctor = $this->doctorProfiles['doc_inactive'];
        $logs[] = [
            'action' => 'doctor.bookable_toggled',
            'staff' => $staffActor('manager'),
            'patient' => null,
            'auditable_type' => DoctorProfile::class,
            'auditable_id' => $inactiveDoctor->id,
            'old' => ['is_bookable' => true],
            'new' => ['doctor_profile_id' => $inactiveDoctor->id, 'is_bookable' => false],
        ];

        // --- staff.active_toggled (1) ---
        $tech2 = $staffActor('tech2');
        $logs[] = [
            'action' => 'staff.active_toggled',
            'staff' => $staffActor('admin'),
            'patient' => null,
            'auditable_type' => StaffUser::class,
            'auditable_id' => $tech2?->id,
            'old' => ['is_active' => false],
            'new' => ['staff_user_id' => $tech2?->id, 'is_active' => true],
        ];

        // --- staff.roles_updated (1) ---
        $reception2 = $staffActor('reception2');
        $logs[] = [
            'action' => 'staff.roles_updated',
            'staff' => $staffActor('admin'),
            'patient' => null,
            'auditable_type' => StaffUser::class,
            'auditable_id' => $reception2?->id,
            'old' => ['roles' => ['receptionist']],
            'new' => ['staff_user_id' => $reception2?->id, 'roles' => ['receptionist']],
        ];

        // --- working_hour.created (1) ---
        $workingHourId = (int) DB::table('working_hours')->value('id');
        $logs[] = [
            'action' => 'working_hour.created',
            'staff' => $staffActor('manager'),
            'patient' => null,
            'auditable_type' => WorkingHour::class,
            'auditable_id' => $workingHourId,
            'old' => null,
            'new' => [
                'working_hour_id' => $workingHourId,
                'clinic_branch_id' => $this->branches['TABAN-DARYA']->id,
                'weekday' => 6,
                'starts_at' => '09:00',
                'ends_at' => '21:00',
                'is_active' => true,
            ],
        ];

        // --- schedule_exception.created (1) ---
        $exceptionReason = 'شیفت ویژه جمعه — شعبه جاده دریا';
        $exceptionId = $this->exceptionIds[$exceptionReason] ?? (int) DB::table('schedule_exceptions')->value('id');
        $logs[] = [
            'action' => 'schedule_exception.created',
            'staff' => $staffActor('manager'),
            'patient' => null,
            'auditable_type' => ScheduleException::class,
            'auditable_id' => $exceptionId,
            'old' => null,
            'new' => [
                'schedule_exception_id' => $exceptionId,
                'clinic_branch_id' => $this->branches['TABAN-DARYA']->id,
                'exception_date' => $this->today->toDateString(),
                'starts_at' => '09:00',
                'ends_at' => '20:00',
                'type' => 'extra_hours',
                'reason' => $exceptionReason,
            ],
        ];

        // --- settings.updated (1) ---
        $logs[] = [
            'action' => 'settings.updated',
            'staff' => $staffActor('admin'),
            'patient' => null,
            'auditable_type' => ClinicSetting::class,
            'auditable_id' => (int) DB::table('clinic_settings')->where('key', 'online_booking_discount_percent')->value('id'),
            'old' => ['online_booking_discount_percent' => '15'],
            'new' => ['online_booking_discount_percent' => '20'],
        ];

        // --- blog_post.created (1), blog_post.published (1) ---
        $firstPost = $this->blogPosts['راهنمای-آمادگی-برای-ام-آر-آی-مغز'] ?? null;
        if ($firstPost !== null) {
            $logs[] = [
                'action' => 'blog_post.created',
                'staff' => $staffActor('content'),
                'patient' => null,
                'auditable_type' => BlogPost::class,
                'auditable_id' => $firstPost->id,
                'old' => null,
                'new' => ['blog_post_id' => $firstPost->id, 'title' => $firstPost->title, 'slug' => $firstPost->slug, 'status' => 'draft'],
            ];
            $logs[] = [
                'action' => 'blog_post.published',
                'staff' => $staffActor('content'),
                'patient' => null,
                'auditable_type' => BlogPost::class,
                'auditable_id' => $firstPost->id,
                'old' => ['status' => 'draft', 'published_at' => null],
                'new' => ['blog_post_id' => $firstPost->id, 'status' => 'published', 'published_at' => optional($firstPost->published_at)->toDateTimeString()],
            ];
        }

        // --- contact_message.status_updated (1) ---
        $contact = $this->contactMessages['ارسال جواب تصویربرداری از طریق سامانه'] ?? null;
        if ($contact !== null) {
            $logs[] = [
                'action' => 'contact_message.status_updated',
                'staff' => $staffActor('reception1'),
                'patient' => null,
                'auditable_type' => ContactMessage::class,
                'auditable_id' => $contact->id,
                'old' => ['status' => 'new', 'handled_by_staff_user_id' => null],
                'new' => ['status' => 'read', 'handled_by_staff_user_id' => $staffActor('reception1')?->id, 'staff_note' => 'وضعیت انتشار جواب بررسی شد.'],
            ];
        }

        // --- insurance.toggled (1) ---
        $asiaId = $this->insurers['ASIA'];
        $logs[] = [
            'action' => 'insurance.toggled',
            'staff' => $staffActor('manager'),
            'patient' => null,
            'auditable_type' => InsuranceCompany::class,
            'auditable_id' => $asiaId,
            'old' => ['is_active' => true],
            'new' => ['insurance_company_id' => $asiaId, 'is_active' => false],
        ];

        // --- cancellation_policy.toggled (1) ---
        $legacyPolicy = CancellationPolicy::query()->where('name', 'بازگشت ۵۰ درصدی (سیاست قدیمی)')->first();
        if ($legacyPolicy !== null) {
            $logs[] = [
                'action' => 'cancellation_policy.toggled',
                'staff' => $staffActor('manager'),
                'patient' => null,
                'auditable_type' => CancellationPolicy::class,
                'auditable_id' => $legacyPolicy->id,
                'old' => ['is_active' => true],
                'new' => ['cancellation_policy_id' => $legacyPolicy->id, 'is_active' => false],
            ];
        }

        // --- discount.created (2) ---
        foreach (['nowruz10', 'mri15'] as $discountKey) {
            $discount = $this->discounts[$discountKey] ?? null;
            if ($discount === null) {
                continue;
            }
            $logs[] = [
                'action' => 'discount.created',
                'staff' => $staffActor('manager'),
                'patient' => null,
                'auditable_type' => Discount::class,
                'auditable_id' => $discount->id,
                'old' => null,
                'new' => [
                    'discount_id' => $discount->id,
                    'name' => $discount->name,
                    'code' => $discount->code,
                    'applies_to' => $discount->applies_to,
                    'discount_type' => $discount->discount_type,
                    'value' => (float) $discount->value,
                    'is_active' => (bool) $discount->is_active,
                ],
            ];
        }

        // --- device_maintenance.created (2) ---
        $maintenance = DeviceMaintenanceRecord::query()->orderBy('id')->limit(2)->get();
        foreach ($maintenance as $record) {
            $logs[] = [
                'action' => 'device_maintenance.created',
                'staff' => $staffActor('tech1'),
                'patient' => null,
                'auditable_type' => DeviceMaintenanceRecord::class,
                'auditable_id' => $record->id,
                'old' => null,
                'new' => [
                    'device_maintenance_record_id' => $record->id,
                    'device_id' => $record->device_id,
                    'type' => $record->type,
                    'title' => $record->title,
                    'starts_at' => optional($record->starts_at)->toDateTimeString(),
                    'ends_at' => optional($record->ends_at)->toDateTimeString(),
                    'status' => $record->status instanceof DeviceMaintenanceStatus ? $record->status->value : (string) $record->status,
                ],
            ];
        }

        // --- branch.toggled (1) ---
        $amirId = $this->branches['TABAN-AMIR']->id;
        $logs[] = [
            'action' => 'branch.toggled',
            'staff' => $staffActor('admin'),
            'patient' => null,
            'auditable_type' => ClinicBranch::class,
            'auditable_id' => $amirId,
            'old' => ['is_active' => true],
            'new' => ['clinic_branch_id' => $amirId, 'is_active' => true],
        ];

        $total = count($logs);

        foreach ($logs as $index => $definition) {
            // Spread newest first: index 0 = 45 minutes ago, each next ~3.5 hours older.
            $at = $this->now->copy()->subMinutes(45 + $index * 213);

            $log = new AuditLog();
            $log->forceFill([
                'staff_user_id' => $definition['staff']?->id,
                'patient_id' => $definition['patient']?->id,
                'action' => $definition['action'],
                'auditable_type' => $definition['auditable_type'],
                'auditable_id' => $definition['auditable_id'],
                'ip_address' => '192.168.1.' . (20 + ($index * 7) % 60),
                'user_agent' => $agent,
                'old_values' => $definition['old'],
                'new_values' => $definition['new'],
            ]);
            $log->created_at = $at;
            $log->save();
        }

        $this->command?->line('  - لاگ حسابرسی: ' . $total . ' ردیف');
    }

    // ---------------------------------------------------------------------
    // Console summary
    // ---------------------------------------------------------------------

    private function printSummary(): void
    {
        if ($this->command === null) {
            return;
        }

        $counts = [
            'insurers' => DB::table('insurance_companies')->count(),
            'cancellation_policies' => DB::table('cancellation_policies')->count(),
            'services' => DB::table('services')->count(),
            'devices' => DB::table('devices')->count(),
            'maintenance' => DB::table('device_maintenance_records')->count(),
            'staff' => DB::table('staff_users')->count(),
            'doctors' => DB::table('doctor_profiles')->count(),
            'working_hours' => DB::table('working_hours')->count(),
            'schedule_exceptions' => DB::table('schedule_exceptions')->count(),
            'form_templates' => DB::table('form_templates')->count(),
            'form_questions' => DB::table('form_questions')->count(),
            'discounts' => DB::table('discounts')->count(),
            'patients' => DB::table('patients')->count(),
            'patient_insurances' => DB::table('patient_insurances')->count(),
            'appointments' => DB::table('appointments')->count(),
            'status_histories' => DB::table('appointment_status_histories')->count(),
            'form_answers' => DB::table('appointment_form_answers')->count(),
            'payments' => DB::table('payments')->count(),
            'refunds' => DB::table('refunds')->count(),
            'discount_redemptions' => DB::table('discount_redemptions')->count(),
            'medical_records' => DB::table('medical_records')->count(),
            'notification_templates' => DB::table('notification_templates')->count(),
            'notification_logs' => DB::table('notification_logs')->count(),
            'blog_posts' => DB::table('blog_posts')->count(),
            'contact_messages' => DB::table('contact_messages')->count(),
            'external_integrations' => DB::table('external_integrations')->count(),
            'integration_logs' => DB::table('integration_logs')->count(),
            'audit_logs' => DB::table('audit_logs')->count(),
        ];

        $this->command->newLine();
        $this->command->info('==============================================================');
        $this->command->info('  TABAN DemoDataSeeder — پایان موفق');
        $this->command->info('==============================================================');
        $this->command->line('خلاصه رکوردهای دیتابیس:');

        foreach ($counts as $table => $count) {
            $this->command->line('  - ' . str_pad($table, 26) . $count);
        }

        $this->command->newLine();
        $this->command->info('حساب‌های نمونه پنل مدیران (فقط برای محیط تست/لوکال — رمز عبور همه: ' . self::DEMO_PASSWORD . ')');
        $this->command->line('  مدیر کل:        admin@tabanclinic.ir  | 09111000001');
        $this->command->line('  مدیر اجرایی:    manager@tabanclinic.ir | 09111000002');
        $this->command->line('  پذیرش:          reception1@tabanclinic.ir | 09111000003');
        $this->command->line('  پذیرش ۲:        reception2@tabanclinic.ir | 09111000004');
        $this->command->line('  تکنسین:         tech1@tabanclinic.ir | 09111000005');
        $this->command->line('  مالی:           finance@tabanclinic.ir | 09111000007');
        $this->command->line('  ادمین محتوا:    content@tabanclinic.ir | 09111000008');
        $this->command->line('  پزشکان:         dr.rezaei@tabanclinic.ir | dr.kazemi@tabanclinic.ir | ... (09111000009 تا 09111000016)');
        $this->command->line('  آدرس ورود:      ' . url('/admin/login'));
        $this->command->newLine();
        $this->command->warn('این داده‌ها کاملاً آزمایشی هستند و فقط برای محیط توسعه/تست ساخته شده‌اند.');
        $this->command->warn('رمز عبور Taban@1405 پیش از هر استقرار واقعی باید تغییر کند یا حساب‌های دمو حذف شوند.');
    }
}
