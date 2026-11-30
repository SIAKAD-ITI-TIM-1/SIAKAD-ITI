<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seed one demo account per contract role, so the sign-in flow and the role
 * guards can be exercised on a fresh database.
 *
 * The password never lives in the repository: it is read from DEMO_SEED_PASSWORD
 * and, when that variable is empty, no demo account is created at all. Keys are
 * deterministic (`usr_1153000001`, `std_1153000001`, `lec_0415088501`) so that
 * repeating the seed updates the same rows instead of adding new ones.
 */
class DemoIdentitySeeder extends Seeder
{
    /**
     * The password to hash for every demo account; null falls back to the
     * DEMO_SEED_PASSWORD environment variable.
     */
    public function __construct(private ?string $password = null) {}

    /**
     * @var list<array<string, mixed>>
     */
    private const ACCOUNTS = [
        [
            'identifier' => '1153000001',
            'full_name' => 'Budi Santoso',
            'roles' => ['role_student'],
            'profile' => 'student',
            'student' => ['student_study_program_id' => 'sp_teknik_informatika', 'student_curriculum_id' => 'cur_ti_2025', 'student_entry_year' => 2025],
        ],
        [
            'identifier' => '1153000002',
            'full_name' => 'Siti Nurhaliza',
            'roles' => ['role_student'],
            'profile' => 'student',
            'student' => ['student_study_program_id' => 'sp_sistem_informasi', 'student_curriculum_id' => 'cur_si_2025', 'student_entry_year' => 2025],
        ],
        [
            'identifier' => '0415088501',
            'full_name' => 'Ahmad Fauzi',
            'roles' => ['role_lecturer', 'role_academic_advisor'],
            'profile' => 'lecturer',
            'lecturer' => ['lecturer_unit_id' => '55201'],
        ],
        [
            'identifier' => '9000000001',
            'full_name' => 'Rina Kartika',
            'roles' => ['role_admin_academic'],
            'profile' => null,
        ],
        [
            'identifier' => '9000000002',
            'full_name' => 'Hendra Wijaya',
            'roles' => ['role_baak'],
            'profile' => null,
        ],
        [
            'identifier' => '9000000003',
            'full_name' => 'Dewi Lestari',
            'roles' => ['role_kaprodi'],
            'profile' => null,
        ],
        [
            'identifier' => '9000000004',
            'full_name' => 'Agus Pratama',
            'roles' => ['role_mbkm_advisor'],
            'profile' => null,
        ],
    ];

    public function run(): void
    {
        $password = $this->password ?? (string) env('DEMO_SEED_PASSWORD', '');

        if ($password === '') {
            $this->command?->warn('DEMO_SEED_PASSWORD is empty: the demo accounts were skipped.');

            return;
        }

        foreach (self::ACCOUNTS as $account) {
            $user = User::where('user_identifier', $account['identifier'])->first();

            // forceFill, not create(): `db:seed` wraps a seeder in Model::unguarded(),
            // but PHPUnit calls this class directly, and a plain fill() silently drops
            // the primary key because `user_id` is not in #[Fillable]. Writing the
            // attributes explicitly keeps both entry points identical.
            if ($user === null) {
                $user = new User;
                $user->forceFill([
                    'user_id' => 'usr_'.$account['identifier'],
                    'user_identifier' => $account['identifier'],
                    'user_password_hash' => $password,
                    'user_full_name' => $account['full_name'],
                    'user_email' => $account['identifier'].'@demo.siakad.test',
                    'user_email_verified_at' => now(),
                    'user_language' => 'ID',
                    'user_status' => 'ACTIVE',
                ])->save();
            }

            $user->roles()->sync($account['roles']);

            if ($account['profile'] === 'student') {
                DB::table('students')->upsert([$account['student'] + [
                    'student_id' => 'std_'.$account['identifier'],
                    'student_user_id' => $user->user_id,
                    'student_nim' => $account['identifier'],
                    'student_full_name' => $account['full_name'],
                    'student_system' => 'Reguler',
                    'student_status' => 'AKTIF',
                ]], ['student_id'], [
                    'student_user_id',
                    'student_nim',
                    'student_full_name',
                    'student_study_program_id',
                    'student_curriculum_id',
                    'student_entry_year',
                    'student_system',
                    'student_status',
                ]);
            }

            if ($account['profile'] === 'lecturer') {
                DB::table('lecturers')->upsert([$account['lecturer'] + [
                    'lecturer_id' => 'lec_'.$account['identifier'],
                    'lecturer_user_id' => $user->user_id,
                    'lecturer_nidn' => $account['identifier'],
                    'lecturer_full_name' => $account['full_name'],
                    'lecturer_status' => 'AKTIF',
                ]], ['lecturer_id'], [
                    'lecturer_user_id',
                    'lecturer_nidn',
                    'lecturer_full_name',
                    'lecturer_unit_id',
                    'lecturer_status',
                ]);
            }
        }
    }
}
