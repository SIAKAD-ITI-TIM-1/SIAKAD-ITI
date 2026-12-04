<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create role_permission (ERD T51, CR-2026-10 Paket A, issue #168): which permission a
     * role holds, and how far that permission reaches for that role.
     *
     * The scope sits here, not on `roles`, because the same code reaches differently by
     * role: `krs.view` is SELF for a student and STUDY_PROGRAM for their advisor. That is
     * correction 1 of CR-2026-10 §2 and the reason this table is not a plain pivot.
     *
     * A row is the authority once the gate reads it; until then the same pairs live in
     * `config/permissions.php` under `grants`, and RolePermissionSeeder copies them here.
     * Deleting a role or a permission takes its rows with it, which is what makes the
     * matrix impossible to leave half-written.
     */
    public function up(): void
    {
        Schema::create('role_permission', function (Blueprint $table) {
            $table->string('role_permission_id', 64)->primary();
            $table->string('role_permission_role_id', 64);
            $table->string('role_permission_permission_id', 64);
            $table->string('role_permission_data_scope', 24);
            $table->timestamp('role_permission_created_at')->nullable();
            $table->timestamp('role_permission_updated_at')->nullable();

            $table->unique(
                ['role_permission_role_id', 'role_permission_permission_id'],
                'role_permission_pair_unique',
            );

            $table->foreign('role_permission_role_id')->references('role_id')->on('roles')->cascadeOnDelete();
            $table->foreign('role_permission_permission_id')->references('permission_id')->on('permissions')->cascadeOnDelete();
        });

        // The four scopes of ERD 8.4, enforced where a repair script cannot slip past them.
        DB::statement("alter table role_permission add constraint role_permission_data_scope_check check (role_permission_data_scope in ('SELF', 'STUDY_PROGRAM', 'FACULTY', 'UNIVERSITY'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('role_permission');
    }
};
