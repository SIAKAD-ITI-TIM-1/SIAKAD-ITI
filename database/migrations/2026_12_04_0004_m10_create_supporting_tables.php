<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supporting activities behind FR-T1-035 (ERD T30-T31, SRS 8.3).
     *
     * One row is one official activity — KKN, kerja praktek, PKM, a competition, or a
     * student activity — and it always carries a decree (`nosk` and `tglsk` in the
     * reference system), so the reference table is seeded here rather than left empty.
     * Only the five types the reference system shows are seeded; A03..A12 never appeared
     * in the pages that were inspected, so inventing names for them would be guessing.
     *
     * The unique key is the one SRS 8.3 asks for: the same decree cannot be recorded
     * twice for one student, type, and period.
     */
    public function up(): void
    {
        Schema::create('supporting_types', function (Blueprint $table) {
            $table->string('supporting_type_id', 8)->primary();
            $table->string('supporting_type_name', 128);
        });

        DB::table('supporting_types')->insert([
            ['supporting_type_id' => 'A01', 'supporting_type_name' => 'KKN'],
            ['supporting_type_id' => 'A02', 'supporting_type_name' => 'Kerja Praktek/PKL'],
            ['supporting_type_id' => 'A13', 'supporting_type_name' => 'PKM'],
            ['supporting_type_id' => 'A14', 'supporting_type_name' => 'Kompetisi'],
            ['supporting_type_id' => 'A15', 'supporting_type_name' => 'Aktivitas Kemahasiswaan'],
        ]);

        Schema::create('supporting_activities', function (Blueprint $table) {
            $table->string('supporting_activity_id', 64)->primary();
            $table->string('supporting_activity_student_id', 64);
            $table->string('supporting_activity_unit_id', 32);
            $table->string('supporting_activity_academic_period_id', 64);
            $table->string('supporting_activity_type_id', 8);
            $table->string('supporting_activity_department_id', 191);
            $table->string('supporting_activity_department_en', 191);
            $table->string('supporting_activity_group', 64)->nullable();
            $table->string('supporting_activity_company_name', 191)->nullable();
            $table->text('supporting_activity_company_address')->nullable();
            $table->date('supporting_activity_start_date');
            $table->date('supporting_activity_end_date');
            $table->string('supporting_activity_decree_number', 64);
            $table->date('supporting_activity_decree_date');

            $table->unique(
                [
                    'supporting_activity_student_id',
                    'supporting_activity_type_id',
                    'supporting_activity_academic_period_id',
                    'supporting_activity_decree_number',
                ],
                'supporting_activities_decree_unique',
            );
            $table->index(
                ['supporting_activity_student_id', 'supporting_activity_academic_period_id'],
                'supporting_activities_student_period_index',
            );
        });

        DB::statement(
            'alter table supporting_activities add constraint supporting_activities_dates_check
             check (supporting_activity_end_date >= supporting_activity_start_date)'
        );

        Schema::table('supporting_activities', function (Blueprint $table) {
            $table->foreign('supporting_activity_student_id')->references('student_id')->on('students')->restrictOnDelete();
            $table->foreign('supporting_activity_unit_id')->references('unit_id')->on('units')->restrictOnDelete();
            $table->foreign('supporting_activity_academic_period_id')->references('academic_period_id')->on('academic_periods')->restrictOnDelete();
            $table->foreign('supporting_activity_type_id')->references('supporting_type_id')->on('supporting_types')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supporting_activities');
        Schema::dropIfExists('supporting_types');
    }
};
