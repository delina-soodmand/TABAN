# TABAN — Complete Merged Bundle (Base: `main` @ `45633de`)

This single archive merges **ALL** completed TABAN work on top of `delina-soodmand/TABAN` `main` (`45633de`):
- DB upgrade migrations & `docs/db-upgrades.md`
- Seeders (8 files, including real clinic branches `TABAN-DARYA` & `TABAN-AMIR`, 7 roles, permissions, optional `SampleBookingSeeder`)
- Phase 0 (dual auth guards `staff`/`patient`, `Asia/Tehran`/`fa`, `private` disk, updated models + 4 new models, `EnsureStaffPermission`)
- Phase 1 Admin Panel (Slices 1 & 2, Master Blade, all 29+ views, **68 routes** including full Working Hours & Schedule Exceptions CRUD)
- Phase 2 Patient Panel (`routes/patient.php` — **22 routes**: OTP login with shared-phone disambiguation, 4-step booking wizard, 15m slot hold, server-side 20% online discount, Zarinpal v4 + local sandbox, signed private downloads, profile/insurances, `appointments:release-holds`)
- **Fix 1:** Laravel 13 eager-load `TypeError` fix across 12 Admin controllers (37 fixes)
- **Fix 2:** Booking overlap fix (always checks `service_id` capacity + doctor/device), `hasPatientOverlap()` across all branches/services, `Patient` + `Service` `lockForUpdate()` in consistent order, double-submit guard, and offline self-contained Jalali date picker (`public/admin/js/jalali-picker.js`, `jalali-picker.css`, pure-PHP fallback in `JalaliDate.php`)
- **Fix 3:** Full `/admin/schedules` CRUD (`working-hours` store/toggle/destroy + `exceptions` store/destroy, `DB::table()->insertGetId()` for MySQL strict mode)
- **Fix 4:** `sadegh19b/laravel-persian-validation ^2.1` wired up (already in `composer.json` — `config/persian-validation.php` with `convert_persian_numbers => true`, `PersianDigits`, `persian_alpha`, `ir_mobile:zero`, `ir_phone:true`, `ir_national_id` + repeated-digit rejection & 8–9 digit padding, Jalali/Gregorian birth dates, console encoding guard in `taban:make-admin`)

## Extract, Run & Push (on `main` @ `45633de`)
1. Extract this archive straight onto the repo root (replacing matching files). **All real `.js` extensions are already intact** (`public/admin/js/admin.js`, `public/patient/js/patient.js`, `public/admin/js/jalali-picker.js`).
2. Replace/update `routes/web.php` (remove the default `welcome` route):
```php
<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/frontend/taban-home/index.html');
require base_path('routes/admin.php');
require base_path('routes/patient.php');
```
3. Ensure `.env` has `APP_KEY`, DB settings, `PAYMENT_GATEWAY=zarinpal`, `PAYMENT_SANDBOX=true`, `BOOKING_HOLD_MINUTES=15`, `BOOKING_SLOT_STEP_MINUTES=30`, `BOOKING_HORIZON_DAYS=7`, `BOOKING_DEFAULT_HOURS_FALLBACK=true`.
4. Run:
```bash
php artisan optimize:clear
php artisan migrate --force
php artisan db:seed --force
php artisan db:seed --class=ClinicBranchSeeder --force
# optional sample services & hours:
php artisan db:seed --class=SampleBookingSeeder --force
php artisan route:list --path=admin   # expect 68 routes
php artisan route:list --path=panel   # expect 22 routes
php artisan view:cache && php artisan view:clear
```
5. **DO NOT commit `.env`!** Commit and push to `main` (or a feature branch) and share the new commit SHA.

## Archive Summary
- Total files (including this README): **148**
- Admin routes: **68** · Patient routes: **22**
- No nested zips, no `.js.txt`, no `.env`.
- Static verification only in build environment (PHP/Node CLI not installed here).

## File List (with source layer)
- `app/Console/Commands/CreateAdminStaff.php` _(from `persian-validation`)_
- `app/Console/Commands/ReleaseExpiredHolds.php` _(from `phase2-patient`)_
- `app/Http/Controllers/Admin/AppointmentController.php` _(from `booking-fixes`)_
- `app/Http/Controllers/Admin/AuditLogController.php` _(from `admin-eager-load-fix`)_
- `app/Http/Controllers/Admin/Auth/StaffLoginController.php` _(from `phase1-admin`)_
- `app/Http/Controllers/Admin/BlogPostController.php` _(from `phase1-admin-slice2`)_
- `app/Http/Controllers/Admin/BranchController.php` _(from `phase1-admin-slice2`)_
- `app/Http/Controllers/Admin/CancellationPolicyController.php` _(from `phase1-admin-slice2`)_
- `app/Http/Controllers/Admin/Concerns/InteractsWithAdminPanel.php` _(from `phase1-admin`)_
- `app/Http/Controllers/Admin/ContactMessageController.php` _(from `admin-eager-load-fix`)_
- `app/Http/Controllers/Admin/DashboardController.php` _(from `phase1-admin`)_
- `app/Http/Controllers/Admin/DeviceController.php` _(from `admin-eager-load-fix`)_
- `app/Http/Controllers/Admin/DoctorController.php` _(from `admin-eager-load-fix`)_
- `app/Http/Controllers/Admin/FormController.php` _(from `admin-eager-load-fix`)_
- `app/Http/Controllers/Admin/InsuranceController.php` _(from `phase1-admin-slice2`)_
- `app/Http/Controllers/Admin/IntegrationController.php` _(from `phase1-admin-slice2`)_
- `app/Http/Controllers/Admin/MedicalRecordController.php` _(from `admin-eager-load-fix`)_
- `app/Http/Controllers/Admin/NotificationController.php` _(from `admin-eager-load-fix`)_
- `app/Http/Controllers/Admin/PatientController.php` _(from `persian-validation`)_
- `app/Http/Controllers/Admin/PaymentController.php` _(from `admin-eager-load-fix`)_
- `app/Http/Controllers/Admin/ScheduleController.php` _(from `schedules-crud`)_
- `app/Http/Controllers/Admin/SearchController.php` _(from `admin-eager-load-fix`)_
- `app/Http/Controllers/Admin/ServiceController.php` _(from `phase1-admin-slice2`)_
- `app/Http/Controllers/Admin/SettingController.php` _(from `phase1-admin-slice2`)_
- `app/Http/Controllers/Admin/StaffController.php` _(from `phase1-admin-slice2`)_
- `app/Http/Controllers/Patient/AppointmentBookingController.php` _(from `booking-fixes`)_
- `app/Http/Controllers/Patient/AppointmentController.php` _(from `phase2-patient`)_
- `app/Http/Controllers/Patient/Auth/OtpLoginController.php` _(from `persian-validation`)_
- `app/Http/Controllers/Patient/DashboardController.php` _(from `phase2-patient`)_
- `app/Http/Controllers/Patient/MedicalRecordController.php` _(from `phase2-patient`)_
- `app/Http/Controllers/Patient/PatientInsuranceController.php` _(from `phase2-patient`)_
- `app/Http/Controllers/Patient/PaymentCallbackController.php` _(from `phase2-patient`)_
- `app/Http/Controllers/Patient/PaymentController.php` _(from `phase2-patient`)_
- `app/Http/Controllers/Patient/ProfileController.php` _(from `persian-validation`)_
- `app/Http/Middleware/EnsurePatientSessionCurrent.php` _(from `phase2-patient`)_
- `app/Http/Middleware/EnsureStaffPermission.php` _(from `phase1-admin`)_
- `app/Models/Appointment.php` _(from `phase0`)_
- `app/Models/AuditLog.php` _(from `phase0`)_
- `app/Models/BlogPost.php` _(from `phase0`)_
- `app/Models/ContactMessage.php` _(from `phase0`)_
- `app/Models/Discount.php` _(from `phase0`)_
- `app/Models/DiscountRedemption.php` _(from `phase0`)_
- `app/Models/FormTemplate.php` _(from `phase0`)_
- `app/Models/MedicalRecord.php` _(from `phase0`)_
- `app/Models/Patient.php` _(from `phase0`)_
- `app/Models/Payment.php` _(from `phase0`)_
- `app/Models/Service.php` _(from `phase0`)_
- `app/Models/StaffUser.php` _(from `phase0`)_
- `app/Providers/AppServiceProvider.php` _(from `phase2-patient`)_
- `app/Services/Booking/AppointmentPresenter.php` _(from `phase2-patient`)_
- `app/Services/Booking/OnlineDiscountCalculator.php` _(from `phase2-patient`)_
- `app/Services/Booking/SlotAvailability.php` _(from `booking-fixes`)_
- `app/Services/Payments/PaymentGatewayManager.php` _(from `phase2-patient`)_
- `app/Support/BookingCode.php` _(from `phase2-patient`)_
- `app/Support/JalaliDate.php` _(from `booking-fixes`)_
- `app/Support/Money.php` _(from `phase2-patient`)_
- `app/Support/PatientSession.php` _(from `phase2-patient`)_
- `app/Support/PersianDigits.php` _(from `persian-validation`)_
- `bootstrap/app.php` _(from `phase2-patient`)_
- `config/app.php` _(from `phase0`)_
- `config/auth.php` _(from `phase0`)_
- `config/booking.php` _(from `phase2-patient`)_
- `config/filesystems.php` _(from `phase0`)_
- `config/payment.php` _(from `phase2-patient`)_
- `config/persian-validation.php` _(from `persian-validation`)_
- `config/sanctum.php` _(from `phase0`)_
- `database/migrations/2026_01_02_000001_add_booking_discount_and_referral_fields.php` _(from `db-upgrades`)_
- `database/migrations/2026_01_02_000002_enhance_payments_medical_records_and_audit_logs.php` _(from `db-upgrades`)_
- `database/migrations/2026_01_02_000003_create_discounts_and_coupons_tables.php` _(from `db-upgrades`)_
- `database/migrations/2026_01_02_000004_create_blog_posts_and_contact_messages_tables.php` _(from `db-upgrades`)_
- `database/seeders/ClinicBranchSeeder.php` _(from `branches-update`)_
- `database/seeders/ClinicSettingSeeder.php` _(from `seeders`)_
- `database/seeders/DatabaseSeeder.php` _(from `seeders`)_
- `database/seeders/DiscountSeeder.php` _(from `seeders`)_
- `database/seeders/PermissionSeeder.php` _(from `seeders`)_
- `database/seeders/RolePermissionSeeder.php` _(from `seeders`)_
- `database/seeders/RoleSeeder.php` _(from `seeders`)_
- `database/seeders/SampleBookingSeeder.php` _(from `phase2-patient`)_
- `docs/TABAN-PROGRESS-REPORT-2026-12-31.md` _(from `docs`)_
- `docs/taban-panels-checklist.md` _(from `docs`)_
- `public/admin/css/admin.css` _(from `admin-blade`)_
- `public/admin/css/jalali-picker.css` _(from `booking-fixes`)_
- `public/admin/js/admin.js` _(from `admin-blade`)_
- `public/admin/js/jalali-picker.js` _(from `booking-fixes`)_
- `public/patient/css/patient.css` _(from `patient-blade`)_
- `public/patient/js/patient.js` _(from `patient-blade`)_
- `resources/views/admin/auth/login.blade.php` _(from `phase1-admin`)_
- `resources/views/admin/components/kpi-card.blade.php` _(from `admin-blade`)_
- `resources/views/admin/components/status-badge.blade.php` _(from `admin-blade`)_
- `resources/views/admin/layouts/master.blade.php` _(from `admin-blade`)_
- `resources/views/admin/pages/appointments/create.blade.php` _(from `booking-fixes`)_
- `resources/views/admin/pages/appointments/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/appointments/show.blade.php` _(from `phase1-admin`)_
- `resources/views/admin/pages/audit-logs/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/branches/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/cancellation-policies/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/contact-messages/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/dashboard.blade.php` _(from `admin-blade`)_
- `resources/views/admin/pages/devices/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/doctors/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/forms/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/insurances/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/integrations/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/medical-records/create.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/medical-records/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/medical-records/show.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/notifications/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/patients/_form.blade.php` _(from `persian-validation`)_
- `resources/views/admin/pages/patients/create.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/patients/edit.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/patients/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/patients/show.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/payments/create.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/payments/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/payments/show.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/posts/_form.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/posts/create.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/posts/edit.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/posts/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/schedules/index.blade.php` _(from `schedules-crud`)_
- `resources/views/admin/pages/search/results.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/services/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/settings/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/pages/staff/index.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/partials/alerts.blade.php` _(from `admin-blade`)_
- `resources/views/admin/partials/sidebar.blade.php` _(from `phase1-admin-slice2`)_
- `resources/views/admin/partials/topbar.blade.php` _(from `phase1-admin`)_
- `resources/views/patient/appointments/create.blade.php` _(from `booking-fixes`)_
- `resources/views/patient/appointments/index.blade.php` _(from `patient-blade`)_
- `resources/views/patient/auth/login.blade.php` _(from `phase2-patient`)_
- `resources/views/patient/auth/verify.blade.php` _(from `phase2-patient`)_
- `resources/views/patient/components/prep-card.blade.php` _(from `patient-blade`)_
- `resources/views/patient/components/status-badge.blade.php` _(from `patient-blade`)_
- `resources/views/patient/dashboard.blade.php` _(from `patient-blade`)_
- `resources/views/patient/layouts/auth.blade.php` _(from `phase2-patient`)_
- `resources/views/patient/layouts/master.blade.php` _(from `patient-blade`)_
- `resources/views/patient/partials/alerts.blade.php` _(from `patient-blade`)_
- `resources/views/patient/partials/header.blade.php` _(from `patient-blade`)_
- `resources/views/patient/partials/nav.blade.php` _(from `patient-blade`)_
- `resources/views/patient/payments/index.blade.php` _(from `patient-blade`)_
- `resources/views/patient/payments/result.blade.php` _(from `phase2-patient`)_
- `resources/views/patient/payments/sandbox.blade.php` _(from `phase2-patient`)_
- `resources/views/patient/profile/index.blade.php` _(from `patient-blade`)_
- `resources/views/patient/records/index.blade.php` _(from `patient-blade`)_
- `routes/admin.php` _(from `schedules-crud`)_
- `routes/console.php` _(from `phase2-patient`)_
- `routes/patient.php` _(from `phase2-patient`)_
