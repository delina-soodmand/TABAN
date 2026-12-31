<?php

use App\Http\Controllers\Admin\AppointmentController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\Auth\StaffLoginController;
use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\CancellationPolicyController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\DashboardController;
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
            ->name('login.submit');
    });

    // ---------- Authenticated + active staff ----------
    Route::middleware(['auth:staff', 'staff.permission'])->group(function (): void {
        Route::post('/logout', [StaffLoginController::class, 'logout'])
            ->name('logout');

        // Slice 1: dashboard stays on /admin/dashboard (NOT /admin — public/admin/ is a real folder).
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');

        // ---------- Topbar global search ----------
        Route::get('/search', [SearchController::class, 'index'])
            ->middleware('staff.permission:appointments.view|patients.view|imaging_results.view')
            ->name('search');

        // ---------- Appointments (slice 1 + Phase 2: manual create/store) ----------
        Route::get('/appointments', [AppointmentController::class, 'index'])
            ->middleware('staff.permission:appointments.view')
            ->name('appointments.index');

        // Phase 2: new appointment flow (the "+ ثبت نوبت جدید" button on dashboard).
        // Both routes must be declared BEFORE /appointments/{appointment}.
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

        // ---------- Payments & refunds ----------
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

        Route::post('/payments/{payment}/refunds', [PaymentController::class, 'storeRefund'])
            ->whereNumber('payment')
            ->middleware('staff.permission:refunds.manage')
            ->name('payments.refunds.store');

        Route::patch('/refunds/{refund}', [PaymentController::class, 'updateRefund'])
            ->whereNumber('refund')
            ->middleware('staff.permission:refunds.manage')
            ->name('payments.refunds.update');

        // ---------- Forms (read-only list + questions) ----------
        Route::get('/forms', [FormController::class, 'index'])
            ->middleware('staff.permission:forms.manage')
            ->name('forms.index');

        // ---------- Services & categories ----------
        Route::get('/services', [ServiceController::class, 'index'])
            ->middleware('staff.permission:services.manage')
            ->name('services.index');

        Route::patch('/services/{service}', [ServiceController::class, 'update'])
            ->whereNumber('service')
            ->middleware('staff.permission:services.manage')
            ->name('services.update');

        Route::patch('/services/{service}/toggle', [ServiceController::class, 'toggle'])
            ->whereNumber('service')
            ->middleware('staff.permission:services.manage')
            ->name('services.toggle');

        // ---------- Doctors ----------
        Route::get('/doctors', [DoctorController::class, 'index'])
            ->middleware('staff.permission:doctors.manage')
            ->name('doctors.index');

        Route::patch('/doctors/{doctorProfile}/toggle', [DoctorController::class, 'toggle'])
            ->whereNumber('doctorProfile')
            ->middleware('staff.permission:doctors.manage')
            ->name('doctors.toggle');

        // ---------- Devices & maintenance ----------
        Route::get('/devices', [DeviceController::class, 'index'])
            ->middleware('staff.permission:devices.manage')
            ->name('devices.index');

        Route::patch('/devices/{device}/toggle', [DeviceController::class, 'toggle'])
            ->whereNumber('device')
            ->middleware('staff.permission:devices.manage')
            ->name('devices.toggle');

        // ---------- Working hours & schedule exceptions (full CRUD: taban-schedules-crud) ----------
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

        // ---------- Branches ----------
        Route::get('/branches', [BranchController::class, 'index'])
            ->middleware('staff.permission:branches.manage')
            ->name('branches.index');

        Route::patch('/branches/{branch}/toggle', [BranchController::class, 'toggle'])
            ->whereNumber('branch')
            ->middleware('staff.permission:branches.manage')
            ->name('branches.toggle');

        // ---------- Insurance companies ----------
        Route::get('/insurances', [InsuranceController::class, 'index'])
            ->middleware('staff.permission:insurances.manage')
            ->name('insurances.index');

        Route::patch('/insurances/{insuranceCompany}/toggle', [InsuranceController::class, 'toggle'])
            ->whereNumber('insuranceCompany')
            ->middleware('staff.permission:insurances.manage')
            ->name('insurances.toggle');

        // ---------- Cancellation policies ----------
        Route::get('/cancellation-policies', [CancellationPolicyController::class, 'index'])
            ->middleware('staff.permission:schedules.manage')
            ->name('cancellation-policies.index');

        Route::patch('/cancellation-policies/{cancellationPolicy}/toggle', [CancellationPolicyController::class, 'toggle'])
            ->whereNumber('cancellationPolicy')
            ->middleware('staff.permission:schedules.manage')
            ->name('cancellation-policies.toggle');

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

        // ---------- Staff, roles & permissions ----------
        Route::get('/staff', [StaffController::class, 'index'])
            ->middleware('staff.permission:staff.manage|roles.manage')
            ->name('staff.index');

        Route::patch('/staff/{staffUser}/roles', [StaffController::class, 'updateRoles'])
            ->whereNumber('staffUser')
            ->middleware('staff.permission:roles.manage')
            ->name('staff.roles.update');

        Route::patch('/staff/{staffUser}/toggle-active', [StaffController::class, 'toggleActive'])
            ->whereNumber('staffUser')
            ->middleware('staff.permission:staff.manage')
            ->name('staff.toggle-active');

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
