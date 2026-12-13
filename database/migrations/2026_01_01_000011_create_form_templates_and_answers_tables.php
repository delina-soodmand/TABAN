<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('form_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_template_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('label');
            $table->enum('type', ['text', 'textarea', 'number', 'date', 'boolean', 'select', 'multiselect'])->default('text');
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['form_template_id', 'key']);
        });
        Schema::create('appointment_form_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_question_id')->constrained()->restrictOnDelete();
            $table->longText('answer')->nullable();
            $table->foreignId('filled_by_staff_user_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['appointment_id', 'form_question_id']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('appointment_form_answers');
        Schema::dropIfExists('form_questions');
        Schema::dropIfExists('form_templates');
    }
};
