<?php

namespace App\Http\Controllers;

use App\Services\AcademicWorkService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MateriTugasController extends Controller
{
    public function __construct(private AcademicWorkService $academicWorkService) {}

    public function index(Request $request): View
    {
        $courses = $this->academicWorkService->courses();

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

        $tasks = $this->academicWorkService->tasks();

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
            'sessionNumbers' => $this->academicWorkService->sessionNumbers(),
            'attendanceStatuses' => $this->academicWorkService->attendanceStatuses(),
            'materials' => $visibleMaterials,
            'tasks' => $visibleTasks,
            'type' => $type,
            'course' => $course,
            'isLecturer' => session('sia_role') === 'dosen',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'course_code' => ['required', Rule::in(array_column($this->academicWorkService->courses(), 'code'))],
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'deadline' => ['required', 'date_format:Y-m-d'],
        ]);

        $this->academicWorkService->addTask(
            $validated['course_code'],
            $validated['title'],
            $validated['description'] ?? '',
            $validated['deadline'],
        );

        return redirect()
            ->route('materi-tugas.index', ['jenis' => 'tugas'])
            ->with('success', 'Tugas berhasil ditambahkan dan tersedia untuk Mahasiswa.');
    }
}
