<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Rename the administrative role: ADMIN_ACADEMIC becomes ADMIN_PRODI (CR-2026-11).
     *
     * A new key is used rather than an update of `role_id`, because `role_user` points at
     * it: the pivot rows are moved first, then the old row is removed. The operation is
     * written to survive both states — a database where the old row exists (staging and
     * production) and a fresh one where the seeder already wrote the new key.
     */
    public function up(): void
    {
        $lama = 'role_admin_academic';
        $baru = 'role_admin_prodi';

        if (! DB::table('roles')->where('role_id', $baru)->exists()) {
            DB::table('roles')->insert(['role_id' => $baru, 'role_name' => 'ADMIN_PRODI']);
        }

        DB::table('role_user')
            ->where('role_user_role_id', $lama)
            ->update(['role_user_role_id' => $baru]);

        DB::table('roles')->where('role_id', $lama)->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $lama = 'role_admin_academic';
        $baru = 'role_admin_prodi';

        if (! DB::table('roles')->where('role_id', $lama)->exists()) {
            DB::table('roles')->insert(['role_id' => $lama, 'role_name' => 'ADMIN_ACADEMIC']);
        }

        DB::table('role_user')
            ->where('role_user_role_id', $baru)
            ->update(['role_user_role_id' => $lama]);

        DB::table('roles')->where('role_id', $baru)->delete();
    }
};
