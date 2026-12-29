<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // 1) Patient clinic file number (for migrating/syncing 7k–8k existing clinic patients)
        Schema::table('patients', function (Blueprint $table) {
            $table->string('patient_code', 32)->nullable()->unique()->after('id');
            $table->foreignId('created_by_staff_user_id')->nullable()->after('phone_verified_at')
                ->constrained('staff_users')->nullOnDelete();
        });

        // 2) Service-level online discount override, prep instructions, and online toggle
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('online_discount_percent', 5, 2)->nullable()->after('deposit_amount')
                ->comment('If null, falls back to clinic_settings.online_booking_discount_percent');
            $table->boolean('online_booking_enabled')->default(true)->after('requires_referral');
            $table->text('prep_instructions')->nullable()->after('description')
                ->comment('Patient preparation notes (fasting, implants, creatinine test, etc.)');
        });

        // 3) Appointment discount snapshot, insurance, prescription/referral, and payment hold lock
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('patient_insurance_id')->nullable()->after('patient_id')
                ->constrained('patient_insurances')->nullOnDelete();

            // Price & discount snapshot (protect financial history if prices/discounts change later)
            $table->decimal('discount_percent', 5, 2)->default(0)->after('service_price_snapshot');
            $table->decimal('discount_amount', 14, 2)->default(0)->after('discount_percent');
            $table->string('discount_source', 40)->nullable()->after('discount_amount')
                ->comment('online_booking | coupon | insurance | manual');
            $table->decimal('insurance_share_amount', 14, 2)->default(0)->after('discount_source');
            $table->decimal('final_price_snapshot', 14, 2)->default(0)->after('insurance_share_amount');
            $table->char('currency', 3)->default('IRR')->after('final_price_snapshot');

            // Electronic prescription / referral fields (essential for MRI/CT in Iran)
            $table->string('referral_tracking_code', 64)->nullable()->after('patient_note')->index();
            $table->string('referring_doctor_name')->nullable()->after('referral_tracking_code');
            $table->string('referral_file_path')->nullable()->after('referring_doctor_name')
                ->comment('Stored on private disk only');

            // Unpaid online booking hold expiration (prevents ghost locks on popular slots)
            $table->timestamp('hold_expires_at')->nullable()->after('status')->index();

            $table->index(['booking_source', 'starts_at'], 'appointments_source_starts_idx');
            $table->index(['status', 'hold_expires_at'], 'appointments_status_hold_idx');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex('appointments_source_starts_idx');
            $table->dropIndex('appointments_status_hold_idx');
            $table->dropConstrainedForeignId('patient_insurance_id');
            $table->dropColumn([
                'discount_percent',
                'discount_amount',
                'discount_source',
                'insurance_share_amount',
                'final_price_snapshot',
                'currency',
                'referral_tracking_code',
                'referring_doctor_name',
                'referral_file_path',
                'hold_expires_at',
            ]);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn([
                'online_discount_percent',
                'online_booking_enabled',
                'prep_instructions',
            ]);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_staff_user_id');
            $table->dropColumn('patient_code');
        });
    }
};
