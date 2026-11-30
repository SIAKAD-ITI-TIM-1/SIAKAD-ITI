<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the M02 master data tables: units, study programmes, curricula,
     * lecturers, students, and academic periods.
     *
     * Columns are copied from the SRS 8.3 dictionary and the final ERD as they
     * stand, including the absence of created/updated columns on these six
     * tables (only `users` carries them). Every column is prefixed with its own
     * table name, per CR-2026-05.
     *
     * The two parent tables (`units`, `curricula`) are created here because the
     * four tables the story names cannot hold their foreign keys without them.
     */
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->string('unit_id', 32)->primary();
            $table->string('unit_name');
            $table->string('unit_level', 16);
            $table->string('unit_parent_id', 32)->nullable();
            $table->index('unit_parent_id', 'units_unit_parent_id_index');
        });

        DB::statement("alter table units add constraint units_unit_level_check check (unit_level in ('INSTITUSI', 'FAKULTAS', 'PRODI', 'PROFESI'))");

        Schema::create('study_programs', function (Blueprint $table) {
            $table->string('study_program_id', 64)->primary();
            $table->string('study_program_unit_id', 32)->unique();
            $table->string('study_program_name');
            $table->string('study_program_level', 8);
            $table->string('study_program_faculty_name')->nullable();
        });

        DB::statement("alter table study_programs add constraint study_programs_level_check check (study_program_level in ('S1', 'D3'))");

        Schema::create('curricula', function (Blueprint $table) {
            $table->string('curriculum_id', 64)->primary();
            $table->string('curriculum_study_program_id', 64);
            $table->integer('curriculum_year');
            $table->string('curriculum_name');
            $table->unique(['curriculum_study_program_id', 'curriculum_year']);
        });

        Schema::create('lecturers', function (Blueprint $table) {
            $table->string('lecturer_id', 64)->primary();
            $table->string('lecturer_user_id', 64)->unique();
            $table->string('lecturer_nidn', 32)->unique();
            $table->string('lecturer_full_name');
            $table->string('lecturer_unit_id', 32);
            $table->string('lecturer_status', 16)->default('AKTIF');
        });

        DB::statement("alter table lecturers add constraint lecturers_status_check check (lecturer_status in ('AKTIF', 'NON_AKTIF'))");

        Schema::create('students', function (Blueprint $table) {
            $table->string('student_id', 64)->primary();
            $table->string('student_user_id', 64)->unique();
            $table->string('student_nim', 32)->unique();
            $table->string('student_full_name');
            $table->string('student_study_program_id', 64);
            $table->integer('student_entry_year');
            $table->string('student_curriculum_id', 64)->nullable();
            $table->string('student_system', 32)->nullable();
            $table->string('student_concentration')->nullable();
            $table->string('student_nik', 32)->nullable();
            $table->string('student_family_card_number', 32)->nullable();
            $table->string('student_tax_number', 32)->nullable();
            $table->string('student_campus_email')->nullable();
            $table->string('student_personal_email')->nullable();
            $table->string('student_phone', 32)->nullable();
            $table->string('student_status', 16)->default('AKTIF');
            $table->boolean('student_is_suspended')->default(false);
            $table->timestamp('student_suspended_at')->nullable();
            $table->string('student_suspend_reason', 32)->nullable();
        });

        DB::statement("alter table students add constraint students_status_check check (student_status in ('AKTIF', 'CUTI', 'NON_AKTIF', 'KAMPUS_MERDEKA', 'LULUS'))");

        Schema::create('academic_periods', function (Blueprint $table) {
            $table->string('academic_period_id', 64)->primary();
            $table->string('academic_period_name');
            $table->string('academic_period_type', 16);
            $table->boolean('academic_period_is_active')->default(false);
            $table->boolean('academic_period_is_krs_phase')->default(false);
            $table->timestamp('academic_period_krs_regular_deadline')->nullable();
            $table->timestamp('academic_period_krs_mbkm_deadline')->nullable();
            $table->date('academic_period_start')->nullable();
            $table->date('academic_period_end')->nullable();
        });

        DB::statement("alter table academic_periods add constraint academic_periods_type_check check (academic_period_type in ('GANJIL', 'GENAP', 'PENDEK', 'ANTARA'))");

        // The ERD asks for a partial unique index: at most one row may be the active period.
        DB::statement('create unique index academic_periods_single_active on academic_periods (academic_period_is_active) where academic_period_is_active');

        // Foreign keys come after every table exists: the schema builder emits the
        // primary key of a table as its own alter statement, and a foreign key that
        // points at a table created in the same run would be rejected first.
        Schema::table('units', function (Blueprint $table) {
            $table->foreign('unit_parent_id')->references('unit_id')->on('units')->nullOnDelete();
        });

        Schema::table('study_programs', function (Blueprint $table) {
            $table->foreign('study_program_unit_id')->references('unit_id')->on('units')->restrictOnDelete();
        });

        Schema::table('curricula', function (Blueprint $table) {
            $table->foreign('curriculum_study_program_id')->references('study_program_id')->on('study_programs')->cascadeOnDelete();
        });

        Schema::table('lecturers', function (Blueprint $table) {
            $table->foreign('lecturer_user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $table->foreign('lecturer_unit_id')->references('unit_id')->on('units')->restrictOnDelete();
        });

        Schema::table('students', function (Blueprint $table) {
            $table->foreign('student_user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $table->foreign('student_study_program_id')->references('study_program_id')->on('study_programs')->restrictOnDelete();
            $table->foreign('student_curriculum_id')->references('curriculum_id')->on('curricula')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('academic_periods');
        Schema::dropIfExists('students');
        Schema::dropIfExists('lecturers');
        Schema::dropIfExists('curricula');
        Schema::dropIfExists('study_programs');
        Schema::dropIfExists('units');
    }
};
