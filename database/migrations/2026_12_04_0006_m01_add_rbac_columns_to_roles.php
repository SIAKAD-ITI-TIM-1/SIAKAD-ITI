<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Give `roles` the columns dynamic RBAC needs, and add the eighth built-in role
     * (ERD T05, CR-2026-10 Paket A, issue #168).
     *
     * `role_name` stops being a fixed list and becomes free text: the five preset roles
     * may be renamed and new roles may be created, so a name is no longer a vocabulary.
     * Only three rows keep `role_is_system = true` — SUPERADMIN, STUDENT, and LECTURER —
     * because their slug is what the code and the contract point at; the other five are
     * presets whose permission matrix an admin may rearrange.
     *
     * The display name, description, and flags are written here rather than in a seeder:
     * the eight roles are fixed vocabulary (SRS 3.2), the same reason the original M01
     * migration inserted the seven.
     */
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('role_display_name', 84)->nullable();
            $table->boolean('role_is_system')->default(false);
            $table->boolean('role_is_preset')->default(true);
            $table->text('role_description')->nullable();
            $table->timestamp('role_created_at')->nullable();
            $table->timestamp('role_updated_at')->nullable();
        });

        $roles = [
            ['role_student', 'STUDENT', 'Mahasiswa', true, 'Melihat dan mengisi data akademik miliknya sendiri.'],
            ['role_lecturer', 'LECTURER', 'Dosen', true, 'Mengampu kelas, mengisi nilai, dan mencatat presensi.'],
            ['role_academic_advisor', 'ACADEMIC_ADVISOR', 'Dosen Pembimbing Akademik', false, 'Memvalidasi rencana studi mahasiswa bimbingannya.'],
            ['role_kaprodi', 'KAPRODI', 'Ketua Program Studi', false, 'Menyetujui cuti dan mengawasi akademik program studinya.'],
            ['role_admin_prodi', 'ADMIN_PRODI', 'Administrator Program Studi', false, 'Mengelola data induk dan seluruh layanan akademik program studinya.'],
            ['role_baak', 'BAAK', 'Biro Administrasi Akademik dan Kemahasiswaan', false, 'Mengelola surat, tagihan, dan layanan administrasi tingkat institusi.'],
            ['role_mbkm_advisor', 'MBKM_ADVISOR', 'Dosen Pembimbing MBKM', false, 'Membimbing kegiatan MBKM dan konversi SKS mahasiswa.'],
            ['role_superadmin', 'SUPERADMIN', 'Super Admin Sistem', true, 'Mengatur role, matriks izin, dan penugasan; tidak mengubah nilai akademik.'],
        ];

        $now = now();

        foreach ($roles as [$id, $name, $displayName, $isSystem, $description]) {
            DB::table('roles')->updateOrInsert(
                ['role_id' => $id],
                [
                    'role_name' => $name,
                    'role_display_name' => $displayName,
                    'role_is_system' => $isSystem,
                    'role_is_preset' => true,
                    'role_description' => $description,
                    'role_updated_at' => $now,
                    'role_created_at' => $now,
                ],
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('roles')->where('role_id', 'role_superadmin')->delete();

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn([
                'role_display_name',
                'role_is_system',
                'role_is_preset',
                'role_description',
                'role_created_at',
                'role_updated_at',
            ]);
        });
    }
};
