<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class MateriTugasController extends Controller
{
    public function index(Request $request): View
    {
        $courses = [
            ['code' => 'IF201', 'name' => 'Pemrograman Web'],
            ['code' => 'IF203', 'name' => 'Basis Data'],
            ['code' => 'IF205', 'name' => 'Interaksi Manusia dan Komputer'],
            ['code' => 'IF207', 'name' => 'Rekayasa Perangkat Lunak'],
            ['code' => 'IF209', 'name' => 'Jaringan Komputer'],
            ['code' => 'IF211', 'name' => 'Statistika'],
        ];

        $materials = [
            [
                'course_code' => 'IF201',
                'course' => 'Pemrograman Web',
                'title' => 'Pengenalan REST API',
                'description' => 'Konsep endpoint, metode HTTP, dan format JSON sebagai dasar tugas REST API Katalog Buku.',
                'published_at' => '2 Nov 2026',
                'lecturer' => 'Dr. Rina Kartika, M.Kom.',
            ],
            [
                'course_code' => 'IF203',
                'course' => 'Basis Data',
                'title' => 'Modul Praktikum 5: Normalisasi',
                'description' => 'Ringkasan bentuk normal dan contoh penerapannya pada rancangan basis data.',
                'published_at' => '2 Nov 2026',
                'lecturer' => 'Agus Prasetyo, S.T., M.T.',
            ],
            [
                'course_code' => 'IF205',
                'course' => 'Interaksi Manusia dan Komputer',
                'title' => 'Prinsip desain antarmuka',
                'description' => 'Materi hierarki visual, konsistensi, dan dasar penyusunan wireframe aplikasi.',
                'published_at' => '3 Nov 2026',
                'lecturer' => 'Nur Aini Lubis, S.Kom., M.Sc.',
            ],
        ];

        $tasks = [
            [
                'course_code' => 'IF201',
                'course' => 'Pemrograman Web',
                'title' => 'Tugas 2: REST API Katalog Buku',
                'deadline' => 'Senin, 2 Nov 2026, 23.59 WIB',
                'status' => 'Belum dikumpulkan',
            ],
            [
                'course_code' => 'IF203',
                'course' => 'Basis Data',
                'title' => 'Laporan Praktikum 5: Normalisasi',
                'deadline' => 'Rabu, 4 Nov 2026, 12.00 WIB',
                'status' => 'Belum dikumpulkan',
            ],
            [
                'course_code' => 'IF205',
                'course' => 'Interaksi Manusia dan Komputer',
                'title' => 'Rancangan Wireframe Aplikasi',
                'deadline' => 'Minggu, 15 Nov 2026, 23.59 WIB',
                'status' => 'Belum dikumpulkan',
            ],
        ];

        $type = $request->query('jenis', 'semua');
        if (! is_string($type) || ! in_array($type, ['semua', 'materi', 'tugas'], true)) {
            $type = 'semua';
        }

        $course = $request->query('mata_kuliah', 'semua');
        $courseCodes = array_column($courses, 'code');
        if (! is_string($course) || ($course !== 'semua' && ! in_array($course, $courseCodes, true))) {
            $course = 'semua';
        }

        $matchesCourse = static fn (array $item): bool => $course === 'semua' || $item['course_code'] === $course;

        $visibleMaterials = in_array($type, ['semua', 'materi'], true)
            ? array_values(array_filter($materials, $matchesCourse))
            : [];
        $visibleTasks = in_array($type, ['semua', 'tugas'], true)
            ? array_values(array_filter($tasks, $matchesCourse))
            : [];

        return view('materi-tugas.index', [
            'courses' => $courses,
            'materials' => $visibleMaterials,
            'tasks' => $visibleTasks,
            'type' => $type,
            'course' => $course,
        ]);
    }
}
