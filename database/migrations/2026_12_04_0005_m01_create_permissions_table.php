<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create permissions (ERD T50, CR-2026-10 Paket A, issue #168).
     *
     * The catalogue of atomic permission codes: one row per code the contract can name,
     * filled from `config/permissions.php` by PermissionSeeder. Authority stops being a
     * list of role names in code as soon as the gate reads these rows instead; nothing
     * here decides who holds a code — that is `role_permission`, which arrives with the
     * next migration so this one stays a plain vocabulary.
     *
     * `permission_code` is unique because a code outlives the path that first carried it
     * (`krs.submit` still means the same thing if the endpoint moves). `permission_group`
     * is indexed on its own: the matrix screen reads the catalogue grouped, never flat.
     */
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('permission_id', 64)->primary();
            $table->string('permission_code', 96)->unique();
            $table->string('permission_group', 32)->index();
            $table->string('permission_label', 128);
            $table->text('permission_description')->nullable();
            $table->timestamp('permission_created_at')->nullable();
            $table->timestamp('permission_updated_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
