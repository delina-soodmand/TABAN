<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('working_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // 0=Sunday ... 6=Saturday
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['weekday', 'is_active']);
        });
        Schema::create('schedule_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_branch_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('exception_date');
            $table->time('starts_at')->nullable();
            $table->time('ends_at')->nullable();
            $table->enum('type', ['closed', 'extra_hours', 'blocked'])->default('closed');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['exception_date', 'type']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('schedule_exceptions');
        Schema::dropIfExists('working_hours');
    }
};
