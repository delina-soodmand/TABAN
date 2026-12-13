<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('cancellation_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('free_cancellation_before_hours')->default(24);
            $table->enum('refund_type', ['full', 'percentage', 'fixed', 'none'])->default('full');
            $table->decimal('refund_value', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('cancellation_policies'); }
};
