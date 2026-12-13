<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('device_maintenance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_staff_user_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->enum('type', ['preventive', 'repair', 'inspection', 'calibration'])->default('preventive');
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->decimal('cost', 14, 2)->nullable();
            $table->string('vendor')->nullable();
            $table->enum('status', ['planned', 'in_progress', 'completed', 'cancelled'])->default('planned');
            $table->timestamps();
            $table->index(['device_id', 'starts_at', 'ends_at']);
        });
        Schema::create('device_warranties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->string('provider')->nullable();
            $table->string('contract_number')->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->text('terms')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void {
        Schema::dropIfExists('device_warranties');
        Schema::dropIfExists('device_maintenance_records');
    }
};
