<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create course_prerequisites (ERD T49, CR-2026-09): the courses a student must
     * have passed before a course may be taken, and the lowest letter that counts.
     *
     * The table is created before the module that reads it (M03 checks the pairs when
     * a class is added to a plan), because BR-034 cannot be enforced without a place
     * to record the rule. Foreign keys come after the table exists, for the same
     * reason as in the other M02 migrations.
     */
    public function up(): void
    {
        Schema::create('course_prerequisites', function (Blueprint $table) {
            $table->string('course_prerequisite_id', 64)->primary();
            $table->string('course_prerequisite_course_id', 64);
            $table->string('course_prerequisite_required_course_id', 64);
            $table->string('course_prerequisite_min_grade_letter', 2)->default('D');
            $table->timestamp('course_prerequisite_created_at')->nullable();
            $table->timestamp('course_prerequisite_updated_at')->nullable();

            $table->unique(
                ['course_prerequisite_course_id', 'course_prerequisite_required_course_id'],
                'course_prerequisites_pair_unique',
            );
        });

        // Both rules live in the database as well, so a seed or a repair script cannot
        // slip past them: a course never requires itself, and only contract letters fit.
        DB::statement('alter table course_prerequisites add constraint course_prerequisites_not_self check (course_prerequisite_course_id <> course_prerequisite_required_course_id)');

        DB::statement("alter table course_prerequisites add constraint course_prerequisites_letter_check check (course_prerequisite_min_grade_letter in ('A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'D', 'E'))");

        Schema::table('course_prerequisites', function (Blueprint $table) {
            $table->foreign('course_prerequisite_course_id')
                ->references('course_id')->on('courses')->cascadeOnDelete();
            $table->foreign('course_prerequisite_required_course_id')
                ->references('course_id')->on('courses')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('course_prerequisites');
    }
};
