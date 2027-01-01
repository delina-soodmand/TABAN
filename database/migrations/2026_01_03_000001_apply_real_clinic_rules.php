<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Real TABAN clinic rules — incremental schema patch.
 *
 * Apply ON TOP of origin/main (15ecd50) + taban-complete-upgrade-pack.zip.
 *
 * Adds:
 *   patients
 *     - is_foreign       (boolean, default false)  → foreign nationals accepted
 *     - passport_number  (string 40, nullable, unique) → used instead of national_code
 *   medical_records
 *     - images_ready_at     (nullable timestamp) → stage 1: images ready (SMS #4a)
 *     - report_ready_at     (nullable timestamp) → stage 2: report ready (SMS #4b)
 *     - download_expires_at (nullable timestamp, indexed) → 7-day download window
 *   appointments
 *     - is_emergency_slot (boolean, default false, indexed) → reception ER/urgent slot
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->boolean('is_foreign')->default(false)->after('national_code');
            $table->string('passport_number', 40)->nullable()->unique()->after('is_foreign');
        });

        Schema::table('medical_records', function (Blueprint $table) {
            $table->timestamp('images_ready_at')->nullable()->after('published_by_staff_user_id');
            $table->timestamp('report_ready_at')->nullable()->after('images_ready_at');
            $table->timestamp('download_expires_at')->nullable()->after('report_ready_at');
            $table->index('download_expires_at', 'medical_records_download_expires_idx');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->boolean('is_emergency_slot')->default(false)->after('referral_file_path');
            $table->index('is_emergency_slot', 'appointments_is_emergency_slot_idx');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appointments_is_emergency_slot_idx');
            $table->dropColumn('is_emergency_slot');
        });

        Schema::table('medical_records', function (Blueprint $table) {
            $table->dropIndex('medical_records_download_expires_idx');
            $table->dropColumn(['images_ready_at', 'report_ready_at', 'download_expires_at']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropUnique(['passport_number']);
            $table->dropColumn(['is_foreign', 'passport_number']);
        });
    }
};
