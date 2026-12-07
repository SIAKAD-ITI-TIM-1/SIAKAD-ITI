<?php

namespace App\Http\Controllers;

use App\Services\AcademicWorkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PresensiController extends Controller
{
    private function getRecapRows(string $state): array
    {
        $webMeetings = $state === 'tercatat_tidak_hadir' ? 11 : 10;
        $webPresent = 9;
        $webSick = 1;
        $webAbsent = $state === 'tercatat_tidak_hadir' ? 1 : 0;
        $webPct = number_format(($webPresent / $webMeetings) * 100, 2, ',', '.').'%';

        return [
            ['code' => 'IF201', 'name' => 'Pemrograman Web', 'hadir' => $webPresent, 'sakit' => $webSick, 'izin' => 0, 'alpa' => $webAbsent, 'pertemuan' => $webMeetings, 'kehadiran' => $webPct, 'syarat' => 'Memenuhi'],
            ['code' => 'IF203', 'name' => 'Basis Data', 'hadir' => 10, 'sakit' => 0, 'izin' => 0, 'alpa' => 0, 'pertemuan' => 10, 'kehadiran' => '100%', 'syarat' => 'Memenuhi'],
            ['code' => 'IF209', 'name' => 'Jaringan Komputer', 'hadir' => 8, 'sakit' => 1, 'izin' => 1, 'alpa' => 0, 'pertemuan' => 10, 'kehadiran' => '80%', 'syarat' => 'Memenuhi'],
            ['code' => 'IF205', 'name' => 'Interaksi Manusia dan Komputer', 'hadir' => 6, 'sakit' => 1, 'izin' => 1, 'alpa' => 2, 'pertemuan' => 10, 'kehadiran' => '60%', 'syarat' => 'Belum memenuhi'],
            ['code' => 'IF207', 'name' => 'Rekayasa Perangkat Lunak', 'hadir' => 10, 'sakit' => 0, 'izin' => 0, 'alpa' => 0, 'pertemuan' => 10, 'kehadiran' => '100%', 'syarat' => 'Memenuhi'],
            ['code' => 'IF211', 'name' => 'Statistika', 'hadir' => 7, 'sakit' => 1, 'izin' => 0, 'alpa' => 2, 'pertemuan' => 10, 'kehadiran' => '70%', 'syarat' => 'Belum memenuhi'],
        ];
    }

    public function index(Request $request, AcademicWorkService $academicWorkService): View
    {
        if (session('sia_role') === 'dosen') {
            $courses = $academicWorkService->courses();
            $requestedCourseCode = $request->query('course_code', $courses[0]['code'] ?? '');
            $courseCode = is_string($requestedCourseCode) && $academicWorkService->course($requestedCourseCode) !== null
                ? $requestedCourseCode
                : ($courses[0]['code'] ?? '');
            $requestedSessionNumber = filter_var($request->query('session_number', 1), FILTER_VALIDATE_INT);
            $sessionNumber = is_int($requestedSessionNumber)
                && in_array($requestedSessionNumber, $academicWorkService->sessionNumbers(), true)
                    ? $requestedSessionNumber
                    : 1;
            $students = array_map(
                function (array $student) use ($academicWorkService, $courseCode, $sessionNumber): array {
                    $status = $academicWorkService->attendanceStatusForStudent(
                        $courseCode,
                        $sessionNumber,
                        $student['nim'],
                    );

                    return [
                        ...$student,
                        'attendance_status' => $status === 'Tidak Hadir' ? 'Alpa' : $status,
                    ];
                },
                $academicWorkService->studentsForCourse($courseCode),
            );

            return view('presensi.dosen', [
                'courses' => $courses,
                'courseCode' => $courseCode,
                'sessionNumber' => $sessionNumber,
                'sessionNumbers' => $academicWorkService->sessionNumbers(),
                'attendanceStatuses' => $academicWorkService->studentAttendanceStatuses(),
                'students' => $students,
            ]);
        }

        $allowedStates = [
            'default',
            'belum_diprensensi',
            'tercatat_tidak_hadir',
            'tidak_ada_kelas',
            'loading',
            'error_500',
        ];

        $state = (string) $request->query('state', 'default');
        if (! in_array($state, $allowedStates, true)) {
            $state = 'default';
        }

        $todayClasses = [];
        $subtitle = 'Periode 20261 · Senin, 2 Nov 2026, 10.15 WIB';

        if ($state === 'default') {
            $todayClasses = [
                ['name' => 'Pemrograman Web', 'meta' => 'Pertemuan 11 · 07.30–10.00 · R. 204 · Dr. Rina Kartika, M.Kom.', 'note' => 'Sudah dipresensi dosen', 'badge' => 'Hadir', 'badge_type' => 'ok'],
                ['name' => 'Basis Data', 'meta' => 'Pertemuan 11 · 13.00–15.30 · Lab. Komputer 2 · Agus Prasetyo, S.T., M.T.', 'note' => 'Kelas mulai 13.00', 'badge' => 'Belum dimulai', 'badge_type' => 'muted'],
            ];
        } elseif ($state === 'belum_diprensensi') {
            $subtitle = 'Periode 20261 · Senin, 2 Nov 2026, 08.10 WIB';
            $todayClasses = [
                ['name' => 'Pemrograman Web', 'meta' => 'Pertemuan 11 · 07.30–10.00 · R. 204 · Dr. Rina Kartika, M.Kom.', 'note' => 'Kelas sedang berlangsung. Dosen belum mencatat kehadiran pertemuan ini.', 'badge' => 'Belum dipresensi', 'badge_type' => 'warn'],
                ['name' => 'Basis Data', 'meta' => 'Pertemuan 11 · 13.00–15.30 · Lab. Komputer 2 · Agus Prasetyo, S.T., M.T.', 'note' => 'Kelas mulai 13.00', 'badge' => 'Belum dimulai', 'badge_type' => 'muted'],
            ];
        } elseif ($state === 'tercatat_tidak_hadir') {
            $todayClasses = [
                ['name' => 'Pemrograman Web', 'meta' => 'Pertemuan 11 · 07.30–10.00 · R. 204 · Dr. Rina Kartika, M.Kom.', 'note' => 'Dicatat tidak hadir di pertemuan 11. Temui dosen pengampu secara langsung.', 'badge' => 'Alfa', 'badge_type' => 'err'],
                ['name' => 'Basis Data', 'meta' => 'Pertemuan 11 · 13.00–15.30 · Lab. Komputer 2 · Agus Prasetyo, S.T., M.T.', 'note' => 'Kelas mulai 13.00', 'badge' => 'Belum dimulai', 'badge_type' => 'muted'],
            ];
        } elseif ($state === 'tidak_ada_kelas') {
            $subtitle = 'Periode 20261 · Jumat, 6 Nov 2026, 09.15 WIB';
        }

        $studentNim = (string) session('auth_user.nim', '312020001');
        $recaps = $state === 'default' && session('sia_role') === 'mahasiswa'
            ? $this->getStudentRecapRows($academicWorkService, $studentNim)
            : $this->getRecapRows($state);

        return view('presensi.index', [
            'state' => $state,
            'subtitle' => $subtitle,
            'todayClasses' => $todayClasses,
            'recaps' => $recaps,
        ]);
    }

    public function updateAttendance(Request $request, AcademicWorkService $academicWorkService): RedirectResponse
    {
        $validated = $request->validate([
            'course_code' => ['required', Rule::in(array_column($academicWorkService->courses(), 'code'))],
            'session_number' => [
                'required',
                'integer',
                Rule::in(array_map('strval', $academicWorkService->sessionNumbers())),
            ],
            'attendance_statuses' => ['required', 'array'],
            'attendance_statuses.*' => ['required', Rule::in($academicWorkService->studentAttendanceStatuses())],
        ]);

        $rosterNims = array_column(
            $academicWorkService->studentsForCourse($validated['course_code']),
            'nim',
        );
        $submittedNims = array_map('strval', array_keys($validated['attendance_statuses']));
        if (
            $rosterNims === []
            || array_diff($rosterNims, $submittedNims) !== []
            || array_diff($submittedNims, $rosterNims) !== []
        ) {
            return back()
                ->withErrors(['attendance_statuses' => 'Pilih status untuk seluruh mahasiswa pada mata kuliah ini.'])
                ->withInput();
        }

        if (! $academicWorkService->updateStudentAttendance(
            $validated['course_code'],
            (int) $validated['session_number'],
            $validated['attendance_statuses'],
        )) {
            abort(404);
        }

        return redirect()
            ->route('presensi.index', [
                'course_code' => $validated['course_code'],
                'session_number' => $validated['session_number'],
            ])
            ->with('success', 'Presensi mahasiswa berhasil disimpan.');
    }

    public function show(string $code, AcademicWorkService $academicWorkService): View
    {
        $courseCode = strtoupper($code);
        $course = $academicWorkService->course($courseCode);
        abort_if($course === null, 404);

        $studentNim = (string) session('auth_user.nim', '312020001');
        $summary = $academicWorkService->attendanceSummaryForStudent($courseCode, $studentNim);
        $total = max(1, $summary['total']);
        $recap = [
            'code' => $course['code'],
            'name' => $course['name'],
            'hadir' => $summary['present'],
            'sakit' => $summary['sick'],
            'izin' => $summary['excused'],
            'alpa' => $summary['absent'],
            'pertemuan' => $summary['total'],
            'kehadiran' => number_format(($summary['present'] / $total) * 100, 2, ',', '.').'%',
            'syarat' => 'Belum ditentukan',
        ];
        $meetings = array_map(
            static fn (array $session): array => [
                'no' => $session['number'],
                'name' => $session['name'],
                'topic' => $session['topic'] ?? '- Tidak ada topik -',
                'status' => $session['attendance_status'],
            ],
            $academicWorkService->sessionsForStudent($courseCode, $studentNim),
        );

        return view('presensi.show', [
            'recap' => $recap,
            'meetings' => $meetings,
        ]);
    }

    /**
     * @return list<array<string, int|string>>
     */
    private function getStudentRecapRows(AcademicWorkService $academicWorkService, string $studentNim): array
    {
        $rows = [];
        foreach ($academicWorkService->courses() as $course) {
            $summary = $academicWorkService->attendanceSummaryForStudent($course['code'], $studentNim);
            $total = max(1, $summary['total']);
            $rows[] = [
                'code' => $course['code'],
                'name' => $course['name'],
                'hadir' => $summary['present'],
                'sakit' => $summary['sick'],
                'izin' => $summary['excused'],
                'alpa' => $summary['absent'],
                'pertemuan' => $summary['total'],
                'kehadiran' => number_format(($summary['present'] / $total) * 100, 2, ',', '.').'%',
                'syarat' => 'Belum ditentukan',
            ];
        }

        return $rows;
    }
}
