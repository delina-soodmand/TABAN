<?php

use App\Http\Controllers\Admin\AppointmentController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\Auth\StaffLoginController;
use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\CancellationPolicyController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RoleAccessController;
use App\Http\Controllers\Admin\ExportController;
use App\Http\Controllers\Admin\DiscountController;
use App\Http\Controllers\Admin\CalendarController;
use App\Http\Controllers\Admin\DeviceController;
use App\Http\Controllers\Admin\DoctorController;
use App\Http\Controllers\Admin\FormController;
use App\Http\Controllers\Admin\InsuranceController;
use App\Http\Controllers\Admin\IntegrationController;
use App\Http\Controllers\Admin\MedicalRecordController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PatientController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| TABAN Admin Panel Routes (Phase 1 slice 2 + Phase 2 + schedules CRUD, FULL replacement)
|--------------------------------------------------------------------------
| 61 routes from Phase 1 (slice 1 + slice 2) + 2 Phase 2 routes
| (admin.appointments.create, admin.appointments.store)
| + 5 schedules CRUD routes (taban-schedules-crud: working-hours store/toggle/destroy
|   and exceptions store/destroy) = 68 routes.
|
| This file replaces the earlier routes/admin.php and is loaded from
| routes/web.php with a single line:
|
|   require __DIR__.'/admin.php';
|
| Because it is required from inside routes/web.php, every route below gets
| the "web" middleware group (session, cookies, CSRF protection).
|
| All slice 1 routes (login/logout/dashboard/appointments) are preserved
| with the exact same names and URIs. Slice 2 adds:
|   - topbar search                admin.search
|   - patients CRUD                admin.patients.*
|   - medical records + files      admin.medical-records.*
|   - payments + refunds           admin.payments.*
|   - every remaining sidebar page admin.forms/services/doctors/devices/
|                                  schedules/branches/insurances/
|                                  cancellation-policies/posts/
|                                  contact-messages/staff/notifications/
|                                  integrations/audit-logs/settings
|
| Phase 2 adds:
|   - GET  /admin/appointments/create   admin.appointments.create
|   - POST /admin/appointments          admin.appointments.store
|     (both gated by staff.permission:appointments.create and declared
|      BEFORE /admin/appointments/{appointment})
|
| taban-schedules-crud adds (all under /admin/schedules, gated by
| staff.permission:schedules.manage, all declared BEFORE any wildcard):
|   - POST   /admin/schedules/working-hours                      admin.schedules.working-hours.store
|   - PATCH  /admin/schedules/working-hours/{workingHour}/toggle admin.schedules.working-hours.toggle
|   - DELETE /admin/schedules/working-hours/{workingHour}        admin.schedules.working-hours.destroy
|   - POST   /admin/schedules/exceptions                         admin.schedules.exceptions.store
|   - DELETE /admin/schedules/exceptions/{exception}             admin.schedules.exceptions.destroy
|
| The "staff.permission" alias is registered in bootstrap/app.php (Phase 0)
| and checks: staff guard is signed in + is_active + OR-ed permissions.
| Every permission name below comes from database/seeders/PermissionSeeder.php.
*/

Route::prefix('admin')->name('admin.')->group(function (): void {
    // ---------- Guest staff: login page ----------
    Route::middleware('guest:staff')->group(function (): void {
        Route::get('/login', [StaffLoginController::class, 'showLoginForm'])
            ->name('login');

        Route::post('/login', [StaffLoginController::class, 'login'])
            ->middleware('throttle:10,1')
            ->name('login.submit');
    });

    // ---------- Authenticated + active staff ----------
    Route::middleware(['auth:staff', 'staff.permission'])->group(function (): void {
        Route::post('/logout', [StaffLoginController::class, 'logout'])
            ->name('logout');

        // Dashboard stays on /admin/dashboard (NOT /admin — public/admin/ is a real folder).
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');

        // ---------- Topbar global search ----------
        Route::get('/search', [SearchController::class, 'index'])
            ->middleware('staff.permission:appointments.view|patients.view|imaging_results.view')
            ->name('search');

        // ---------- Appointments (list, calendar, create, detail, slip, reschedule, actions) ----------
        Route::get('/appointments', [AppointmentController::class, 'index'])
            ->middleware('staff.permission:appointments.view')
            ->name('appointments.index');

        // Static routes BEFORE /appointments/{appointment}
        Route::get('/appointments/calendar', [CalendarController::class, 'index'])
            ->middleware('staff.permission:appointments.view')
            ->name('appointments.calendar');

        Route::get('/appointments/create', [AppointmentController::class, 'create'])
            ->middleware('staff.permission:appointments.create')
            ->name('appointments.create');

        Route::post('/appointments', [AppointmentController::class, 'store'])
            ->middleware('staff.permission:appointments.create')
            ->name('appointments.store');

        Route::get('/appointments/{appointment}', [AppointmentController::class, 'show'])
            ->whereNumber('appointment')
            ->middleware('staff.permission:appointments.view')
            ->name('appointments.show');

        Route::get('/appointments/{appointment}/slip', [AppointmentController::class, 'slip'])
            ->whereNumber('appointment')
            ->middleware('staff.permission:appointments.view')
            ->name('appointments.slip');

        Route::patch('/appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])
            ->whereNumber('appointment')
            ->middleware('staff.permission:appointments.manage')
            ->name('appointments.reschedule');

        Route::patch('/appointments/{appointment}/confirm-call', [AppointmentController::class, 'confirmCall'])
            ->whereNumber('appointment')
            ->middleware('staff.permission:appointments.manage')
            ->name('appointments.confirm-call');

        Route::patch('/appointments/{appointment}/status', [AppointmentController::class, 'updateStatus'])
            ->whereNumber('appointment')
            ->middleware('staff.permission:appointments.manage')
            ->name('appointments.status');

        Route::patch('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])
            ->whereNumber('appointment')
            ->middleware('staff.permission:appointments.cancel')
            ->name('appointments.cancel');

        // ---------- Patients ----------
        Route::get('/patients', [PatientController::class, 'index'])
            ->middleware('staff.permission:patients.view')
            ->name('patients.index');

        Route::get('/patients/create', [PatientController::class, 'create'])
            ->middleware('staff.permission:patients.manage')
            ->name('patients.create');

        Route::post('/patients', [PatientController::class, 'store'])
            ->middleware('staff.permission:patients.manage')
            ->name('patients.store');

        Route::get('/patients/{patient}', [PatientController::class, 'show'])
            ->whereNumber('patient')
            ->middleware('staff.permission:patients.view')
            ->name('patients.show');

        Route::get('/patients/{patient}/edit', [PatientController::class, 'edit'])
            ->whereNumber('patient')
            ->middleware('staff.permission:patients.manage')
            ->name('patients.edit');

        Route::patch('/patients/{patient}', [PatientController::class, 'update'])
            ->whereNumber('patient')
            ->middleware('staff.permission:patients.manage')
            ->name('patients.update');

        // ---------- Medical records / imaging results ----------
        Route::get('/medical-records', [MedicalRecordController::class, 'index'])
            ->middleware('staff.permission:imaging_results.view')
            ->name('medical-records.index');

        Route::get('/medical-records/create', [MedicalRecordController::class, 'create'])
            ->middleware('staff.permission:imaging_results.upload')
            ->name('medical-records.create');

        Route::post('/medical-records', [MedicalRecordController::class, 'store'])
            ->middleware('staff.permission:imaging_results.upload')
            ->name('medical-records.store');

        Route::get('/medical-records/files/{medicalRecordFile}/download', [MedicalRecordController::class, 'download'])
            ->whereNumber('medicalRecordFile')
            ->middleware('staff.permission:imaging_results.view')
            ->name('medical-records.files.download');

        Route::get('/medical-records/{medicalRecord}', [MedicalRecordController::class, 'show'])
            ->whereNumber('medicalRecord')
            ->middleware('staff.permission:imaging_results.view')
            ->name('medical-records.show');

        Route::post('/medical-records/{medicalRecord}/files', [MedicalRecordController::class, 'storeFiles'])
            ->whereNumber('medicalRecord')
            ->middleware('staff.permission:imaging_results.upload')
            ->name('medical-records.files.store');

        Route::patch('/medical-records/{medicalRecord}/publish', [MedicalRecordController::class, 'publish'])
            ->whereNumber('medicalRecord')
            ->middleware('staff.permission:imaging_results.publish')
            ->name('medical-records.publish');

        Route::patch('/medical-records/{medicalRecord}/unpublish', [MedicalRecordController::class, 'unpublish'])
            ->whereNumber('medicalRecord')
            ->middleware('staff.permission:imaging_results.publish')
            ->name('medical-records.unpublish');

        // Real clinic rules: two-stage result workflow (stage 1 images → stage 2 report)
        // and extending the 7-day patient download window.
        Route::patch('/medical-records/{medicalRecord}/images-ready', [MedicalRecordController::class, 'markImagesReady'])
            ->whereNumber('medicalRecord')
            ->middleware('staff.permission:imaging_results.upload|imaging_results.publish')
            ->name('medical-records.images-ready');

        Route::patch('/medical-records/{medicalRecord}/report-ready', [MedicalRecordController::class, 'markReportReady'])
            ->whereNumber('medicalRecord')
            ->middleware('staff.permission:imaging_results.upload|imaging_results.publish')
            ->name('medical-records.report-ready');

        Route::patch('/medical-records/{medicalRecord}/extend-download', [MedicalRecordController::class, 'extendDownload'])
            ->whereNumber('medicalRecord')
            ->middleware('staff.permission:imaging_results.publish')
            ->name('medical-records.extend-download');

        // ---------- Payments, receipts & refunds ----------
        Route::get('/payments', [PaymentController::class, 'index'])
            ->middleware('staff.permission:payments.view')
            ->name('payments.index');

        Route::get('/payments/create', [PaymentController::class, 'create'])
            ->middleware('staff.permission:payments.record')
            ->name('payments.create');

        Route::post('/payments', [PaymentController::class, 'store'])
            ->middleware('staff.permission:payments.record')
            ->name('payments.store');

        Route::get('/payments/{payment}', [PaymentController::class, 'show'])
            ->whereNumber('payment')
            ->middleware('staff.permission:payments.view')
            ->name('payments.show');

        Route::get('/payments/{payment}/receipt', [PaymentController::class, 'receipt'])
            ->whereNumber('payment')
            ->middleware('staff.permission:payments.view')
            ->name('payments.receipt');

        Route::post('/payments/{payment}/refunds', [PaymentController::class, 'storeRefund'])
            ->whereNumber('payment')
            ->middleware('staff.permission:refunds.manage')
            ->name('payments.refunds.store');

        Route::patch('/refunds/{refund}', [PaymentController::class, 'updateRefund'])
            ->whereNumber('refund')
            ->middleware('staff.permission:refunds.manage')
            ->name('payments.refunds.update');

        // ---------- Discounts & coupons (full CRUD) ----------
        Route::get('/discounts', [DiscountController::class, 'index'])
            ->middleware('staff.permission:settings.manage|services.manage|payments.view')
            ->name('discounts.index');

        Route::get('/discounts/create', [DiscountController::class, 'create'])
            ->middleware('staff.permission:settings.manage|services.manage')
            ->name('discounts.create');

        Route::post('/discounts', [DiscountController::class, 'store'])
            ->middleware('staff.permission:settings.manage|services.manage')
            ->name('discounts.store');

        Route::get('/discounts/{discount}', [DiscountController::class, 'show'])
            ->whereNumber('discount')
            ->middleware('staff.permission:settings.manage|services.manage|payments.view')
            ->name('discounts.show');

        Route::get('/discounts/{discount}/edit', [DiscountController::class, 'edit'])
            ->whereNumber('discount')
            ->middleware('staff.permission:settings.manage|services.manage')
            ->name('discounts.edit');

        Route::put('/discounts/{discount}', [DiscountController::class, 'update'])
            ->whereNumber('discount')
            ->middleware('staff.permission:settings.manage|services.manage')
            ->name('discounts.update');

        Route::patch('/discounts/{discount}/toggle-active', [DiscountController::class, 'toggleActive'])
            ->whereNumber('discount')
            ->middleware('staff.permission:settings.manage|services.manage')
            ->name('discounts.toggle-active');

        Route::delete('/discounts/{discount}', [DiscountController::class, 'destroy'])
            ->whereNumber('discount')
            ->middleware('staff.permission:settings.manage|services.manage')
            ->name('discounts.destroy');

        // ---------- Financial & operational reports ----------
        Route::get('/reports', [ReportController::class, 'index'])
            ->middleware('staff.permission:payments.view|appointments.view')
            ->name('reports.index');

        // ---------- CSV/Excel exports ----------
        Route::get('/exports/appointments', [ExportController::class, 'appointments'])
            ->middleware('staff.permission:appointments.view')
            ->name('exports.appointments');

        Route::get('/exports/payments', [ExportController::class, 'payments'])
            ->middleware('staff.permission:payments.view')
            ->name('exports.payments');

        Route::get('/exports/insurances', [ExportController::class, 'insurances'])
            ->middleware('staff.permission:insurances.manage|patients.view')
            ->name('exports.insurances');

        Route::get('/exports/audit-logs', [ExportController::class, 'auditLogs'])
            ->middleware('staff.permission:audit_logs.view')
            ->name('exports.audit-logs');

        // ---------- Forms & questions (full CRUD) ----------
        Route::get('/forms', [FormController::class, 'index'])
            ->middleware('staff.permission:forms.manage')
            ->name('forms.index');

        Route::post('/forms', [FormController::class, 'store'])
            ->middleware('staff.permission:forms.manage')
            ->name('forms.store');

        Route::post('/forms/{formTemplate}/questions', [FormController::class, 'storeQuestion'])
            ->whereNumber('formTemplate')
            ->middleware('staff.permission:forms.manage')
            ->name('forms.questions.store');

        Route::patch('/forms/questions/{formQuestion}', [FormController::class, 'updateQuestion'])
            ->whereNumber('formQuestion')
            ->middleware('staff.permission:forms.manage')
            ->name('forms.questions.update');

        Route::delete('/forms/questions/{formQuestion}', [FormController::class, 'destroyQuestion'])
            ->whereNumber('formQuestion')
            ->middleware('staff.permission:forms.manage')
            ->name('forms.questions.destroy');

        Route::patch('/forms/{formTemplate}', [FormController::class, 'update'])
            ->whereNumber('formTemplate')
            ->middleware('staff.permission:forms.manage')
            ->name('forms.update');

        Route::patch('/forms/{formTemplate}/toggle', [FormController::class, 'toggle'])
            ->whereNumber('formTemplate')
            ->middleware('staff.permission:forms.manage')
            ->name('forms.toggle');

        Route::delete('/forms/{formTemplate}', [FormController::class, 'destroy'])
            ->whereNumber('formTemplate')
            ->middleware('staff.permission:forms.manage')
            ->name('forms.destroy');

        // ---------- Services & categories (full CRUD) ----------
        Route::get('/services', [ServiceController::class, 'index'])
            ->middleware('staff.permission:services.manage')
            ->name('services.index');

        Route::get('/services/create', [ServiceController::class, 'create'])
            ->middleware('staff.permission:services.manage')
            ->name('services.create');

        Route::post('/services', [ServiceController::class, 'store'])
            ->middleware('staff.permission:services.manage')
            ->name('services.store');

        Route::post('/services/categories', [ServiceController::class, 'storeCategory'])
            ->middleware('staff.permission:services.manage')
            ->name('services.categories.store');

        Route::patch('/services/categories/{serviceCategory}', [ServiceController::class, 'updateCategory'])
            ->whereNumber('serviceCategory')
            ->middleware('staff.permission:services.manage')
            ->name('services.categories.update');

        Route::patch('/services/categories/{serviceCategory}/toggle', [ServiceController::class, 'toggleCategory'])
            ->whereNumber('serviceCategory')
            ->middleware('staff.permission:services.manage')
            ->name('services.categories.toggle');

        Route::patch('/services/{service}', [ServiceController::class, 'update'])
            ->whereNumber('service')
            ->middleware('staff.permission:services.manage')
            ->name('services.update');

        Route::patch('/services/{service}/toggle', [ServiceController::class, 'toggle'])
            ->whereNumber('service')
            ->middleware('staff.permission:services.manage')
            ->name('services.toggle');

        Route::delete('/services/{service}', [ServiceController::class, 'destroy'])
            ->whereNumber('service')
            ->middleware('staff.permission:services.manage')
            ->name('services.destroy');

        // ---------- Doctors (full CRUD) ----------
        Route::get('/doctors', [DoctorController::class, 'index'])
            ->middleware('staff.permission:doctors.manage')
            ->name('doctors.index');

        Route::get('/doctors/create', [DoctorController::class, 'create'])
            ->middleware('staff.permission:doctors.manage')
            ->name('doctors.create');

        Route::post('/doctors', [DoctorController::class, 'store'])
            ->middleware('staff.permission:doctors.manage')
            ->name('doctors.store');

        Route::get('/doctors/{doctorProfile}/edit', [DoctorController::class, 'edit'])
            ->whereNumber('doctorProfile')
            ->middleware('staff.permission:doctors.manage')
            ->name('doctors.edit');

        Route::patch('/doctors/{doctorProfile}', [DoctorController::class, 'update'])
            ->whereNumber('doctorProfile')
            ->middleware('staff.permission:doctors.manage')
            ->name('doctors.update');

        Route::patch('/doctors/{doctorProfile}/toggle', [DoctorController::class, 'toggle'])
            ->whereNumber('doctorProfile')
            ->middleware('staff.permission:doctors.manage')
            ->name('doctors.toggle');

        Route::delete('/doctors/{doctorProfile}', [DoctorController::class, 'destroy'])
            ->whereNumber('doctorProfile')
            ->middleware('staff.permission:doctors.manage')
            ->name('doctors.destroy');

        // ---------- Devices & maintenance (full CRUD) ----------
        Route::get('/devices', [DeviceController::class, 'index'])
            ->middleware('staff.permission:devices.manage')
            ->name('devices.index');

        Route::post('/devices', [DeviceController::class, 'store'])
            ->middleware('staff.permission:devices.manage')
            ->name('devices.store');

        // Maintenance routes BEFORE /devices/{device} wildcard
        Route::post('/devices/{device}/maintenance', [DeviceController::class, 'storeMaintenance'])
            ->whereNumber('device')
            ->middleware('staff.permission:devices.maintenance|devices.manage')
            ->name('devices.maintenance.store');

        Route::patch('/devices/maintenance/{maintenanceRecord}/status', [DeviceController::class, 'updateMaintenanceStatus'])
            ->whereNumber('maintenanceRecord')
            ->middleware('staff.permission:devices.maintenance|devices.manage')
            ->name('devices.maintenance.status');

        Route::patch('/devices/{device}', [DeviceController::class, 'update'])
            ->whereNumber('device')
            ->middleware('staff.permission:devices.manage')
            ->name('devices.update');

        Route::patch('/devices/{device}/toggle', [DeviceController::class, 'toggle'])
            ->whereNumber('device')
            ->middleware('staff.permission:devices.manage')
            ->name('devices.toggle');

        Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])
            ->whereNumber('device')
            ->middleware('staff.permission:devices.manage')
            ->name('devices.destroy');

        // ---------- Working hours & schedule exceptions (full CRUD) ----------
        Route::get('/schedules', [ScheduleController::class, 'index'])
            ->middleware('staff.permission:schedules.manage')
            ->name('schedules.index');

        Route::post('/schedules/working-hours', [ScheduleController::class, 'storeWorkingHour'])
            ->middleware('staff.permission:schedules.manage')
            ->name('schedules.working-hours.store');

        Route::patch('/schedules/working-hours/{workingHour}/toggle', [ScheduleController::class, 'toggleWorkingHour'])
            ->whereNumber('workingHour')
            ->middleware('staff.permission:schedules.manage')
            ->name('schedules.working-hours.toggle');

        Route::delete('/schedules/working-hours/{workingHour}', [ScheduleController::class, 'destroyWorkingHour'])
            ->whereNumber('workingHour')
            ->middleware('staff.permission:schedules.manage')
            ->name('schedules.working-hours.destroy');

        Route::post('/schedules/exceptions', [ScheduleController::class, 'storeException'])
            ->middleware('staff.permission:schedules.manage')
            ->name('schedules.exceptions.store');

        Route::delete('/schedules/exceptions/{exception}', [ScheduleController::class, 'destroyException'])
            ->whereNumber('exception')
            ->middleware('staff.permission:schedules.manage')
            ->name('schedules.exceptions.destroy');

        // ---------- Branches (full CRUD) ----------
        Route::get('/branches', [BranchController::class, 'index'])
            ->middleware('staff.permission:branches.manage')
            ->name('branches.index');

        Route::post('/branches', [BranchController::class, 'store'])
            ->middleware('staff.permission:branches.manage')
            ->name('branches.store');

        Route::patch('/branches/{branch}', [BranchController::class, 'update'])
            ->whereNumber('branch')
            ->middleware('staff.permission:branches.manage')
            ->name('branches.update');

        Route::patch('/branches/{branch}/toggle', [BranchController::class, 'toggle'])
            ->whereNumber('branch')
            ->middleware('staff.permission:branches.manage')
            ->name('branches.toggle');

        Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])
            ->whereNumber('branch')
            ->middleware('staff.permission:branches.manage')
            ->name('branches.destroy');

        // ---------- Insurance companies (full CRUD) ----------
        Route::get('/insurances', [InsuranceController::class, 'index'])
            ->middleware('staff.permission:insurances.manage')
            ->name('insurances.index');

        Route::post('/insurances', [InsuranceController::class, 'store'])
            ->middleware('staff.permission:insurances.manage')
            ->name('insurances.store');

        Route::patch('/insurances/{insuranceCompany}', [InsuranceController::class, 'update'])
            ->whereNumber('insuranceCompany')
            ->middleware('staff.permission:insurances.manage')
            ->name('insurances.update');

        Route::patch('/insurances/{insuranceCompany}/toggle', [InsuranceController::class, 'toggle'])
            ->whereNumber('insuranceCompany')
            ->middleware('staff.permission:insurances.manage')
            ->name('insurances.toggle');

        Route::delete('/insurances/{insuranceCompany}', [InsuranceController::class, 'destroy'])
            ->whereNumber('insuranceCompany')
            ->middleware('staff.permission:insurances.manage')
            ->name('insurances.destroy');

        // ---------- Cancellation policies (full CRUD) ----------
        Route::get('/cancellation-policies', [CancellationPolicyController::class, 'index'])
            ->middleware('staff.permission:schedules.manage')
            ->name('cancellation-policies.index');

        Route::post('/cancellation-policies', [CancellationPolicyController::class, 'store'])
            ->middleware('staff.permission:schedules.manage')
            ->name('cancellation-policies.store');

        Route::patch('/cancellation-policies/{cancellationPolicy}', [CancellationPolicyController::class, 'update'])
            ->whereNumber('cancellationPolicy')
            ->middleware('staff.permission:schedules.manage')
            ->name('cancellation-policies.update');

        Route::patch('/cancellation-policies/{cancellationPolicy}/toggle', [CancellationPolicyController::class, 'toggle'])
            ->whereNumber('cancellationPolicy')
            ->middleware('staff.permission:schedules.manage')
            ->name('cancellation-policies.toggle');

        Route::delete('/cancellation-policies/{cancellationPolicy}', [CancellationPolicyController::class, 'destroy'])
            ->whereNumber('cancellationPolicy')
            ->middleware('staff.permission:schedules.manage')
            ->name('cancellation-policies.destroy');

        // ---------- Blog posts ----------
        Route::get('/posts', [BlogPostController::class, 'index'])
            ->middleware('staff.permission:content.manage')
            ->name('posts.index');

        Route::get('/posts/create', [BlogPostController::class, 'create'])
            ->middleware('staff.permission:content.manage')
            ->name('posts.create');

        Route::post('/posts', [BlogPostController::class, 'store'])
            ->middleware('staff.permission:content.manage')
            ->name('posts.store');

        Route::get('/posts/{post}/edit', [BlogPostController::class, 'edit'])
            ->whereNumber('post')
            ->middleware('staff.permission:content.manage')
            ->name('posts.edit');

        Route::patch('/posts/{post}', [BlogPostController::class, 'update'])
            ->whereNumber('post')
            ->middleware('staff.permission:content.manage')
            ->name('posts.update');

        Route::patch('/posts/{post}/toggle-publish', [BlogPostController::class, 'togglePublish'])
            ->whereNumber('post')
            ->middleware('staff.permission:content.manage')
            ->name('posts.toggle-publish');

        // ---------- Contact messages ----------
        Route::get('/contact-messages', [ContactMessageController::class, 'index'])
            ->middleware('staff.permission:content.manage')
            ->name('contact-messages.index');

        Route::patch('/contact-messages/{contactMessage}/status', [ContactMessageController::class, 'updateStatus'])
            ->whereNumber('contactMessage')
            ->middleware('staff.permission:content.manage')
            ->name('contact-messages.status');

        // ---------- Staff, roles & permissions (full CRUD) ----------
        Route::get('/staff', [StaffController::class, 'index'])
            ->middleware('staff.permission:staff.manage|roles.manage')
            ->name('staff.index');

        Route::get('/staff/create', [StaffController::class, 'create'])
            ->middleware('staff.permission:staff.manage')
            ->name('staff.create');

        Route::post('/staff', [StaffController::class, 'store'])
            ->middleware('staff.permission:staff.manage')
            ->name('staff.store');

        Route::get('/staff/{staffUser}/edit', [StaffController::class, 'edit'])
            ->whereNumber('staffUser')
            ->middleware('staff.permission:staff.manage')
            ->name('staff.edit');

        Route::patch('/staff/{staffUser}', [StaffController::class, 'update'])
            ->whereNumber('staffUser')
            ->middleware('staff.permission:staff.manage')
            ->name('staff.update');

        Route::patch('/staff/{staffUser}/roles', [StaffController::class, 'updateRoles'])
            ->whereNumber('staffUser')
            ->middleware('staff.permission:roles.manage')
            ->name('staff.roles.update');

        Route::patch('/staff/{staffUser}/toggle-active', [StaffController::class, 'toggleActive'])
            ->whereNumber('staffUser')
            ->middleware('staff.permission:staff.manage')
            ->name('staff.toggle-active');

        // ---------- Super Admin only: managers management & role-permission matrix ----------
        // Every route below is additionally guarded by EnsureSuperAdmin::class
        // (staff guard + is_active + hasRole('admin')) — bootstrap/app.php untouched.
        Route::get('/roles', [RoleAccessController::class, 'index'])
            ->middleware(EnsureSuperAdmin::class)
            ->name('roles.index');

        Route::post('/roles/admins', [RoleAccessController::class, 'storeAdmin'])
            ->middleware(EnsureSuperAdmin::class)
            ->name('roles.admins.store');

        Route::post('/roles/admins/promote', [RoleAccessController::class, 'promoteAdmin'])
            ->middleware(EnsureSuperAdmin::class)
            ->name('roles.admins.promote');

        Route::delete('/roles/admins/{staffUser}', [RoleAccessController::class, 'demoteAdmin'])
            ->whereNumber('staffUser')
            ->middleware(EnsureSuperAdmin::class)
            ->name('roles.admins.demote');

        Route::patch('/roles/{role}/permissions', [RoleAccessController::class, 'updateRolePermissions'])
            ->whereNumber('role')
            ->middleware(EnsureSuperAdmin::class)
            ->name('roles.permissions.update');

        // ---------- Notifications (SMS templates + logs) ----------
        Route::get('/notifications', [NotificationController::class, 'index'])
            ->middleware('staff.permission:notifications.manage')
            ->name('notifications.index');

        // ---------- External integrations (PACS / SMS / ...) ----------
        Route::get('/integrations', [IntegrationController::class, 'index'])
            ->middleware('staff.permission:integrations.manage')
            ->name('integrations.index');

        // ---------- Audit logs ----------
        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->middleware('staff.permission:audit_logs.view')
            ->name('audit-logs.index');

        // ---------- Clinic settings ----------
        Route::get('/settings', [SettingController::class, 'index'])
            ->middleware('staff.permission:settings.manage')
            ->name('settings.index');

        Route::patch('/settings', [SettingController::class, 'update'])
            ->middleware('staff.permission:settings.manage')
            ->name('settings.update');
    });
});
