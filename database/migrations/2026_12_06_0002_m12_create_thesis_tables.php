<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Proposal, thesis, and who supervises or examines one (ERD T42, T43, T53;
     * CR-2026-10 Paket D, issue #171).
     *
     * A proposal and a thesis are two rows, not one: a proposal is an application that may be
     * refused, and a thesis is the work that starts once it is accepted, so
     * `theses.thesis_source_proposal_id` is the only thread between them.
     *
     * `thesis_supervisors` hangs off both parents, because who examines the work is decided at
     * the proposal defence as often as at the thesis defence. The check that exactly one parent
     * is filled keeps a row from claiming both, or neither.
     *
     * `theses.thesis_supervisor_names` from the earlier ERD is deliberately absent: the
     * contract's `supervisorNames` is assembled from the rows in `thesis_supervisors`, which is
     * the whole point of that table (CR-2026-10 Paket D).
     */
    public function up(): void
    {
        Schema::create('thesis_proposals', function (Blueprint $table) {
            $table->string('thesis_proposal_id', 64)->primary();
            $table->string('thesis_proposal_student_id', 64);

            $table->string('thesis_proposal_topic_id', 191)->nullable();
            $table->string('thesis_proposal_topic_en', 191)->nullable();
            $table->string('thesis_proposal_title_id', 191);
            $table->string('thesis_proposal_title_en', 191)->nullable();
            $table->text('thesis_proposal_abstract')->nullable();
            $table->timestamp('thesis_proposal_submitted_at')->nullable();
            $table->string('thesis_proposal_status', 32)->default('DRAFT');

            $table->foreign('thesis_proposal_student_id')->references('student_id')->on('students')->restrictOnDelete();
        });

        DB::statement(
            'alter table thesis_proposals add constraint thesis_proposals_status_check '
            ."check (thesis_proposal_status in ('DRAFT', 'DIAJUKAN', 'REVISI', 'DISETUJUI', 'DITOLAK'))"
        );

        Schema::create('theses', function (Blueprint $table) {
            $table->string('thesis_id', 64)->primary();
            $table->string('thesis_source_proposal_id', 64)->nullable();
            $table->string('thesis_student_id', 64);
            $table->string('thesis_title', 191);
            $table->string('thesis_stage_code', 16)->default('PROPOSAL');
            $table->decimal('thesis_score', 5, 2)->nullable();
            $table->string('thesis_status', 16)->default('AKTIF');

            $table->index('thesis_student_id', 'theses_student_index');

            $table->foreign('thesis_source_proposal_id')->references('thesis_proposal_id')->on('thesis_proposals')->nullOnDelete();
            $table->foreign('thesis_student_id')->references('student_id')->on('students')->restrictOnDelete();
        });

        DB::statement(
            "alter table theses add constraint theses_stage_check check (thesis_stage_code in ('PROPOSAL', 'SEMINAR', 'SIDANG'))"
        );
        DB::statement(
            "alter table theses add constraint theses_status_check check (thesis_status in ('AKTIF', 'SELESAI', 'GUGUR'))"
        );

        Schema::create('thesis_supervisors', function (Blueprint $table) {
            $table->string('thesis_supervisor_id', 64)->primary();
            $table->string('thesis_supervisor_proposal_id', 64)->nullable();
            $table->string('thesis_supervisor_thesis_id', 64)->nullable();
            $table->string('thesis_supervisor_lecturer_id', 64);
            $table->string('thesis_supervisor_role', 32);

            // A row is an assignment, never edited: it is created or removed.
            $table->timestamp('thesis_supervisor_created_at');

            // ERD integrity rule: one lecturer holds one role per parent, and these two keys
            // are what say so. PostgreSQL treats NULLs as distinct, so the key that names a
            // proposal never collides with the key that names a thesis.
            $table->unique(
                ['thesis_supervisor_proposal_id', 'thesis_supervisor_lecturer_id', 'thesis_supervisor_role'],
                'thesis_supervisors_proposal_role_unique'
            );
            $table->unique(
                ['thesis_supervisor_thesis_id', 'thesis_supervisor_lecturer_id', 'thesis_supervisor_role'],
                'thesis_supervisors_thesis_role_unique'
            );

            $table->foreign('thesis_supervisor_proposal_id')->references('thesis_proposal_id')->on('thesis_proposals')->cascadeOnDelete();
            $table->foreign('thesis_supervisor_thesis_id')->references('thesis_id')->on('theses')->cascadeOnDelete();
            $table->foreign('thesis_supervisor_lecturer_id')->references('lecturer_id')->on('lecturers')->cascadeOnDelete();
        });

        DB::statement(
            'alter table thesis_supervisors add constraint thesis_supervisors_role_check '
            ."check (thesis_supervisor_role in ('PEMBIMBING_1', 'PEMBIMBING_2', 'PENGUJI_1', 'PENGUJI_2'))"
        );
        DB::statement(
            'alter table thesis_supervisors add constraint thesis_supervisors_one_parent_check '
            .'check ((thesis_supervisor_proposal_id is null) <> (thesis_supervisor_thesis_id is null))'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('thesis_supervisors');
        Schema::dropIfExists('theses');
        Schema::dropIfExists('thesis_proposals');
    }
};
