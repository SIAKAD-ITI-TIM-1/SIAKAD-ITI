<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Consultation sessions and the conversation inside them (ERD T09, T55;
     * CR-2026-10 Paket D, issue #171).
     *
     * The session used to carry one message written by the student, so the answer had
     * nowhere to go. `consultation_messages` holds both sides now, and `last_post_at` on the
     * session is what sorts the advisor's queue without walking every thread.
     *
     * No `message` column: the contract still shows `Consultation.message` as nullable, but
     * the value it used to hold is the first row of the thread, which is where the frontend
     * reads it from now.
     */
    public function up(): void
    {
        Schema::create('consultations', function (Blueprint $table) {
            $table->string('consultation_id', 64)->primary();
            $table->string('consultation_student_id', 64);
            $table->string('consultation_advisor_lecturer_id', 64);
            $table->string('consultation_academic_period_id', 64);
            $table->date('consultation_date');
            $table->string('consultation_topic', 191);
            $table->text('consultation_discussion');
            $table->string('consultation_status', 16)->default('OPEN');
            $table->boolean('consultation_krs_approved')->default(false);
            $table->timestamp('consultation_last_post_at')->nullable();

            $table->index('consultation_student_id', 'consultations_student_index');

            $table->foreign('consultation_student_id')->references('student_id')->on('students')->cascadeOnDelete();
            $table->foreign('consultation_advisor_lecturer_id')->references('lecturer_id')->on('lecturers')->restrictOnDelete();
            $table->foreign('consultation_academic_period_id')->references('academic_period_id')->on('academic_periods')->restrictOnDelete();
        });

        DB::statement(
            'alter table consultations add constraint consultations_status_check '
            ."check (consultation_status in ('OPEN', 'CLOSED', 'CANCELLED'))"
        );

        Schema::create('consultation_messages', function (Blueprint $table) {
            $table->string('consultation_message_id', 64)->primary();
            $table->string('consultation_message_consultation_id', 64);
            $table->string('consultation_message_sender_user_id', 64);
            $table->text('consultation_message_body');

            // A message is never edited, so there is one timestamp and not two.
            $table->timestamp('consultation_message_created_at');

            $table->index(
                ['consultation_message_consultation_id', 'consultation_message_created_at'],
                'consultation_messages_thread_index'
            );

            $table->foreign('consultation_message_consultation_id')->references('consultation_id')->on('consultations')->cascadeOnDelete();
            $table->foreign('consultation_message_sender_user_id')->references('user_id')->on('users')->cascadeOnDelete();
        });

        // The bound the form shows, the validator enforces, and the table keeps cannot drift
        // apart: an empty message is a mis-click, and a thread column holds a sentence.
        DB::statement(
            'alter table consultation_messages add constraint consultation_messages_body_check '
            .'check (char_length(btrim(consultation_message_body)) between 1 and 2000)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_messages');
        Schema::dropIfExists('consultations');
    }
};
