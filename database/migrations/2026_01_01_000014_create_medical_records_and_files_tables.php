<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('medical_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by_staff_user_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->string('record_type')->default('report');
            $table->string('title');
            $table->longText('content')->nullable();
            $table->timestamp('recorded_at')->nullable();
            $table->boolean('is_visible_to_patient')->default(false);
            $table->timestamps();
            $table->index(['patient_id', 'recorded_at']);
        });
        Schema::create('medical_record_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medical_record_id')->constrained()->cascadeOnDelete();
            $table->string('disk')->default('private');
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('file_category')->default('document');
            $table->string('dicom_study_uid')->nullable()->index();
            $table->string('dicom_series_uid')->nullable();
            $table->string('checksum')->nullable();
            $table->foreignId('uploaded_by_staff_user_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('medical_record_files');
        Schema::dropIfExists('medical_records');
    }
};
