<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('documentary_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->string('scope', 20);
            $table->boolean('is_mandatory')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('research_requirement_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('documentary_requirement_id')->constrained()->restrictOnDelete();
            $table->boolean('is_mandatory')->default(true);
            $table->date('due_date')->nullable();
            $table->timestamps();

            $table->unique(['research_title_id', 'documentary_requirement_id'], 'research_requirement_unique');
        });

        Schema::create('group_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_requirement_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('research_title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->boolean('is_current')->default(true);
            $table->timestamps();

            $table->index(['research_requirement_assignment_id', 'is_current'], 'group_submission_current_idx');
            $table->index(['research_title_id', 'status']);
        });

        Schema::create('individual_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_requirement_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('research_title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->boolean('is_current')->default(true);
            $table->timestamps();

            $table->index(['research_requirement_assignment_id', 'student_id', 'is_current'], 'individual_submission_current_idx');
            $table->index(['research_title_id', 'status']);
        });

        Schema::create('requirement_approval_histories', function (Blueprint $table) {
            $table->id();
            $table->morphs('submission');
            $table->string('action', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('requirement_approval_histories');
        Schema::dropIfExists('individual_submissions');
        Schema::dropIfExists('group_submissions');
        Schema::dropIfExists('research_requirement_assignments');
        Schema::dropIfExists('documentary_requirements');
    }
};
