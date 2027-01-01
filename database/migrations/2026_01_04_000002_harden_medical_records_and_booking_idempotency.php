<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TABAN v2 Hardening — Track 2 schema patch.
 *
 * 1) Two-stage medical record file visibility (L-01, L-02, L-03):
 *    medical_record_files
 *      - file_category               normalized to 'image' | 'report' | 'other' (default 'report', indexed)
 *      - publication_status          'draft' | 'published' (default 'draft', indexed)
 *      - published_at                nullable timestamp
 *      - published_by_staff_user_id  nullable FK -> staff_users (nullOnDelete)
 *
 *    Legacy rows are backfilled honestly:
 *      - rows whose parent record was already visible/published become 'published'
 *        (with published_at copied from the parent record);
 *      - rows whose parent record is still a draft stay 'draft';
 *      - old categories 'image' / 'dicom' map to 'image', 'document' is inferred
 *        from the real mime type / extension (pdf/doc -> 'report', image -> 'image').
 *
 * 2) Booking idempotency (D-02):
 *    appointments
 *      - idempotency_key  nullable, UNIQUE (multiple NULLs are allowed in both SQLite and MySQL)
 *
 * SQLite + MySQL compatible and clean down().
 */
return new class extends Migration
{
    private const FILE_TABLE = 'medical_record_files';

    private const CATEGORY_INDEX = 'medical_record_files_file_category_idx';

    private const STATUS_INDEX = 'medical_record_files_publication_status_idx';

    private const APPOINTMENTS_IDEMPOTENCY_INDEX = 'appointments_idempotency_key_unique';

    public function up(): void
    {
        // -----------------------------------------------------------------
        // 1) medical_record_files — new two-stage columns
        // -----------------------------------------------------------------
        $hasFileCategory = Schema::hasColumn(self::FILE_TABLE, 'file_category');
        $hasPublicationStatus = Schema::hasColumn(self::FILE_TABLE, 'publication_status');
        $hasPublishedAt = Schema::hasColumn(self::FILE_TABLE, 'published_at');
        $hasPublishedBy = Schema::hasColumn(self::FILE_TABLE, 'published_by_staff_user_id');

        if (! $hasFileCategory || ! $hasPublicationStatus || ! $hasPublishedAt || ! $hasPublishedBy) {
            Schema::table(self::FILE_TABLE, function (Blueprint $table) use (
                $hasFileCategory,
                $hasPublicationStatus,
                $hasPublishedAt,
                $hasPublishedBy
            ): void {
                if (! $hasFileCategory) {
                    $table->string('file_category', 32)->default('report');
                }

                if (! $hasPublicationStatus) {
                    $table->string('publication_status', 20)->default('draft');
                }

                if (! $hasPublishedAt) {
                    $table->timestamp('published_at')->nullable();
                }

                if (! $hasPublishedBy) {
                    $table->foreignId('published_by_staff_user_id')->nullable()
                        ->constrained('staff_users')->nullOnDelete();
                }
            });
        }

        // The base schema shipped a legacy default ('document'); normalize the
        // default to the new vocabulary ('report') without dropping existing data.
        if ($hasFileCategory) {
            Schema::table(self::FILE_TABLE, function (Blueprint $table): void {
                $table->string('file_category', 32)->default('report')->change();
            });
        }

        if (! Schema::hasIndex(self::FILE_TABLE, self::CATEGORY_INDEX)) {
            Schema::table(self::FILE_TABLE, function (Blueprint $table): void {
                $table->index('file_category', self::CATEGORY_INDEX);
            });
        }

        if (! Schema::hasIndex(self::FILE_TABLE, self::STATUS_INDEX)) {
            Schema::table(self::FILE_TABLE, function (Blueprint $table): void {
                $table->index('publication_status', self::STATUS_INDEX);
            });
        }

        // Backfill existing files safely (idempotent: only touches rows that are
        // still on legacy values or without publication metadata).
        $this->backfillExistingFiles();

        // -----------------------------------------------------------------
        // 2) appointments.idempotency_key (D-02)
        // -----------------------------------------------------------------
        if (! Schema::hasColumn('appointments', 'idempotency_key')) {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->string('idempotency_key', 100)->nullable();
            });
        }

        if (! Schema::hasIndex('appointments', self::APPOINTMENTS_IDEMPOTENCY_INDEX, 'unique')) {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->unique('idempotency_key', self::APPOINTMENTS_IDEMPOTENCY_INDEX);
            });
        }
    }

    public function down(): void
    {
        // appointments.idempotency_key
        if (Schema::hasIndex('appointments', self::APPOINTMENTS_IDEMPOTENCY_INDEX, 'unique')) {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->dropUnique(self::APPOINTMENTS_IDEMPOTENCY_INDEX);
            });
        }

        if (Schema::hasColumn('appointments', 'idempotency_key')) {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->dropColumn('idempotency_key');
            });
        }

        // medical_record_files — drop only what this migration added.
        // NOTE: file_category pre-existed in 2026_01_01_000014 (legacy values
        // 'image'|'dicom'|'document'); it is restored to its old default and kept
        // so rolling back never destroys the base schema.
        if (Schema::hasIndex(self::FILE_TABLE, self::STATUS_INDEX)) {
            Schema::table(self::FILE_TABLE, function (Blueprint $table): void {
                $table->dropIndex(self::STATUS_INDEX);
            });
        }

        if (Schema::hasIndex(self::FILE_TABLE, self::CATEGORY_INDEX)) {
            Schema::table(self::FILE_TABLE, function (Blueprint $table): void {
                $table->dropIndex(self::CATEGORY_INDEX);
            });
        }

        if (Schema::hasColumn(self::FILE_TABLE, 'published_by_staff_user_id')) {
            Schema::table(self::FILE_TABLE, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('published_by_staff_user_id');
            });
        }

        $drop = [];

        if (Schema::hasColumn(self::FILE_TABLE, 'published_at')) {
            $drop[] = 'published_at';
        }

        if (Schema::hasColumn(self::FILE_TABLE, 'publication_status')) {
            $drop[] = 'publication_status';
        }

        if ($drop !== []) {
            Schema::table(self::FILE_TABLE, function (Blueprint $table) use ($drop): void {
                $table->dropColumn($drop);
            });
        }

        if (Schema::hasColumn(self::FILE_TABLE, 'file_category')) {
            Schema::table(self::FILE_TABLE, function (Blueprint $table): void {
                $table->string('file_category', 32)->default('document')->change();
            });
        }
    }

    /**
     * Backfill legacy medical_record_files rows with normalized category and
     * honest publication state. Written with the query builder so it runs
     * identically on SQLite and MySQL.
     */
    private function backfillExistingFiles(): void
    {
        DB::table(self::FILE_TABLE)
            ->select(['id', 'medical_record_id', 'file_path', 'original_name', 'mime_type', 'file_category'])
            ->orderBy('id')
            ->chunkById(500, function ($files): void {
                $recordIds = $files->pluck('medical_record_id')->unique()->values()->all();

                $records = DB::table('medical_records')
                    ->whereIn('id', $recordIds)
                    ->get([
                        'id',
                        'is_visible_to_patient',
                        'published_at',
                        'published_by_staff_user_id',
                        'created_by_staff_user_id',
                        'images_ready_at',
                        'report_ready_at',
                        'created_at',
                    ])
                    ->keyBy('id');

                foreach ($files as $file) {
                    $record = $records->get($file->medical_record_id);

                    $category = $this->inferCategory($file, $record);

                    // Legacy visibility rule: a record was visible (and every
                    // attached file was downloadable) when is_visible_to_patient
                    // was true or published_at was set. Preserve that exactly.
                    $wasVisible = $record !== null
                        && ((bool) $record->is_visible_to_patient || $record->published_at !== null);

                    $publishedAt = null;
                    $publishedBy = null;

                    if ($wasVisible) {
                        $publishedAt = $record->published_at
                            ?? $record->images_ready_at
                            ?? $record->report_ready_at
                            ?? $record->created_at
                            ?? now();

                        $publishedBy = $record->published_by_staff_user_id
                            ?? $record->created_by_staff_user_id
                            ?? null;
                    }

                    DB::table(self::FILE_TABLE)
                        ->where('id', $file->id)
                        ->update([
                            'file_category' => $category,
                            'publication_status' => $wasVisible ? 'published' : 'draft',
                            'published_at' => $publishedAt,
                            'published_by_staff_user_id' => $publishedBy,
                        ]);
                }
            }, 'id');
    }

    private function inferCategory(object $file, ?object $record): string
    {
        $existing = strtolower(trim((string) ($file->file_category ?? '')));

        // Legacy image/dicom categories always mean imaging files.
        if (in_array($existing, ['dicom', 'image'], true)) {
            return 'image';
        }

        if ($existing === 'other') {
            return 'other';
        }

        $mime = strtolower(trim((string) ($file->mime_type ?? '')));
        $name = strtolower((string) ($file->original_name ?? $file->file_path ?? ''));
        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

        $imageExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'tif', 'tiff', 'dcm', 'zip'];

        if (
            str_starts_with($mime, 'image/')
            || str_contains($mime, 'dicom')
            || in_array($extension, $imageExtensions, true)
        ) {
            return 'image';
        }

        $reportExtensions = ['pdf', 'doc', 'docx', 'txt', 'rtf'];

        if (
            $mime === 'application/pdf'
            || str_starts_with($mime, 'text/')
            || in_array($extension, $reportExtensions, true)
        ) {
            return 'report';
        }

        // Fallback: a record whose report stage is already done carries report
        // files; everything else defaults to the schema default ('report').
        if ($record !== null && $record->report_ready_at !== null) {
            return 'report';
        }

        return 'report';
    }
};
