<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\MedicalRecordFile;
use App\Models\Patient;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Medical records + imaging result files.
 *
 * Security rules implemented here:
 *   - Uploaded files are checked against an extension allowlist AND the
 *     server-detected MIME type for that extension (pdf/jpg/jpeg/png/webp/dcm).
 *   - Max 25 MB per file, max 10 files per upload.
 *   - Files are stored ONLY on the "private" disk (storage/app/private) with
 *     UUID filenames; they are never written to the public disk.
 *   - Downloads are streamed by this controller (Content-Disposition: attachment)
 *     and every download writes one audit_logs row.
 *   - Publishing to the patient portal is a separate permission
 *     (imaging_results.publish) and a separate action.
 */
class MedicalRecordController extends Controller
{
    use InteractsWithAdminPanel;

    private const MAX_FILES = 10;

    /** 25 MB in kilobytes (Laravel "max" rule for files is in KB). */
    private const MAX_KILOBYTES = 25600;

    /**
     * Allowed extension => allowed server-detected MIME types.
     *
     * @var array<string, array<int, string>>
     */
    private const ALLOWED_TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'dcm' => ['application/dicom', 'application/octet-stream', 'image/dicom', 'image/x-dicom'],
    ];

    /** @var array<int, string> */
    private const RECORD_TYPES = ['report', 'imaging', 'consultation', 'other'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $type = trim((string) $request->query('record_type', ''));

        if (! in_array($status, ['published', 'unpublished'], true)) {
            $status = '';
        }

        if (! in_array($type, self::RECORD_TYPES, true)) {
            $type = '';
        }

        $query = MedicalRecord::query()
            ->with([
                'patient' => static fn ($q) => $q->withTrashed(),
                'appointment:id,booking_code',
                'staff_user',
                'published_by_staff_user',
            ])
            ->withCount('medical_record_files');

        if ($status === 'published') {
            $query->whereNotNull('published_at');
        } elseif ($status === 'unpublished') {
            $query->whereNull('published_at');
        }

        if ($type !== '') {
            $query->where('record_type', $type);
        }

        if ($search !== '') {
            $terms = $this->searchTerms($search);

            foreach ($terms as $term) {
                $like = '%' . $term . '%';

                $query->where(function (EloquentBuilder $q) use ($like): void {
                    $q->where('title', 'like', $like)
                        ->orWhereHas('patient', function (EloquentBuilder $patientQuery) use ($like): void {
                            $patientQuery->withTrashed()->where(function (EloquentBuilder $patient) use ($like): void {
                                $patient->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhere('phone', 'like', $like)
                                    ->orWhere('national_code', 'like', $like)
                                    ->orWhere('patient_code', 'like', $like);
                            });
                        })
                        ->orWhereHas('appointment', function (EloquentBuilder $appointmentQuery) use ($like): void {
                            $appointmentQuery->where('booking_code', 'like', $like);
                        });
                });
            }
        }

        $records = $query
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.pages.medical-records.index', array_merge([
            'records' => $records,
            'search' => $search,
            'status' => $status,
            'recordType' => $type,
            'recordTypes' => $this->recordTypeLabels(),
        ], $this->adminLayoutData()));
    }

    public function create(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $selectedPatient = null;

        $patientId = $this->positiveIntOrNull($request->query('patient_id'));

        if ($patientId !== null) {
            $selectedPatient = Patient::withTrashed()->find($patientId);
        }

        $patientResults = collect();
        $appointmentOptions = collect();

        if ($selectedPatient === null && $search !== '') {
            $query = Patient::query();

            foreach ($this->searchTerms($search) as $term) {
                $like = '%' . $term . '%';
                $query->where(function (EloquentBuilder $q) use ($like): void {
                    $q->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('national_code', 'like', $like)
                        ->orWhere('patient_code', 'like', $like);
                });
            }

            $patientResults = $query->orderByDesc('id')->limit(20)->get();
        }

        if ($selectedPatient !== null) {
            $appointmentOptions = Appointment::query()
                ->where('patient_id', $selectedPatient->id)
                ->orderByDesc('starts_at')
                ->limit(50)
                ->get(['id', 'booking_code', 'starts_at', 'status']);
        }

        return view('admin.pages.medical-records.create', array_merge([
            'search' => $search,
            'selectedPatient' => $selectedPatient,
            'patientResults' => $patientResults,
            'appointmentOptions' => $appointmentOptions,
            'recordTypes' => $this->recordTypeLabels(),
            'allowedExtensions' => array_keys(self::ALLOWED_TYPES),
            'maxKilobytes' => self::MAX_KILOBYTES,
        ], $this->adminLayoutData()));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateRecordBasics($request);
        $files = $this->validatedFiles($request, true);

        $patient = Patient::withTrashed()->findOrFail((int) $validated['patient_id']);
        $appointmentId = $this->validatedAppointmentId($request, (int) $patient->id);

        $staffId = auth('staff')->id();
        $storedPaths = [];

        try {
            $record = DB::transaction(function () use ($validated, $files, $appointmentId, $staffId, &$storedPaths): MedicalRecord {
                $record = MedicalRecord::query()->create([
                    'patient_id' => (int) $validated['patient_id'],
                    'appointment_id' => $appointmentId,
                    'created_by_staff_user_id' => $staffId,
                    'record_type' => $validated['record_type'],
                    'title' => $validated['title'],
                    'content' => $validated['content'] ?? null,
                    'recorded_at' => $validated['recorded_at'] ?? now(),
                    'is_visible_to_patient' => false,
                    'published_at' => null,
                    'published_by_staff_user_id' => null,
                ]);

                foreach ($files as $file) {
                    $storedPaths[] = $this->persistFile($record, $file);
                }

                return $record;
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('private')->delete($storedPaths);
            }

            throw $exception;
        }

        $this->writeAuditLog(
            $request,
            'medical_record.created',
            $record,
            (int) $patient->id,
            [],
            [
                'title' => $record->title,
                'record_type' => $record->record_type,
                'appointment_id' => $appointmentId,
                'files' => array_map(static fn (UploadedFile $f): string => (string) $f->getClientOriginalName(), $files),
                'file_count' => count($files),
            ],
        );

        return redirect()
            ->route('admin.medical-records.show', $record)
            ->with('success', 'پرونده پزشکی ثبت شد و ' . count($files) . ' فایل روی دیسک خصوصی ذخیره گردید.');
    }

    public function show(MedicalRecord $medicalRecord): View
    {
        $medicalRecord->load([
            'patient' => static fn ($q) => $q->withTrashed(),
            'appointment:id,booking_code,starts_at,status',
            'staff_user',
            'published_by_staff_user',
            'medical_record_files' => static fn ($q) => $q->with('staff_user')->orderByDesc('id'),
        ]);

        $staff = auth('staff')->user();
        $canUpload = $staff !== null && method_exists($staff, 'hasPermission') && $staff->hasPermission('imaging_results.upload');
        $canPublish = $staff !== null && method_exists($staff, 'hasPermission') && $staff->hasPermission('imaging_results.publish');

        return view('admin.pages.medical-records.show', array_merge([
            'record' => $medicalRecord,
            'recordTypes' => $this->recordTypeLabels(),
            'canUpload' => $canUpload,
            'canPublish' => $canPublish,
            'allowedExtensions' => array_keys(self::ALLOWED_TYPES),
            'maxKilobytes' => self::MAX_KILOBYTES,
        ], $this->adminLayoutData()));
    }

    /**
     * POST /admin/medical-records/{medicalRecord}/files
     * Appends more files to an existing record.
     */
    public function storeFiles(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        $files = $this->validatedFiles($request, true);

        $storedPaths = [];

        try {
            DB::transaction(function () use ($medicalRecord, $files, &$storedPaths): void {
                foreach ($files as $file) {
                    $storedPaths[] = $this->persistFile($medicalRecord, $file);
                }
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('private')->delete($storedPaths);
            }

            throw $exception;
        }

        $this->writeAuditLog(
            $request,
            'medical_record.file_uploaded',
            $medicalRecord,
            (int) $medicalRecord->patient_id,
            [],
            [
                'files' => array_map(static fn (UploadedFile $f): string => (string) $f->getClientOriginalName(), $files),
                'file_count' => count($files),
            ],
        );

        return redirect()
            ->route('admin.medical-records.show', $medicalRecord)
            ->with('success', count($files) . ' فایل به این پرونده اضافه شد.');
    }

    /**
     * GET /admin/medical-records/files/{medicalRecordFile}/download
     * Streams the file from the private disk as an attachment + audit log.
     */
    public function download(Request $request, MedicalRecordFile $medicalRecordFile): StreamedResponse
    {
        $record = $medicalRecordFile->medical_record;

        if ($record === null) {
            abort(404);
        }

        $disk = $medicalRecordFile->disk !== '' ? $medicalRecordFile->disk : 'private';

        if (! Storage::disk($disk)->exists($medicalRecordFile->file_path)) {
            abort(404, 'فایل روی دیسک خصوصی پیدا نشد.');
        }

        $this->writeAuditLog(
            $request,
            'medical_record.file_downloaded',
            $medicalRecordFile,
            (int) $record->patient_id,
            [],
            [
                'medical_record_id' => (int) $record->id,
                'medical_record_file_id' => (int) $medicalRecordFile->id,
                'original_name' => $medicalRecordFile->original_name,
            ],
        );

        return Storage::disk($disk)->download(
            $medicalRecordFile->file_path,
            $medicalRecordFile->original_name,
            ['Content-Type' => $medicalRecordFile->mime_type ?: 'application/octet-stream'],
        );
    }

    public function publish(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        if ($medicalRecord->published_at !== null) {
            return back()->with('warning', 'این جواب از قبل منتشر شده است.');
        }

        $old = [
            'published_at' => null,
            'is_visible_to_patient' => (bool) $medicalRecord->is_visible_to_patient,
        ];

        $medicalRecord->published_at = now();
        $medicalRecord->published_by_staff_user_id = auth('staff')->id();
        $medicalRecord->is_visible_to_patient = true;
        $medicalRecord->save();

        $this->writeAuditLog(
            $request,
            'medical_record.published',
            $medicalRecord,
            (int) $medicalRecord->patient_id,
            $old,
            [
                'published_at' => $medicalRecord->published_at?->toDateTimeString(),
                'published_by_staff_user_id' => (int) $medicalRecord->published_by_staff_user_id,
                'is_visible_to_patient' => true,
            ],
        );

        return back()->with('success', 'جواب منتشر شد و برای بیمار قابل مشاهده است.');
    }

    public function unpublish(Request $request, MedicalRecord $medicalRecord): RedirectResponse
    {
        if ($medicalRecord->published_at === null && ! $medicalRecord->is_visible_to_patient) {
            return back()->with('warning', 'این جواب از قبل منتشر نشده است.');
        }

        $old = [
            'published_at' => $medicalRecord->published_at?->toDateTimeString(),
            'is_visible_to_patient' => (bool) $medicalRecord->is_visible_to_patient,
        ];

        $medicalRecord->published_at = null;
        $medicalRecord->published_by_staff_user_id = null;
        $medicalRecord->is_visible_to_patient = false;
        $medicalRecord->save();

        $this->writeAuditLog(
            $request,
            'medical_record.unpublished',
            $medicalRecord,
            (int) $medicalRecord->patient_id,
            $old,
            [
                'published_at' => null,
                'is_visible_to_patient' => false,
            ],
        );

        return back()->with('success', 'انتشار جواب لغو شد و از دید بیمار خارج گردید.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateRecordBasics(Request $request): array
    {
        $request->merge([
            'title' => trim((string) $request->input('title', '')),
            'recorded_at' => trim(PersianDigits::toLatin((string) $request->input('recorded_at', ''))) ?: null,
        ]);

        $validated = $request->validate([
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'appointment_id' => ['nullable', 'integer'],
            'record_type' => ['required', 'string', Rule::in(self::RECORD_TYPES)],
            'title' => ['required', 'string', 'max:190'],
            'content' => ['nullable', 'string', 'max:20000'],
            'recorded_at' => ['nullable', 'date'],
        ], [
            'patient_id.required' => 'بیمار را انتخاب کنید.',
            'patient_id.exists' => 'بیمار انتخاب‌شده پیدا نشد.',
            'record_type.required' => 'نوع پرونده را انتخاب کنید.',
            'record_type.in' => 'نوع پرونده انتخاب‌شده معتبر نیست.',
            'title.required' => 'عنوان جواب یا پرونده را بنویسید.',
            'title.max' => 'عنوان حداکثر ۱۹۰ کاراکتر است.',
            'recorded_at.date' => 'تاریخ ثبت معتبر نیست.',
        ]);

        return $validated;
    }

    /**
     * The optional appointment must belong to the chosen patient.
     */
    private function validatedAppointmentId(Request $request, int $patientId): ?int
    {
        $appointmentId = $this->positiveIntOrNull($request->input('appointment_id'));

        if ($appointmentId === null) {
            return null;
        }

        $belongs = Appointment::query()
            ->where('id', $appointmentId)
            ->where('patient_id', $patientId)
            ->exists();

        if (! $belongs) {
            throw ValidationException::withMessages([
                'appointment_id' => 'نوبت انتخاب‌شده به این بیمار تعلق ندارد.',
            ]);
        }

        return $appointmentId;
    }

    /**
     * Validates files[] against the extension + MIME allowlist and size.
     *
     * @return array<int, UploadedFile>
     */
    private function validatedFiles(Request $request, bool $required): array
    {
        $request->validate([
            'files' => [$required ? 'required' : 'nullable', 'array', 'max:' . self::MAX_FILES],
            'files.*' => ['file', 'max:' . self::MAX_KILOBYTES],
        ], [
            'files.required' => 'حداقل یک فایل جواب را انتخاب کنید.',
            'files.array' => 'فایل‌های ارسالی معتبر نیستند.',
            'files.max' => 'حداکثر ' . self::MAX_FILES . ' فایل را می‌توان در هر بار آپلود کرد.',
            'files.*.file' => 'یکی از فایل‌های ارسالی معتبر نیست.',
            'files.*.max' => 'حجم هر فایل حداکثر ۲۵ مگابایت است.',
        ]);

        $raw = $request->file('files', []);

        if (! is_array($raw)) {
            $raw = $raw === null ? [] : [$raw];
        }

        $accepted = [];
        $errors = [];

        foreach (array_values($raw) as $index => $file) {
            $number = $index + 1;

            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                $errors['files.' . $index] = 'فایل شماره ' . $number . ' درست آپلود نشده است.';
                continue;
            }

            $extension = strtolower((string) $file->getClientOriginalExtension());
            $mime = strtolower((string) ($file->getMimeType() ?? ''));

            if (! array_key_exists($extension, self::ALLOWED_TYPES)) {
                $errors['files.' . $index] = 'پسوند فایل «' . $extension . '» مجاز نیست. پسوندهای مجاز: pdf, jpg, jpeg, png, webp, dcm';
                continue;
            }

            if (! in_array($mime, self::ALLOWED_TYPES[$extension], true)) {
                $errors['files.' . $index] = 'نوع واقعی فایل شماره ' . $number . ' با پسوند «' . $extension . '» هم‌خوانی ندارد.';
                continue;
            }

            $accepted[] = $file;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($required && $accepted === []) {
            throw ValidationException::withMessages([
                'files' => 'حداقل یک فایل مجاز انتخاب کنید.',
            ]);
        }

        return $accepted;
    }

    /**
     * Writes one file to the private disk with a UUID filename and inserts
     * its medical_record_files row. Returns the stored relative path.
     */
    private function persistFile(MedicalRecord $record, UploadedFile $file): string
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $directory = 'medical-records/' . now()->format('Y/m');
        $fileName = (string) Str::uuid() . '.' . $extension;

        $path = Storage::disk('private')->putFileAs($directory, $file, $fileName);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('ذخیره فایل روی دیسک خصوصی انجام نشد.');
        }

        $originalName = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));

        if ($originalName === '') {
            $originalName = $fileName;
        }

        MedicalRecordFile::query()->create([
            'medical_record_id' => (int) $record->id,
            'disk' => 'private',
            'file_path' => $path,
            'original_name' => mb_substr($originalName, 0, 255),
            'mime_type' => mb_substr((string) $file->getMimeType(), 0, 150) ?: null,
            'file_size' => (int) $file->getSize(),
            'file_category' => $this->categoryFor($extension),
            'checksum' => hash_file('sha256', (string) $file->getRealPath()) ?: null,
            'uploaded_by_staff_user_id' => auth('staff')->id(),
        ]);

        return $path;
    }

    private function categoryFor(string $extension): string
    {
        if ($extension === 'dcm') {
            return 'dicom';
        }

        if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return 'image';
        }

        return 'document';
    }

    /**
     * @return array<string, string>
     */
    private function recordTypeLabels(): array
    {
        return [
            'report' => 'گزارش پزشک',
            'imaging' => 'تصویر / سری تصویربرداری',
            'consultation' => 'مشاوره',
            'other' => 'سایر',
        ];
    }

    /**
     * @return array<int, string>
     */
    private function searchTerms(string $search): array
    {
        $normalized = PersianDigits::toLatin($search);
        $terms = preg_split('/\s+/u', trim($normalized), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice($terms, 0, 4);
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
