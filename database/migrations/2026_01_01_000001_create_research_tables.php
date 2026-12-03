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
        Schema::create('research_titles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('title', 500);
            $table->text('description')->nullable();
            $table->foreignId('academic_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('semester_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('academic_program_id')->constrained()->restrictOnDelete();
            $table->foreignId('faculty_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('certificate_department_id')->constrained('departments')->restrictOnDelete();
            $table->unsignedTinyInteger('member_capacity');
            $table->decimal('required_hours', 6, 2);
            $table->boolean('evidence_required')->default(false);
            $table->string('status', 20)->default('active')->index();
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['academic_year_id', 'semester_id']);
        });

        Schema::create('faculty_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('faculty_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at');
            $table->timestamp('unassigned_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['faculty_id', 'is_active']);
        });

        Schema::create('community_service_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_title_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->string('target_beneficiaries', 255);
            $table->string('location', 255)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->timestamps();
        });

        Schema::create('research_membership_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 20)->default('pending');
            $table->text('message')->nullable();
            $table->text('remarks')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['research_title_id', 'status']);
            $table->index(['student_id', 'status']);
        });

        Schema::create('research_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('research_title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('membership_request_id')->nullable()->constrained('research_membership_requests')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('joined_at');
            $table->string('status', 20)->default('active');
            $table->timestamp('removed_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['research_title_id', 'student_id']);
            $table->index(['student_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('research_group_members');
        Schema::dropIfExists('research_membership_requests');
        Schema::dropIfExists('community_service_activities');
        Schema::dropIfExists('faculty_assignments');
        Schema::dropIfExists('research_titles');
    }
};
