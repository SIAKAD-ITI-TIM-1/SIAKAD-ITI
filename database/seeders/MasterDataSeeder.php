<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seed the master data the academic modules read: units, study programmes,
 * curricula, and academic periods.
 *
 * Every row is written with updateOrCreate so `db:seed` can be repeated without
 * duplicating anything. Values are demo data for a fictional campus; unit codes
 * and programme names only have to be plausible, not the real ITI catalogue.
 */
class MasterDataSeeder extends Seeder
{
    /**
     * @var list<array{unit_id: string, unit_name: string, unit_level: string, unit_parent_id: string|null}>
     */
    private const UNITS = [
        ['unit_id' => '032006', 'unit_name' => 'Institut Teknologi Indonesia', 'unit_level' => 'INSTITUSI', 'unit_parent_id' => null],
        ['unit_id' => '55101', 'unit_name' => 'Fakultas Teknologi Industri', 'unit_level' => 'FAKULTAS', 'unit_parent_id' => '032006'],
        ['unit_id' => '55201', 'unit_name' => 'Teknik Informatika', 'unit_level' => 'PRODI', 'unit_parent_id' => '55101'],
        ['unit_id' => '57201', 'unit_name' => 'Sistem Informasi', 'unit_level' => 'PRODI', 'unit_parent_id' => '55101'],
        ['unit_id' => '20201', 'unit_name' => 'Teknik Elektro', 'unit_level' => 'PRODI', 'unit_parent_id' => '55101'],
    ];

    /**
     * @var list<array{study_program_id: string, study_program_unit_id: string, study_program_name: string, study_program_level: string}>
     */
    private const STUDY_PROGRAMS = [
        ['study_program_id' => 'sp_teknik_informatika', 'study_program_unit_id' => '55201', 'study_program_name' => 'Teknik Informatika', 'study_program_level' => 'S1'],
        ['study_program_id' => 'sp_sistem_informasi', 'study_program_unit_id' => '57201', 'study_program_name' => 'Sistem Informasi', 'study_program_level' => 'S1'],
        ['study_program_id' => 'sp_teknik_elektro', 'study_program_unit_id' => '20201', 'study_program_name' => 'Teknik Elektro', 'study_program_level' => 'S1'],
    ];

    /**
     * @var list<array{curriculum_id: string, curriculum_study_program_id: string, curriculum_year: int, curriculum_name: string}>
     */
    private const CURRICULA = [
        ['curriculum_id' => 'cur_ti_2025', 'curriculum_study_program_id' => 'sp_teknik_informatika', 'curriculum_year' => 2025, 'curriculum_name' => 'Kurikulum 2025 Teknik Informatika'],
        ['curriculum_id' => 'cur_si_2025', 'curriculum_study_program_id' => 'sp_sistem_informasi', 'curriculum_year' => 2025, 'curriculum_name' => 'Kurikulum 2025 Sistem Informasi'],
        ['curriculum_id' => 'cur_te_2025', 'curriculum_study_program_id' => 'sp_teknik_elektro', 'curriculum_year' => 2025, 'curriculum_name' => 'Kurikulum 2025 Teknik Elektro'],
    ];

    /**
     * @var list<array<string, mixed>>
     */
    private const ACADEMIC_PERIODS = [
        [
            'academic_period_id' => 'prd_20252',
            'academic_period_name' => '2025/2026 Genap',
            'academic_period_type' => 'GENAP',
            'academic_period_is_active' => false,
            'academic_period_is_krs_phase' => false,
            'academic_period_krs_regular_deadline' => null,
            'academic_period_krs_mbkm_deadline' => null,
            'academic_period_start' => '2026-02-16',
            'academic_period_end' => '2026-06-30',
        ],
        [
            'academic_period_id' => 'prd_20261',
            'academic_period_name' => '2026/2027 Ganjil',
            'academic_period_type' => 'GANJIL',
            'academic_period_is_active' => true,
            'academic_period_is_krs_phase' => true,
            'academic_period_krs_regular_deadline' => '2026-12-07 23:59:59',
            'academic_period_krs_mbkm_deadline' => '2026-12-14 23:59:59',
            'academic_period_start' => '2026-08-17',
            'academic_period_end' => '2026-12-23',
        ],
    ];

    public function run(): void
    {
        $faculty = 'Fakultas Teknologi Industri';

        $programs = array_map(
            fn (array $program) => $program + ['study_program_faculty_name' => $faculty],
            self::STUDY_PROGRAMS,
        );

        // Parents first: a unit points at its own parent, a programme at its unit.
        // upsert keeps a repeated seed from duplicating rows (PostgreSQL ON CONFLICT).
        DB::table('units')->upsert(
            self::UNITS,
            ['unit_id'],
            ['unit_name', 'unit_level', 'unit_parent_id'],
        );

        DB::table('study_programs')->upsert(
            $programs,
            ['study_program_id'],
            ['study_program_unit_id', 'study_program_name', 'study_program_level', 'study_program_faculty_name'],
        );

        DB::table('curricula')->upsert(
            self::CURRICULA,
            ['curriculum_id'],
            ['curriculum_study_program_id', 'curriculum_year', 'curriculum_name'],
        );

        DB::table('academic_periods')->upsert(
            self::ACADEMIC_PERIODS,
            ['academic_period_id'],
            [
                'academic_period_name',
                'academic_period_type',
                'academic_period_is_active',
                'academic_period_is_krs_phase',
                'academic_period_krs_regular_deadline',
                'academic_period_krs_mbkm_deadline',
                'academic_period_start',
                'academic_period_end',
            ],
        );
    }
}
