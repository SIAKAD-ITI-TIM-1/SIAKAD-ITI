<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M05 — the lecturer questionnaire behind FR-T1-026 (ERD T20).
     *
     * One row is one student's verdict on one lecturer of one course in one period. The
     * instrument is fixed at 16 items: 15 scale items worth 1–4 that are all required, and one
     * free comment. The answers live as json because the instrument is fixed, not because it is
     * arbitrary — reading them back per item is a document read, not a query.
     *
     * `questionnaire_score` keeps two decimals: the SRS states the average as 1.00–4.00. The
     * contract types the field as an integer, so the API rounds it and the column keeps the
     * value it rounded.
     */
    public function up(): void
    {
        Schema::create('questionnaires', function (Blueprint $table) {
            $table->string('questionnaire_id', 64)->primary();
            $table->string('questionnaire_student_id', 64);
            $table->string('questionnaire_lecturer_id', 64);
            $table->string('questionnaire_course_id', 64);
            $table->string('questionnaire_class_id', 64);
            $table->string('questionnaire_academic_period_id', 64);
            $table->string('questionnaire_status', 16)->default('PENDING');
            $table->json('questionnaire_answers')->nullable();
            $table->decimal('questionnaire_score', 3, 2)->nullable();
            $table->string('questionnaire_comment', 1000)->nullable();
            $table->timestamp('questionnaire_submitted_at')->nullable();
            $table->timestamp('questionnaire_created_at')->nullable();
            $table->timestamp('questionnaire_updated_at')->nullable();

            // ERD integrity rule 27: one questionnaire per student, lecturer, course, and period.
            // The class is recorded but stays out of the key — two classes of the same course
            // taught by the same lecturer are one questionnaire, as FR-T1-026 AC 1 states.
            $table->unique([
                'questionnaire_student_id',
                'questionnaire_lecturer_id',
                'questionnaire_course_id',
                'questionnaire_academic_period_id',
            ], 'questionnaires_student_lecturer_course_period_unique');

            $table->index(
                ['questionnaire_academic_period_id', 'questionnaire_status'],
                'questionnaires_period_status_index',
            );
        });

        DB::statement("alter table questionnaires add constraint questionnaires_status_check check (questionnaire_status in ('PENDING', 'SUBMITTED'))");

        // The score is the average of 15 items of 1–4, so anything outside the scale is a
        // writing mistake rather than a value to present.
        DB::statement('alter table questionnaires add constraint questionnaires_score_check check (questionnaire_score is null or (questionnaire_score >= 1 and questionnaire_score <= 4))');

        Schema::table('questionnaires', function (Blueprint $table) {
            $table->foreign('questionnaire_student_id')->references('student_id')->on('students')->cascadeOnDelete();
            $table->foreign('questionnaire_lecturer_id')->references('lecturer_id')->on('lecturers')->restrictOnDelete();
            $table->foreign('questionnaire_course_id')->references('course_id')->on('courses')->restrictOnDelete();
            $table->foreign('questionnaire_class_id')->references('class_id')->on('classes')->restrictOnDelete();
            $table->foreign('questionnaire_academic_period_id')->references('academic_period_id')->on('academic_periods')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('questionnaires');
    }
};
