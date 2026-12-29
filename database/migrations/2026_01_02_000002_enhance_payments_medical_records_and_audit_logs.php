<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1) Payment method, walk-in staff recorder, bank ref_id, and callback idempotency
        Schema::table('payments', function (Blueprint $table) {
            $table->enum('payment_method', ['gateway', 'pos', 'cash', 'card_to_card', 'other'])
                ->default('gateway')->after('type');
            $table->string('ref_id', 100)->nullable()->after('authority')->index();
            $table->string('idempotency_key', 64)->nullable()->unique()->after('ref_id');
            $table->foreignId('recorded_by_staff_user_id')->nullable()->after('paid_at')
                ->constrained('staff_users')->nullOnDelete();
            $table->index(['payment_method', 'status', 'paid_at'], 'payments_method_status_paid_idx');
        });

        // 2) Medical record publication metadata (for SMS trigger + legal traceability)
        Schema::table('medical_records', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable()->after('is_visible_to_patient')->index();
            $table->foreignId('published_by_staff_user_id')->nullable()->after('published_at')
                ->constrained('staff_users')->nullOnDelete();
        });

        // 3) Track patient-side actions too (e.g. downloading imaging results, OTP events)
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('patient_id')->nullable()->after('staff_user_id')
                ->constrained('patients')->nullOnDelete();
            $table->index(['patient_id', 'created_at'], 'audit_logs_patient_created_idx');
        });

        // 4) Allow sharing one form template across a whole service category (e.g. all MRI scans)
        Schema::table('form_templates', function (Blueprint $table) {
            $table->foreignId('service_category_id')->nullable()->after('service_id')
                ->constrained('service_categories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('form_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_category_id');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_patient_created_idx');
            $table->dropConstrainedForeignId('patient_id');
        });

        Schema::table('medical_records', function (Blueprint $table) {
            $table->dropConstrainedForeignId('published_by_staff_user_id');
            $table->dropColumn('published_at');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_method_status_paid_idx');
            $table->dropConstrainedForeignId('recorded_by_staff_user_id');
            $table->dropColumn(['payment_method', 'ref_id', 'idempotency_key']);
        });
    }
};
