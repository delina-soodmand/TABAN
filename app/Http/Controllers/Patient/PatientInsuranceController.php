<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\InsuranceCompany;
use App\Models\Patient;
use App\Models\PatientInsurance;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Patient's saved insurances (add / delete).
 *
 * Files (insurance card image) go to the PRIVATE disk with a UUID filename and
 * are never exposed through a public URL. Deleting re-checks ownership and
 * returns 404 for other patients' rows.
 */
class PatientInsuranceController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        /** @var Patient $patient */
        $patient = Auth::guard('patient')->user();

        $request->merge([
            'valid_until' => PersianDigits::toLatin(trim((string) $request->input('valid_until', ''))),
        ]);

        $validated = $request->validate([
            'insurance_company_id' => ['required', 'integer'],
            'policy_number' => ['required', 'string', 'max:100'],
            'insured_person_name' => ['nullable', 'string', 'max:190'],
            'valid_until' => ['nullable', 'string', 'max:20'],
            'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'is_primary' => ['nullable', 'boolean'],
        ], [
            'insurance_company_id.required' => 'شرکت بیمه را انتخاب کنید.',
            'policy_number.required' => 'شماره بیمه‌نامه را وارد کنید.',
            'policy_number.max' => 'شماره بیمه‌نامه حداکثر ۱۰۰ کاراکتر است.',
            'document.mimes' => 'فایل بیمه‌نامه باید PDF یا JPG/PNG باشد.',
            'document.max' => 'حجم فایل بیمه‌نامه حداکثر ۵ مگابایت است.',
        ]);

        $company = InsuranceCompany::query()
            ->where('is_active', true)
            ->whereKey($validated['insurance_company_id'])
            ->first();

        if ($company === null) {
            throw ValidationException::withMessages(['insurance_company_id' => 'شرکت بیمه انتخاب‌شده فعال نیست.']);
        }

        $validUntil = null;

        if (($validated['valid_until'] ?? '') !== '') {
            $validUntil = JalaliDate::parseInput((string) $validated['valid_until']);

            if ($validUntil === null) {
                throw ValidationException::withMessages(['valid_until' => 'تاریخ اعتبار بیمه‌نامه معتبر نیست؛ نمونه درست: ۱۴۰۵/۰۶/۳۱']);
            }
        }

        $documentPath = null;
        $uploadedFile = $request->file('document');

        if ($uploadedFile !== null && $uploadedFile->isValid()) {
            $extension = strtolower($uploadedFile->extension() ?: 'jpg');
            $extension = in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true) ? $extension : 'jpg';
            $fileName = (string) Str::uuid() . '.' . $extension;
            $stored = Storage::disk('private')->putFileAs('insurance-documents/' . $patient->id, $uploadedFile, $fileName);
            $documentPath = $stored !== false ? $stored : null;
        }

        $wantsPrimary = $request->boolean('is_primary');

        try {
            DB::transaction(function () use ($patient, $company, $validated, $validUntil, $documentPath, $wantsPrimary): void {
                // P-01: lock the patient row first so two concurrent "add insurance"
                // requests for the same patient are serialized. Without this lock both
                // could see $hasAny = false (or both clear the previous primary) and
                // end up with TWO is_primary = true rows.
                $lockedPatient = Patient::query()
                    ->whereKey($patient->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $hasAny = PatientInsurance::query()->where('patient_id', $lockedPatient->id)->exists();
                $makePrimary = $wantsPrimary || ! $hasAny;

                if ($makePrimary) {
                    PatientInsurance::query()
                        ->where('patient_id', $lockedPatient->id)
                        ->where('is_primary', true)
                        ->update(['is_primary' => false]);
                }

                $insurance = PatientInsurance::query()->create([
                    'patient_id' => $lockedPatient->id,
                    'insurance_company_id' => $company->id,
                    'policy_number' => (string) $validated['policy_number'],
                    'insured_person_name' => $validated['insured_person_name']
                        ?? trim(((string) $patient->first_name) . ' ' . ((string) $patient->last_name)),
                    'valid_from' => null,
                    'valid_until' => $validUntil !== null ? $validUntil->format('Y-m-d') : null,
                    'document_path' => $documentPath,
                    'is_primary' => $makePrimary,
                ]);

                // Audit row stays INSIDE the same transaction (P-01): no insurance
                // row can exist without its audit trail.
                AuditLog::query()->create([
                    'staff_user_id' => null,
                    'patient_id' => $lockedPatient->id,
                    'action' => 'patient.insurance_added',
                    'auditable_type' => PatientInsurance::class,
                    'auditable_id' => $insurance->id,
                    'ip_address' => request()->ip(),
                    'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
                    'old_values' => null,
                    'new_values' => [
                        'insurance_company_id' => $company->id,
                        'policy_number' => (string) $validated['policy_number'],
                        'is_primary' => $makePrimary,
                        'document_uploaded' => $documentPath !== null,
                    ],
                ]);
            });
        } catch (\Throwable $exception) {
            if ($documentPath !== null) {
                Storage::disk('private')->delete($documentPath);
            }

            throw $exception;
        }

        return redirect()->to(route('patient.profile.index') . '#insurances')
            ->with('success', 'بیمه جدید به پرونده شما اضافه شد.');
    }

    /**
     * DELETE /panel/profile/insurances/{insurance}
     */
    public function destroy(Request $request, int $insurance): RedirectResponse
    {
        /** @var Patient $patient */
        $patient = Auth::guard('patient')->user();

        $model = PatientInsurance::query()
            ->where('patient_id', $patient->id)
            ->whereKey($insurance)
            ->first();

        if ($model === null) {
            abort(404);
        }

        $documentPath = $model->document_path;
        $wasPrimary = (bool) $model->is_primary;
        $companyId = $model->insurance_company_id;
        $recordId = $model->id;

        DB::transaction(function () use ($model, $patient, $wasPrimary): void {
            // Same patient-row lock as store(): deleting the primary insurance while
            // another request adds/switches insurance can never leave two primaries.
            $lockedPatient = Patient::query()
                ->whereKey($patient->id)
                ->lockForUpdate()
                ->firstOrFail();

            $model->delete();

            if ($wasPrimary) {
                $hasOtherPrimary = PatientInsurance::query()
                    ->where('patient_id', $lockedPatient->id)
                    ->where('is_primary', true)
                    ->exists();

                if (! $hasOtherPrimary) {
                    $next = PatientInsurance::query()
                        ->where('patient_id', $lockedPatient->id)
                        ->orderByDesc('id')
                        ->first();

                    if ($next !== null) {
                        $next->is_primary = true;
                        $next->save();
                    }
                }
            }
        });

        if ($documentPath !== null && $documentPath !== '') {
            Storage::disk('private')->delete($documentPath);
        }

        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => $patient->id,
            'action' => 'patient.insurance_removed',
            'auditable_type' => PatientInsurance::class,
            'auditable_id' => $recordId,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'old_values' => [
                'insurance_company_id' => $companyId,
                'is_primary' => $wasPrimary,
            ],
            'new_values' => null,
        ]);

        return redirect()->to(route('patient.profile.index') . '#insurances')
            ->with('success', 'بیمه از پرونده شما حذف شد.');
    }
}
