<?php

namespace App\Http\Controllers;

use App\Services\AcademicWorkService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CourseSessionController extends Controller
{
    public function index(
        Request $request,
        string $courseCode,
        AcademicWorkService $academicWorkService,
    ): View {
        $periodCode = $this->currentPeriodCode($request);
        $course = $academicWorkService->course($courseCode);
        abort_unless($course !== null, 404);
        $isLecturer = session('sia_role') === 'dosen';
        $studentNim = (string) session('auth_user.nim', '312020001');
        $sessions = $isLecturer
            ? $academicWorkService->sessions($courseCode)
            : $academicWorkService->sessionsForStudent($courseCode, $studentNim);
        $attendanceSummary = $isLecturer
            ? ($academicWorkService->attendanceSummaries()[$courseCode] ?? ['present' => 0, 'total' => 0])
            : $academicWorkService->attendanceSummaryForStudent($courseCode, $studentNim);

        return view('mata-kuliah.sessions', [
            'course' => $course,
            'sessions' => $sessions,
            'attendanceSummary' => $attendanceSummary,
            'attendanceStatuses' => $academicWorkService->attendanceStatuses(),
            'courseSchedule' => $this->courseSchedule($courseCode),
            'isLecturer' => $isLecturer,
            'studentNim' => $studentNim,
            'periodCode' => $periodCode,
        ]);
    }

    public function storeSelectedMaterial(
        Request $request,
        AcademicWorkService $academicWorkService,
    ): RedirectResponse {
        $periodCode = $this->currentPeriodCode($request);
        $validated = $request->validate([
            'material_course_code' => [
                'required',
                Rule::in(array_column($academicWorkService->courses(), 'code')),
            ],
            'material_session_number' => [
                'required',
                'integer',
                Rule::in(array_map('strval', $academicWorkService->sessionNumbers())),
            ],
            'material_topic' => ['nullable', 'string', 'max:120'],
            'material_title' => ['required', 'string', 'max:120'],
            'material_file' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $courseCode = $validated['material_course_code'];
        $sessionNumber = (int) $validated['material_session_number'];
        $session = $this->requireCourseSession($academicWorkService, $courseCode, $sessionNumber);
        $file = $validated['material_file'];

        if (! $file instanceof UploadedFile) {
            abort(422, 'File materi PDF wajib diunggah.');
        }

        $path = $file->store('course-materials', 'local');
        if (! is_string($path) || $path === '') {
            abort(500, 'File materi tidak berhasil disimpan.');
        }

        $academicWorkService->addSessionMaterial(
            $courseCode,
            $sessionNumber,
            $session['name'],
            $validated['material_title'],
            $path,
            basename($file->getClientOriginalName()),
        );

        if (($validated['material_topic'] ?? null) !== null) {
            $academicWorkService->updateSessionTopic($courseCode, $sessionNumber, $validated['material_topic']);
        }

        return redirect()
            ->route('materi-tugas.index', ['periode' => $periodCode])
            ->with('success', 'Materi PDF berhasil diunggah.');
    }

    public function updateSelectedAttendance(
        Request $request,
        AcademicWorkService $academicWorkService,
    ): RedirectResponse {
        $periodCode = $this->currentPeriodCode($request);
        $validated = $request->validate([
            'attendance_course_code' => [
                'required',
                Rule::in(array_column($academicWorkService->courses(), 'code')),
            ],
            'attendance_session_number' => [
                'required',
                'integer',
                Rule::in(array_map('strval', $academicWorkService->sessionNumbers())),
            ],
            'attendance_status' => ['required', Rule::in($academicWorkService->attendanceStatuses())],
        ]);

        $academicWorkService->updateAttendance(
            $validated['attendance_course_code'],
            (int) $validated['attendance_session_number'],
            $validated['attendance_status'],
        );

        return redirect()
            ->route('materi-tugas.index', ['periode' => $periodCode])
            ->with('success', 'Status kehadiran sesi berhasil diperbarui.');
    }

    public function storeMaterial(
        Request $request,
        string $courseCode,
        int $sessionNumber,
        AcademicWorkService $academicWorkService,
    ): RedirectResponse {
        $periodCode = $this->currentPeriodCode($request);
        $this->requireCourseSession($academicWorkService, $courseCode, $sessionNumber);

        $validated = $request->validate([
            'session_name' => ['required', 'string', 'max:100'],
            'topic' => ['nullable', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:120'],
            'file' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ]);

        $file = $validated['file'];
        if (! $file instanceof UploadedFile) {
            abort(422, 'File materi PDF wajib diunggah.');
        }

        $path = $file->store('course-materials', 'local');
        if (! is_string($path) || $path === '') {
            abort(500, 'File materi tidak berhasil disimpan.');
        }

        $academicWorkService->addSessionMaterial(
            $courseCode,
            $sessionNumber,
            $validated['session_name'],
            $validated['title'],
            $path,
            basename($file->getClientOriginalName()),
        );

        if (array_key_exists('topic', $validated)) {
            $academicWorkService->updateSessionTopic($courseCode, $sessionNumber, $validated['topic']);
        }

        return redirect()
            ->route('course-sessions.index', [
                'courseCode' => $courseCode,
                'periode' => $periodCode,
            ])
            ->with('success', 'Materi PDF berhasil diunggah.');
    }

    public function updateAttendance(
        Request $request,
        string $courseCode,
        int $sessionNumber,
        AcademicWorkService $academicWorkService,
    ): RedirectResponse {
        $periodCode = $this->currentPeriodCode($request);
        $this->requireCourseSession($academicWorkService, $courseCode, $sessionNumber);

        $validated = $request->validate([
            'attendance_status' => ['required', Rule::in($academicWorkService->attendanceStatuses())],
        ]);

        $academicWorkService->updateAttendance(
            $courseCode,
            $sessionNumber,
            $validated['attendance_status'],
        );

        return redirect()
            ->route('course-sessions.index', [
                'courseCode' => $courseCode,
                'periode' => $periodCode,
            ])
            ->with('success', 'Status kehadiran sesi berhasil diperbarui.');
    }

    public function downloadMaterial(
        Request $request,
        string $courseCode,
        int $sessionNumber,
        string $materialId,
        AcademicWorkService $academicWorkService,
    ): StreamedResponse {
        $this->currentPeriodCode($request);
        $this->requireCourseSession($academicWorkService, $courseCode, $sessionNumber);
        $material = $academicWorkService->sessionMaterial($courseCode, $sessionNumber, $materialId);
        abort_unless($material !== null, 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($material['path']), 404);

        return $disk->download($material['path'], basename($material['original_name']));
    }

    /**
     * @return array{number: int, name: string, topic: string|null, attendance_status: string, materials: list<array<string, string>>, task_grades: array<string, float>, student_attendance: array<string, string>}
     */
    private function requireCourseSession(
        AcademicWorkService $academicWorkService,
        string $courseCode,
        int $sessionNumber,
    ): array {
        $course = $academicWorkService->course($courseCode);
        abort_unless($course !== null, 404);

        $session = $academicWorkService->courseSession($courseCode, $sessionNumber);
        abort_unless($session !== null, 404);

        return $session;
    }

    private function periodCode(Request $request): string
    {
        $period = $request->query('periode', session('sia_periode', '20261'));

        return is_string($period) && array_key_exists($period, config('sia.periods', []))
            ? $period
            : '20261';
    }

    private function currentPeriodCode(Request $request): string
    {
        $periodCode = $this->periodCode($request);

        abort_unless($periodCode === config('sia.dashboards.mahasiswa.period_code'), 404);

        return $periodCode;
    }

    /**
     * @return array{day_label: string, time: string, room: string, lecturers: list<string>}
     */
    private function courseSchedule(string $courseCode): array
    {
        foreach (config('sia.dashboards.mahasiswa.classes', []) as $class) {
            if (($class['code'] ?? null) !== $courseCode) {
                continue;
            }

            $lecturers = $class['lecturers'] ?? [$class['lecturer'] ?? null];
            if (! is_array($lecturers)) {
                $lecturers = [$lecturers];
            }

            return [
                'day_label' => (string) ($class['day_label'] ?? 'Jadwal belum ditentukan'),
                'time' => (string) ($class['time'] ?? 'Waktu belum ditentukan'),
                'room' => (string) ($class['room'] ?? 'Ruang belum ditentukan'),
                'lecturers' => array_values(array_filter(
                    $lecturers,
                    static fn (mixed $lecturer): bool => is_string($lecturer) && trim($lecturer) !== '',
                )),
            ];
        }

        return [
            'day_label' => 'Jadwal belum ditentukan',
            'time' => 'Waktu belum ditentukan',
            'room' => 'Ruang belum ditentukan',
            'lecturers' => [],
        ];
    }
}
