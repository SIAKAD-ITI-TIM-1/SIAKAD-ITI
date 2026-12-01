<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the audit log table (T46 on the ERD, SRS 8.3 column dictionary).
     *
     * The table is append-only: the application writes rows and nothing else touches
     * them, so there is no update or delete path anywhere in the code.
     * `audit_log_changes` is json because the payload differs per action — the sign-in
     * events store a reason and a hashed identifier, later modules store old and new
     * values. The actor is nullable on purpose: a failed sign-in has no proven actor,
     * and storing a made-up one would be worse than storing none.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->string('audit_log_id', 64)->primary()->default(DB::raw("('aud_' || gen_random_uuid())"));
            $table->string('audit_log_user_id', 64)->nullable();
            $table->string('audit_log_action', 64);
            $table->string('audit_log_entity', 32);
            $table->string('audit_log_entity_id', 64)->nullable();
            $table->json('audit_log_changes')->default(DB::raw("'{}'::json"));
            $table->string('audit_log_ip', 45)->nullable();
            $table->timestamp('audit_log_created_at')->useCurrent();

            // Both indexes come from ERD section 4: one for "what happened to this row",
            // one for "what happened today".
            $table->index(['audit_log_entity', 'audit_log_entity_id'], 'audit_logs_entity_index');
            $table->index('audit_log_created_at', 'audit_logs_created_at_index');
        });

        // Added after the table exists, same as the other modules: the users table is
        // replaced by the M01 migration and a foreign key declared inside create() would
        // depend on the order the two migrations run.
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreign('audit_log_user_id', 'audit_logs_user_foreign')
                ->references('user_id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
