<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the M02 class table: one course offered in one academic period,
     * taught by one lecturer at a fixed day and time.
     *
     * Columns follow the SRS 8.3 dictionary and the ERD: the grade component
     * weights live in `class_grade_components` as json because the lecturer sets
     * them per class. Foreign keys are added after the table exists, for the same
     * reason as in the earlier M02 migrations.
     */
    public function up(): void
    {
        Schema::create('classes', function (Blueprint $table) {
            $table->string('class_id', 64)->primary();
            $table->string('class_course_id', 64);
            $table->string('class_academic_period_id', 64);
            $table->string('class_name', 64);
            $table->string('class_parallel_code', 4)->nullable();
            $table->json('class_grade_components')->nullable();
            $table->string('class_lecturer_id', 64);
            $table->string('class_day', 16);
            $table->time('class_start_time');
            $table->time('class_end_time');
            $table->string('class_room', 64);
            $table->unique(
                ['class_course_id', 'class_name', 'class_academic_period_id'],
                'classes_course_name_period_unique',
            );
        });

        DB::statement("alter table classes add constraint classes_day_check check (class_day in ('SENIN', 'SELASA', 'RABU', 'KAMIS', 'JUMAT', 'SABTU'))");
        DB::statement("alter table classes add constraint classes_parallel_code_check check (class_parallel_code is null or class_parallel_code in ('A', 'B'))");
        DB::statement('alter table classes add constraint classes_time_check check (class_start_time < class_end_time)');

        Schema::table('classes', function (Blueprint $table) {
            $table->foreign('class_course_id')->references('course_id')->on('courses')->restrictOnDelete();
            $table->foreign('class_academic_period_id')->references('academic_period_id')->on('academic_periods')->restrictOnDelete();
            $table->foreign('class_lecturer_id')->references('lecturer_id')->on('lecturers')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('classes');
    }
};
