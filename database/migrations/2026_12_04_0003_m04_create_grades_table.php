<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the grade table (ERD T19, CR-2026-09.2).
     *
     * One row per student and class, plus the attempt number that makes a repeated course
     * tell itself apart across semesters. `grade_course_id` is carried on the row on
     * purpose: the attempt counter and the transcript both read it, and reading the course
     * through `classes` would join two tables for a fact the row can keep itself.
     *
     * The letter, the point, and the weight stay nullable: a row is opened in DRAFT when
     * the advisor validates the plan, and those three only exist once the lecturer has
     * written the scores and the server has computed them.
     */
    public function up(): void
    {
        Schema::create('grades', function (Blueprint $table) {
            $table->string('grade_id', 64)->primary();
            $table->string('grade_student_id', 64);
            $table->string('grade_class_id', 64);
            $table->string('grade_course_id', 64);
            $table->string('grade_academic_period_id', 64);
            $table->integer('grade_attempt_number')->default(1);
            $table->json('grade_component_scores')->nullable();
            $table->decimal('grade_final_score', 5, 2)->nullable();
            $table->string('grade_letter', 2)->nullable();
            $table->decimal('grade_point', 3, 2)->nullable();
            $table->decimal('grade_weight', 6, 2)->nullable();
            $table->string('grade_note')->nullable();
            $table->string('grade_publish_status', 16)->default('DRAFT');
            $table->timestamp('grade_published_at')->nullable();
            $table->timestamp('grade_locked_at')->nullable();
            $table->string('grade_locked_by', 64)->nullable();
            $table->timestamp('grade_unlocked_at')->nullable();
            $table->string('grade_updated_by', 64)->nullable();
            $table->timestamp('grade_updated_at')->nullable();

            // ERD key list: one grade per class, and one attempt number per course.
            $table->unique(['grade_student_id', 'grade_class_id'], 'grades_student_class_unique');
            $table->unique(
                ['grade_student_id', 'grade_course_id', 'grade_attempt_number'],
                'grades_student_course_attempt_unique',
            );
        });

        DB::statement('alter table grades add constraint grades_attempt_check check (grade_attempt_number >= 1)');
        DB::statement(
            'alter table grades add constraint grades_final_score_check
             check (grade_final_score is null or grade_final_score between 0 and 100)'
        );
        DB::statement(
            "alter table grades add constraint grades_letter_check
             check (grade_letter is null or grade_letter in ('A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'D', 'E'))"
        );
        DB::statement('alter table grades add constraint grades_point_check check (grade_point is null or grade_point between 0 and 4)');
        DB::statement('alter table grades add constraint grades_weight_check check (grade_weight is null or grade_weight >= 0)');
        DB::statement(
            "alter table grades add constraint grades_status_check
             check (grade_publish_status in ('DRAFT', 'PUBLISHED', 'LOCKED'))"
        );

        Schema::table('grades', function (Blueprint $table) {
            $table->foreign('grade_student_id')->references('student_id')->on('students')->restrictOnDelete();
            $table->foreign('grade_class_id')->references('class_id')->on('classes')->restrictOnDelete();
            $table->foreign('grade_course_id')->references('course_id')->on('courses')->restrictOnDelete();
            $table->foreign('grade_academic_period_id')->references('academic_period_id')->on('academic_periods')->restrictOnDelete();
            $table->foreign('grade_locked_by')->references('user_id')->on('users')->nullOnDelete();
            $table->foreign('grade_updated_by')->references('user_id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grades');
    }
};
