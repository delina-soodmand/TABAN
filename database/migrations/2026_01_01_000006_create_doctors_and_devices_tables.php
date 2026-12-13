<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('doctor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('medical_council_code')->nullable()->unique();
            $table->string('specialty')->nullable();
            $table->string('degree')->nullable();
            $table->text('bio')->nullable();
            $table->boolean('is_bookable')->default(true);
            $table->timestamps();
        });
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code')->unique();
            $table->string('name');
            $table->enum('type', ['mri', 'ct', 'ultrasound', 'xray', 'mammography', 'other'])->default('other');
            $table->string('manufacturer')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable()->unique();
            $table->unsignedSmallInteger('capacity_per_slot')->default(1);
            $table->date('commissioned_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('service_device', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('capacity_override')->nullable();
            $table->boolean('is_default')->default(false);
            $table->primary(['service_id', 'device_id']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('service_device');
        Schema::dropIfExists('devices');
        Schema::dropIfExists('doctor_profiles');
    }
};
