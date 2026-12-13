<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('duration_minutes');
            $table->unsignedInteger('buffer_before_minutes')->default(0);
            $table->unsignedInteger('buffer_after_minutes')->default(0);
            $table->unsignedInteger('capacity_per_slot')->default(1);
            $table->decimal('price', 14, 2)->default(0);
            $table->decimal('deposit_amount', 14, 2)->default(0);
            $table->boolean('requires_phone_call')->default(false);
            $table->boolean('requires_extra_info_form')->default(false);
            $table->boolean('requires_referral')->default(false);
            $table->unsignedInteger('booking_lead_time_minutes')->default(0);
            $table->unsignedInteger('cancellation_deadline_hours')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['is_active', 'service_category_id']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('services');
        Schema::dropIfExists('service_categories');
    }
};
