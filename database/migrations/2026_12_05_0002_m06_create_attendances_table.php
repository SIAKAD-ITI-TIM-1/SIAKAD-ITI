<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M06 — attendance per meeting (FR-T1-011, ERD T15).
     *
     * One row is one student's status in one meeting. The meeting is a row of `schedules`, which
     * is why the key is (schedule, student) and not (class, meeting number, student): the number is
     * already a column of the meeting, and naming both would let one meeting have two answers.
     *
     * `attendance_recorded_by` stays null until somebody writes the status. The row is opened ALPA
     * because the enum has four values and none of them means "not yet"; `recorded_by` is what
     * tells a page the ALPA is still a placeholder.
     */
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->string('attendance_id', 64)->primary();
            $table->string('attendance_schedule_id', 64);
            $table->string('attendance_student_id', 64);
            $table->string('attendance_status', 16);
            $table->string('attendance_note', 500)->nullable();
            $table->string('attendance_recorded_by', 64)->nullable();
            $table->timestamp('attendance_recorded_at')->nullable();
            $table->timestamp('attendance_created_at')->nullable();
            $table->timestamp('attendance_updated_at')->nullable();

            // ERD integrity rule 27: one status per student per meeting.
            $table->unique(
                ['attendance_schedule_id', 'attendance_student_id'],
                'attendances_schedule_student_unique',
            );

            $table->index(['attendance_student_id'], 'attendances_student_index');
        });

        DB::statement("alter table attendances add constraint attendances_status_check check (attendance_status in ('HADIR', 'SAKIT', 'IZIN', 'ALPA'))");

        Schema::table('attendances', function (Blueprint $table) {
            $table->foreign('attendance_schedule_id')->references('schedule_id')->on('schedules')->cascadeOnDelete();
            $table->foreign('attendance_student_id')->references('student_id')->on('students')->cascadeOnDelete();
            $table->foreign('attendance_recorded_by')->references('user_id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
