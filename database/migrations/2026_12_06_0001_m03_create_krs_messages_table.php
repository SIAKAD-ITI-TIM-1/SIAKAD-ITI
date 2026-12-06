<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create `krs_messages` (ERD T18, CR-2026-10 §5, issue #170).
     *
     * One row per message in a plan's conversation, and both sides write into it: the
     * sender is a `users` row, so a student and their academic advisor leave rows of the
     * same shape, and the same table carries the reply. CR-2026-10 §5 renames the student
     * column to `krs_message_sender_user_id` for exactly that reason — the advisor has no
     * student row to be named by, only an account.
     *
     * No `updated_at`: a message is never edited. A thread is ordered by the pair
     * (created_at, id), which is what the index carries for the one read it serves.
     */
    public function up(): void
    {
        Schema::create('krs_messages', function (Blueprint $table) {
            $table->string('krs_message_id', 64)->primary();
            $table->string('krs_message_krs_id', 64);
            $table->string('krs_message_sender_user_id', 64);
            $table->text('krs_message_body');
            $table->timestamp('krs_message_created_at');

            $table->index(['krs_message_krs_id', 'krs_message_created_at'], 'krs_messages_thread_index');

            $table->foreign('krs_message_krs_id')->references('krs_id')->on('krs')->cascadeOnDelete();
            $table->foreign('krs_message_sender_user_id')->references('user_id')->on('users')->cascadeOnDelete();
        });

        // An empty message is a mis-click, and a thread column holds a sentence, not a file.
        // The service checks the same bound before writing; this line is what keeps a row
        // written by hand or by a seeder inside it.
        DB::statement(
            'alter table krs_messages add constraint krs_messages_body_length '
            .'check (char_length(krs_message_body) between 1 and 2000)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('krs_messages');
    }
};
