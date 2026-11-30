<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seed the course catalogue and place each course inside its curriculum.
 *
 * Six courses per study programme, spread over semesters 1 to 4, enough for the
 * curriculum screen to show something per semester. Codes follow the ITI style
 * (`IF101`) and are unique across the catalogue, as the ERD requires. Values are
 * demo data: plausible, not the official catalogue.
 */
class CourseSeeder extends Seeder
{
    /**
     * @var list<array{curriculum_id: string, study_program_id: string, courses: list<array{string, string, int, int, string}>}>
     */
    private const CATALOGUE = [
        [
            'curriculum_id' => 'cur_ti_2025',
            'study_program_id' => 'sp_teknik_informatika',
            'courses' => [
                ['IF101', 'Algoritma dan Pemrograman', 3, 1, 'WAJIB'],
                ['IF102', 'Matematika Diskrit', 3, 1, 'WAJIB'],
                ['IF201', 'Struktur Data', 4, 2, 'WAJIB'],
                ['IF202', 'Basis Data', 3, 3, 'WAJIB'],
                ['IF301', 'Pemrograman Web', 3, 4, 'WAJIB'],
                ['IF302', 'Kecerdasan Buatan', 3, 4, 'PILIHAN'],
            ],
        ],
        [
            'curriculum_id' => 'cur_si_2025',
            'study_program_id' => 'sp_sistem_informasi',
            'courses' => [
                ['SI101', 'Pengantar Sistem Informasi', 3, 1, 'WAJIB'],
                ['SI102', 'Algoritma dan Pemrograman', 3, 1, 'WAJIB'],
                ['SI201', 'Analisis Proses Bisnis', 3, 2, 'WAJIB'],
                ['SI202', 'Perancangan Basis Data', 3, 3, 'WAJIB'],
                ['SI301', 'Sistem Enterprise', 3, 4, 'PILIHAN'],
                ['SI302', 'Manajemen Proyek TI', 3, 4, 'WAJIB'],
            ],
        ],
        [
            'curriculum_id' => 'cur_te_2025',
            'study_program_id' => 'sp_teknik_elektro',
            'courses' => [
                ['TE101', 'Rangkaian Listrik', 3, 1, 'WAJIB'],
                ['TE102', 'Fisika Dasar', 3, 1, 'WAJIB'],
                ['TE201', 'Elektronika Analog', 3, 2, 'WAJIB'],
                ['TE202', 'Sistem Digital', 3, 3, 'WAJIB'],
                ['TE301', 'Kendali Otomatis', 3, 4, 'WAJIB'],
                ['TE302', 'Energi Terbarukan', 3, 4, 'PILIHAN'],
            ],
        ],
    ];

    public function run(): void
    {
        $courses = [];
        $placements = [];

        foreach (self::CATALOGUE as $programme) {
            foreach ($programme['courses'] as [$code, $name, $sks, $semester, $type]) {
                $courses[] = [
                    'course_id' => 'crs_'.$code,
                    'course_study_program_id' => $programme['study_program_id'],
                    'course_code' => $code,
                    'course_name' => $name,
                    'course_sks' => $sks,
                    'course_semester' => $semester,
                    'course_type' => $type,
                ];

                $placements[] = [
                    'curriculum_course_id' => 'cuc_'.$code,
                    'curriculum_course_curriculum_id' => $programme['curriculum_id'],
                    'curriculum_course_course_id' => 'crs_'.$code,
                    'curriculum_course_semester' => $semester,
                ];
            }
        }

        DB::table('courses')->upsert(
            $courses,
            ['course_id'],
            ['course_study_program_id', 'course_code', 'course_name', 'course_sks', 'course_semester', 'course_type'],
        );

        DB::table('curriculum_courses')->upsert(
            $placements,
            ['curriculum_course_id'],
            ['curriculum_course_curriculum_id', 'curriculum_course_course_id', 'curriculum_course_semester'],
        );
    }
}
