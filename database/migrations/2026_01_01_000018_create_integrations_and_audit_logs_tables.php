<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('external_integrations', function (Blueprint $table) {
            $table->id();
            $table->string('system_name'); // HIS, RIS, PACS, payment, SMS
            $table->string('integration_type');
            $table->string('base_url')->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->json('settings')->nullable();
            $table->text('secret_encrypted')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamps();
        });
        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('external_integration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction')->default('outbound');
            $table->string('event');
            $table->string('external_reference')->nullable();
            $table->enum('status', ['pending', 'success', 'failed'])->default('pending');
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['auditable_type', 'auditable_id']);
            $table->index(['staff_user_id', 'created_at']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('external_integrations');
    }
};
