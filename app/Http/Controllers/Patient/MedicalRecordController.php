<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordFile;
use App\Support\ClinicSettings;
use App\Support\JalaliDate;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Patient medical records (imaging reports) and signed-URL downloads.
 *
 * Strict visibility rule (applied in BOTH index and download):
 *   medical_records.patient_id = auth('patient')->id()
 *   AND is_visible_to_patient = true
 *   AND published_at IS NOT NULL
 *   AND medical_record_files.publication_status = 'published'  (L-01: draft files 404)
 *
 * Files are stored on the private disk only; downloads use a 15-minute signed
 * URL (middleware: signed) and every download is written to audit_logs.
 */
class MedicalRecordController extends Controller
{
    public function index(Request $request): View
    {
        $patientId = (int) Auth::guard('patient')->id();
        $downloadExpiryDays = ClinicSettings::recordDownloadExpiryDays();

        $models = MedicalRecord::query()
            ->where('patient_id', $patientId)
            ->where('is_visible_to_patient', true)
            ->whereNotNull('published_at')
            ->with([
                // NOTE: appointments has no soft-deletes column; withTrashed() on this
                // relation was a pre-existing 500 on /panel/records.
                'appointment:id,booking_code,starts_at,status',
                'staff_user',
                // L-01: NEVER expose draft files (e.g. a report uploaded before
                // stage 2) in the patient list.
                'medical_record_files' => static fn ($q) => $q
                    ->where('publication_status', MedicalRecordFile::STATUS_PUBLISHED)
                    ->orderBy('id'),
            ])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $records = $models->map(function (MedicalRecord $record): object {
            $imagesReadyAt = $record->images_ready_at;
            $reportReadyAt = $record->report_ready_at;
            $expiresAt = $record->download_expires_at;
            $isExpired = $expiresAt !== null && $expiresAt->isPast();
            $remainingDays = 0;

            if ($expiresAt !== null && ! $isExpired) {
                $remainingDays = max(1, (int) ceil(abs(now()->diffInSeconds($expiresAt)) / 86400));
            }

            $stage = 'published';

            if ($reportReadyAt !== null) {
                $stage = 'report_ready';
            } elseif ($imagesReadyAt !== null) {
                $stage = 'images_ready';
            }

            $files = $record->medical_record_files
                ->filter(static fn (MedicalRecordFile $file): bool => $file->isPublished())
                ->map(function (MedicalRecordFile $file): object {
                    $category = (string) ($file->file_category ?: MedicalRecordFile::CATEGORY_REPORT);
                    $icon = match ($category) {
                        'image', 'dicom' => '🖼️',
                        'other' => '📎',
                        default => '📄',
                    };

                return (object) [
                    'id' => $file->id,
                    'name' => $file->original_name,
                    'size_label' => $this->sizeLabel($file->file_size),
                    'category' => $category,
                    'icon' => $icon,
                ];
            })->values();

            $typeLabel = match ((string) $record->record_type) {
                'report' => 'گزارش تصویربرداری',
                'imaging' => 'تصاویر تصویربرداری',
                'summary' => 'خلاصه درمان',
                default => (string) ($record->record_type ?: 'گزارش تصویربرداری'),
            };

            return (object) [
                'id' => $record->id,
                'title' => $record->title,
                'record_type_label' => $typeLabel,
                'recorded_at_label' => JalaliDate::label($record->published_at ?? $record->recorded_at, 'j F Y'),
                'doctor_name' => $record->staff_user?->name ?? 'تیم پزشکی تابان',
                'appointment_code' => $record->appointment?->booking_code,
                'status' => 'published',
                'stage' => $stage,
                'stage_label' => $stage === 'report_ready'
                    ? 'مرحله ۲: گزارش آماده'
                    : ($stage === 'images_ready' ? 'مرحله ۱: تصاویر آماده' : 'جواب منتشر شده'),
                'images_ready' => $imagesReadyAt !== null,
                'images_ready_at_label' => $imagesReadyAt !== null ? JalaliDate::label($imagesReadyAt, 'j F Y H:i') : null,
                'report_ready' => $reportReadyAt !== null,
                'report_ready_at_label' => $reportReadyAt !== null ? JalaliDate::label($reportReadyAt, 'j F Y H:i') : null,
                'download_expires_at_label' => $expiresAt !== null ? JalaliDate::label($expiresAt, 'j F Y H:i') : null,
                'remaining_days' => $remainingDays,
                'is_expired' => $isExpired,
                'summary' => $record->content !== null && trim((string) $record->content) !== ''
                    ? Str::limit(trim(strip_tags((string) $record->content)), 600)
                    : null,
                'files' => $files,
            ];
        })->values();

        $unreadRecordsCount = MedicalRecord::query()
            ->where('patient_id', $patientId)
            ->where('is_visible_to_patient', true)
            ->whereNotNull('published_at')
            ->where('published_at', '>=', now()->subDays(7))
            ->count();

        return view('patient.records.index', [
            'records' => $records,
            'unreadRecordsCount' => $unreadRecordsCount,
            'downloadExpiryDays' => $downloadExpiryDays,
            'clinicPhone' => ClinicSettings::clinicPhonePersian(),
            'clinicPhoneTel' => ClinicSettings::clinicPhoneTel(),
        ]);
    }

    /**
     * GET /panel/records/{record}/files/{file}/download (middleware: signed)
     *
     * OTP authentication is enforced by the auth:patient guard (patients log in
     * only with a phone OTP). The 7-day download window is enforced here by
     * medical_records.download_expires_at.
     */
    public function download(Request $request, int $record, int $file): StreamedResponse|RedirectResponse
    {
        $patientId = (int) Auth::guard('patient')->id();

        // Re-verify ownership + visibility + publication on every download.
        $medicalRecord = MedicalRecord::query()
            ->where('patient_id', $patientId)
            ->where('is_visible_to_patient', true)
            ->whereNotNull('published_at')
            ->whereKey($record)
            ->first();

        if ($medicalRecord === null) {
            abort(404);
        }

        // Real clinic rule: files are downloadable for a limited window
        // (record_download_expiry_days, default 7 days) after publication.
        if ($medicalRecord->download_expires_at !== null && $medicalRecord->download_expires_at->isPast()) {
            $days = ClinicSettings::recordDownloadExpiryDays();

            AuditLog::query()->create([
                'staff_user_id' => null,
                'patient_id' => $patientId,
                'action' => 'medical_record.download_blocked_expired',
                'auditable_type' => MedicalRecord::class,
                'auditable_id' => $medicalRecord->id,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'old_values' => null,
                'new_values' => [
                    'medical_record_id' => $medicalRecord->id,
                    'medical_record_file_id' => $file,
                    'download_expires_at' => $medicalRecord->download_expires_at->toDateTimeString(),
                ],
            ]);

            return redirect()->route('patient.records.index')->with(
                'error',
                'مهلت ' . Money::toPersianDigits($days) . ' روزهٔ دانلود این فایل به پایان رسیده است؛ برای دریافت مجدد با پذیرش کلینیک تماس بگیرید.'
            );
        }

        $medicalRecordFile = MedicalRecordFile::query()
            ->where('medical_record_id', $medicalRecord->id)
            ->whereKey($file)
            // L-01: draft files (not yet published by their workflow stage) are invisible -> 404.
            ->where('publication_status', MedicalRecordFile::STATUS_PUBLISHED)
            ->first();

        if ($medicalRecordFile === null) {
            abort(404);
        }

        // SECURITY: medical files must live on the strictly private disk only.
        // Never trust an arbitrary disk name stored in the database (e.g. 'public' or 'local').
        if ($medicalRecordFile->disk !== 'private') {
            abort(404);
        }

        $path = (string) $medicalRecordFile->file_path;

        if ($path === '' || ! Storage::disk('private')->exists($path)) {
            abort(404);
        }

        AuditLog::query()->create([
            'staff_user_id' => null,
            'patient_id' => $patientId,
            'action' => 'medical_record.downloaded',
            'auditable_type' => MedicalRecordFile::class,
            'auditable_id' => $medicalRecordFile->id,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'old_values' => null,
            'new_values' => [
                'medical_record_id' => $medicalRecord->id,
                'medical_record_file_id' => $medicalRecordFile->id,
                'disk' => 'private',
                'original_name' => $medicalRecordFile->original_name,
            ],
        ]);

        return Storage::disk('private')->download($path, $medicalRecordFile->original_name, [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function sizeLabel(?int $bytes): string
    {
        $bytes = (int) $bytes;

        if ($bytes <= 0) {
            return '—';
        }

        if ($bytes >= 1048576) {
            return Money::toPersianDigits(number_format($bytes / 1048576, 1)) . ' مگابایت';
        }

        if ($bytes >= 1024) {
            return Money::toPersianDigits(number_format($bytes / 1024, 0)) . ' کیلوبایت';
        }

        return Money::toPersianDigits($bytes) . ' بایت';
    }
}
