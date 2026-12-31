<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordFile;
use App\Support\JalaliDate;
use App\Support\Money;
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
 *
 * Files are stored on the private disk only; downloads use a 15-minute signed
 * URL (middleware: signed) and every download is written to audit_logs.
 */
class MedicalRecordController extends Controller
{
    public function index(Request $request): View
    {
        $patientId = (int) Auth::guard('patient')->id();

        $models = MedicalRecord::query()
            ->where('patient_id', $patientId)
            ->where('is_visible_to_patient', true)
            ->whereNotNull('published_at')
            ->with([
                'appointment' => static fn ($q) => $q->withTrashed(),
                'staff_user',
                'medical_record_files' => static fn ($q) => $q->orderBy('id'),
            ])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $records = $models->map(function (MedicalRecord $record): object {
            $files = $record->medical_record_files->map(function (MedicalRecordFile $file): object {
                $category = (string) ($file->file_category ?: 'document');
                $icon = match ($category) {
                    'dicom' => '🗜️',
                    'image' => '🖼️',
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
        ]);
    }

    /**
     * GET /panel/records/{record}/files/{file}/download (middleware: signed)
     */
    public function download(Request $request, int $record, int $file): StreamedResponse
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

        $medicalRecordFile = MedicalRecordFile::query()
            ->where('medical_record_id', $medicalRecord->id)
            ->whereKey($file)
            ->first();

        if ($medicalRecordFile === null) {
            abort(404);
        }

        $disk = (string) ($medicalRecordFile->disk ?: 'private');
        $path = (string) $medicalRecordFile->file_path;

        if ($path === '' || ! Storage::disk($disk)->exists($path)) {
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
                'disk' => $disk,
                'original_name' => $medicalRecordFile->original_name,
            ],
        ]);

        return Storage::disk($disk)->download($path, $medicalRecordFile->original_name, [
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
