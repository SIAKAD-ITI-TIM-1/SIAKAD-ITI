<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the M02 course tables: the course catalogue and the courses that
     * belong to a curriculum.
     *
     * Columns follow the SRS 8.3 dictionary: `courses` carries its study
     * programme, code, name, credits, semester, type, and an optional replaced
     * course; `curriculum_courses` places a course inside a curriculum with the
     * semester it is offered in.
     *
     * Foreign keys are added after both tables exist, for the same reason as in
     * the master data migration: the schema builder emits a primary key as its
     * own alter statement.
     */
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->string('course_id', 64)->primary();
            $table->string('course_study_program_id', 64);
            $table->string('course_code', 32)->unique();
            $table->string('course_name');
            $table->integer('course_sks');
            $table->integer('course_semester');
            $table->string('course_type', 16);
            $table->string('course_replaces_course_id', 64)->nullable();
        });

        DB::statement('alter table courses add constraint courses_sks_check check (course_sks between 1 and 6)');
        DB::statement('alter table courses add constraint courses_semester_check check (course_semester between 1 and 14)');
        DB::statement("alter table courses add constraint courses_type_check check (course_type in ('WAJIB', 'PILIHAN'))");

        Schema::create('curriculum_courses', function (Blueprint $table) {
            $table->string('curriculum_course_id', 64)->primary();
            $table->string('curriculum_course_curriculum_id', 64);
            $table->string('curriculum_course_course_id', 64);
            $table->integer('curriculum_course_semester');
            $table->unique(
                ['curriculum_course_curriculum_id', 'curriculum_course_course_id'],
                'curriculum_courses_curriculum_course_unique',
            );
        });

        DB::statement('alter table curriculum_courses add constraint curriculum_courses_semester_check check (curriculum_course_semester between 1 and 14)');

        Schema::table('courses', function (Blueprint $table) {
            $table->foreign('course_study_program_id')->references('study_program_id')->on('study_programs')->restrictOnDelete();
            $table->foreign('course_replaces_course_id')->references('course_id')->on('courses')->nullOnDelete();
        });

        Schema::table('curriculum_courses', function (Blueprint $table) {
            $table->foreign('curriculum_course_curriculum_id')->references('curriculum_id')->on('curricula')->cascadeOnDelete();
            $table->foreign('curriculum_course_course_id')->references('course_id')->on('courses')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('curriculum_courses');
        Schema::dropIfExists('courses');
    }
};
