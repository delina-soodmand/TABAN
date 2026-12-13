<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->restrictOnDelete();
            $table->string('gateway')->nullable();
            $table->string('gateway_transaction_id')->nullable()->index();
            $table->string('authority')->nullable()->index();
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('IRR');
            $table->enum('type', ['deposit', 'settlement', 'full', 'other'])->default('deposit');
            $table->enum('status', ['pending', 'paid', 'failed', 'cancelled', 'refunded', 'partially_refunded'])->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->json('gateway_response')->nullable();
            $table->timestamps();
            $table->index(['appointment_id', 'status']);
        });
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('gateway_refund_id')->nullable();
            $table->enum('status', ['pending', 'processed', 'failed'])->default('pending');
            $table->string('reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->json('gateway_response')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payments');
    }
};
