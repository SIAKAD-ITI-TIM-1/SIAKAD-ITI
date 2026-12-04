<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the leave request table behind FR-T1-060 / SRS FR-053 (ERD T47).
     *
     * The three approvals are kept as columns on the same row instead of a child table,
     * because the ERD draws them that way and because the chain is fixed: advisor, then
     * head of programme, then academic affairs. One row therefore carries the whole story
     * of who passed it and when.
     *
     * The approvers point at `users`, not at `lecturers`. The advisor happens to be a
     * lecturer, but the head of programme and the academic affairs desk are role accounts
     * with no lecturer record at all, so a lecturer key would leave two of the three
     * columns impossible to fill.
     */
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->string('leave_request_id', 64)->primary();
            $table->string('leave_request_student_id', 64);
            $table->string('leave_request_academic_period_id', 64);
            $table->string('leave_request_kind', 16)->default('CUTI');
            $table->integer('leave_request_start_semester');
            $table->text('leave_request_reason');
            $table->string('leave_request_status', 32)->default('DIAJUKAN');
            $table->string('leave_request_advisor_approved_by', 64)->nullable();
            $table->timestamp('leave_request_advisor_approved_at')->nullable();
            $table->string('leave_request_kaprodi_approved_by', 64)->nullable();
            $table->timestamp('leave_request_kaprodi_approved_at')->nullable();
            $table->string('leave_request_baak_approved_by', 64)->nullable();
            $table->timestamp('leave_request_baak_approved_at')->nullable();
            $table->text('leave_request_rejection_note')->nullable();

            // The ERD key list asks for this index: a student's leaves read by status.
            $table->index(
                ['leave_request_student_id', 'leave_request_status'],
                'leave_requests_student_status_index',
            );
        });

        DB::statement("alter table leave_requests add constraint leave_requests_kind_check check (leave_request_kind in ('CUTI'))");
        DB::statement('alter table leave_requests add constraint leave_requests_semester_check check (leave_request_start_semester between 1 and 14)');
        DB::statement(
            "alter table leave_requests add constraint leave_requests_status_check
             check (leave_request_status in ('DIAJUKAN', 'DISETUJUI_PA', 'DISETUJUI_KAPRODI', 'DISETUJUI_BAAK', 'DITOLAK'))"
        );

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->foreign('leave_request_student_id')->references('student_id')->on('students')->restrictOnDelete();
            $table->foreign('leave_request_academic_period_id')->references('academic_period_id')->on('academic_periods')->restrictOnDelete();
            $table->foreign('leave_request_advisor_approved_by')->references('user_id')->on('users')->nullOnDelete();
            $table->foreign('leave_request_kaprodi_approved_by')->references('user_id')->on('users')->nullOnDelete();
            $table->foreign('leave_request_baak_approved_by')->references('user_id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
