<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('booking_code', 32)->unique();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->foreignId('clinic_branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('doctor_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cancellation_policy_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->enum('status', ['pending', 'awaiting_call', 'confirmed', 'checked_in', 'in_progress', 'completed', 'cancelled', 'no_show'])->default('pending');
            $table->enum('priority', ['normal', 'urgent', 'emergency'])->default('normal');
            $table->enum('booking_source', ['website', 'staff', 'phone', 'api'])->default('website');
            $table->boolean('phone_call_completed')->default(false);
            $table->timestamp('phone_call_completed_at')->nullable();
            $table->decimal('service_price_snapshot', 14, 2)->default(0);
            $table->decimal('deposit_snapshot', 14, 2)->default(0);
            $table->text('patient_note')->nullable();
            $table->text('staff_note')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_staff_user_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->string('cancellation_reason')->nullable();
            $table->timestamps();
            $table->index(['device_id', 'starts_at', 'ends_at', 'status']);
            $table->index(['doctor_profile_id', 'starts_at', 'ends_at', 'status']);
            $table->index(['patient_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('appointments'); }
};
