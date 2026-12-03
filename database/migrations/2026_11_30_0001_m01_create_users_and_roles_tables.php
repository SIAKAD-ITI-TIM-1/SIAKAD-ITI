<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the M01 identity tables and point the scaffold tables at the new key.
     *
     * The scaffold `users` table holds no domain rows and none of its columns match
     * SRS 8.3 (`user_id`, `user_identifier`, `user_password_hash`, …), so it is
     * replaced rather than migrated column by column. `sessions` and
     * `personal_access_tokens` already exist and are only re-typed, because the
     * contract identifies a user with a prefixed string (`usr_…`), not a number.
     */
    public function up(): void
    {
        // The scaffold table is replaced only because it is empty in every
        // environment. Stop instead of deleting accounts if that ever changes.
        if (Schema::hasTable('users') && DB::table('users')->exists()) {
            throw new RuntimeException('The users table holds rows; move them before running the M01 migration.');
        }

        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id', 64)->primary();
            $table->string('user_identifier', 32)->unique();
            $table->string('user_password_hash');
            $table->string('user_full_name');
            $table->string('user_email')->nullable();
            $table->timestamp('user_email_verified_at')->nullable();
            $table->string('user_photo_path')->nullable();
            $table->string('user_language', 8)->default('ID');
            $table->string('user_status', 16)->default('ACTIVE');
            $table->timestamp('user_created_at')->nullable();
            $table->timestamp('user_updated_at')->nullable();
        });

        DB::statement("alter table users add constraint users_user_language_check check (user_language in ('ID', 'EN'))");
        DB::statement("alter table users add constraint users_user_status_check check (user_status in ('ACTIVE', 'INACTIVE'))");

        Schema::create('roles', function (Blueprint $table) {
            $table->string('role_id', 64)->primary();
            $table->string('role_name', 32)->unique();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->string('role_user_id', 64)->primary()->default(DB::raw("('ru_' || gen_random_uuid())"));
            $table->string('role_user_user_id', 64);
            $table->string('role_user_role_id', 64);
            $table->unique(['role_user_user_id', 'role_user_role_id']);
            $table->foreign('role_user_user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $table->foreign('role_user_role_id')->references('role_id')->on('roles')->cascadeOnDelete();
        });

        // The seven contract roles are fixed vocabulary (SRS 3.2), not user data.
        DB::table('roles')->insert([
            ['role_id' => 'role_student', 'role_name' => 'STUDENT'],
            ['role_id' => 'role_lecturer', 'role_name' => 'LECTURER'],
            ['role_id' => 'role_academic_advisor', 'role_name' => 'ACADEMIC_ADVISOR'],
            ['role_id' => 'role_kaprodi', 'role_name' => 'KAPRODI'],
            ['role_id' => 'role_admin_academic', 'role_name' => 'ADMIN_ACADEMIC'],
            ['role_id' => 'role_baak', 'role_name' => 'BAAK'],
            ['role_id' => 'role_mbkm_advisor', 'role_name' => 'MBKM_ADVISOR'],
        ]);

        Schema::table('sessions', function (Blueprint $table) {
            $table->string('user_id', 64)->nullable()->change();
        });

        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('tokenable_id', 64)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // PostgreSQL cannot cast a prefixed string back to bigint implicitly, and
        // tokens belong to users that are about to be dropped, so they go first.
        DB::table('personal_access_tokens')->delete();
        DB::statement('alter table personal_access_tokens alter column tokenable_id type bigint using tokenable_id::bigint');
        DB::statement(<<<'SQL'
            alter table sessions alter column user_id type bigint
            using case when user_id ~ '^[0-9]+$' then user_id::bigint end
        SQL);

        Schema::dropIfExists('role_user');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }
};
