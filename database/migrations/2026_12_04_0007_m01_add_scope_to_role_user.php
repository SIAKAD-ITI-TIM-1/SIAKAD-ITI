<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Let one role be held for one unit, and record who handed it out (ERD T06,
     * CR-2026-10 Paket A, issue #168).
     *
     * An ADMIN_PRODI holds their authority for one study programme, so the assignment
     * carries the unit. The column is nullable because a SELF or UNIVERSITY assignment
     * has no unit to name; the server refuses an empty unit for STUDY_PROGRAM and
     * FACULTY scopes, which is what ERD integrity rule 26 asks for — PostgreSQL cannot
     * check one table against another without a trigger.
     *
     * The old unique key (user, role) has to give way: the same role may now be held on
     * two units, but never twice on the same one. `nulls not distinct` is what makes the
     * second half true, because a plain PostgreSQL unique index treats two NULL units as
     * different rows. The primary key stays `ru_`: live rows in staging are not split.
     */
    public function up(): void
    {
        Schema::table('role_user', function (Blueprint $table) {
            $table->string('role_user_unit_id', 64)->nullable();
            $table->string('role_user_assigned_by', 64)->nullable();
            $table->timestamp('role_user_created_at')->nullable();
            $table->timestamp('role_user_updated_at')->nullable();

            $table->foreign('role_user_unit_id')->references('unit_id')->on('units')->restrictOnDelete();
            $table->foreign('role_user_assigned_by')->references('user_id')->on('users')->nullOnDelete();
        });

        DB::statement('alter table role_user drop constraint role_user_role_user_user_id_role_user_role_id_unique');
        DB::statement('alter table role_user add constraint role_user_user_role_unit_unique unique nulls not distinct (role_user_user_id, role_user_role_id, role_user_unit_id)');
    }

    /**
     * Reverse the migrations.
     *
     * Dropping the unit column fails on a database where one user holds the same role on
     * two units: the older key cannot express that. Such rows have to be resolved first.
     */
    public function down(): void
    {
        DB::statement('alter table role_user drop constraint role_user_user_role_unit_unique');
        DB::statement('alter table role_user add constraint role_user_role_user_user_id_role_user_role_id_unique unique (role_user_user_id, role_user_role_id)');

        Schema::table('role_user', function (Blueprint $table) {
            $table->dropForeign(['role_user_unit_id']);
            $table->dropForeign(['role_user_assigned_by']);
            $table->dropColumn(['role_user_unit_id', 'role_user_assigned_by', 'role_user_created_at', 'role_user_updated_at']);
        });
    }
};
