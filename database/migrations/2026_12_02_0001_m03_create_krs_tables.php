<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the KRS tables: one plan per student and academic period, and the
     * classes chosen inside it.
     *
     * Columns follow the SRS 8.3 dictionary and the ERD (T16, T17). The credit
     * limit is stored on the row because it is decided from the semester and the
     * last IPS when the plan is made; reading it later must not change a plan the
     * student already submitted. Foreign keys are added after both tables exist,
     * for the same reason as in the M02 migrations.
     */
    public function up(): void
    {
        Schema::create('krs', function (Blueprint $table) {
            $table->string('krs_id', 64)->primary();
            $table->string('krs_student_id', 64);
            $table->string('krs_academic_period_id', 64);
            $table->integer('krs_total_sks')->default(0);
            $table->integer('krs_max_sks')->default(20);
            $table->boolean('krs_has_above_semester_item')->default(false);
            $table->string('krs_advisor_approved_by', 64)->nullable();
            $table->timestamp('krs_advisor_approved_at')->nullable();
            $table->string('krs_status', 16)->default('DRAFT');
            $table->string('krs_validated_by', 64)->nullable();
            $table->timestamp('krs_validated_at')->nullable();
            $table->string('krs_note')->nullable();

            $table->unique(['krs_student_id', 'krs_academic_period_id'], 'krs_student_period_unique');
        });

        DB::statement("alter table krs add constraint krs_status_check check (krs_status in ('DRAFT', 'SUBMITTED', 'VALIDATED'))");

        Schema::create('krs_items', function (Blueprint $table) {
            $table->string('krs_item_id', 64)->primary();
            $table->string('krs_item_krs_id', 64);
            $table->string('krs_item_class_id', 64);
            $table->integer('krs_item_sks');
            $table->string('krs_item_note')->nullable();

            $table->unique(['krs_item_krs_id', 'krs_item_class_id'], 'krs_items_krs_class_unique');
        });

        Schema::table('krs', function (Blueprint $table) {
            $table->foreign('krs_student_id')->references('student_id')->on('students')->restrictOnDelete();
            $table->foreign('krs_academic_period_id')->references('academic_period_id')->on('academic_periods')->restrictOnDelete();
            $table->foreign('krs_advisor_approved_by')->references('lecturer_id')->on('lecturers')->nullOnDelete();
            $table->foreign('krs_validated_by')->references('lecturer_id')->on('lecturers')->nullOnDelete();
        });

        Schema::table('krs_items', function (Blueprint $table) {
            $table->foreign('krs_item_krs_id')->references('krs_id')->on('krs')->cascadeOnDelete();
            $table->foreign('krs_item_class_id')->references('class_id')->on('classes')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('krs_items');
        Schema::dropIfExists('krs');
    }
};
