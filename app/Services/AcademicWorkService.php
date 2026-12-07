<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class AcademicWorkService
{
    private const SESSION_KEY = 'sia_academic_work';

    private const GRADE_WEIGHTS = [
        'A' => 4.0,
        'AB' => 3.5,
        'B' => 3.0,
        'BC' => 2.5,
        'C' => 2.0,
        'D' => 1.0,
        'E' => 0.0,
    ];

    private const COURSES = [
        ['code' => 'IF201', 'name' => 'Pemrograman Web'],
        ['code' => 'IF203', 'name' => 'Basis Data'],
        ['code' => 'IF205', 'name' => 'Interaksi Manusia dan Komputer'],
        ['code' => 'IF207', 'name' => 'Rekayasa Perangkat Lunak'],
        ['code' => 'IF209', 'name' => 'Jaringan Komputer'],
        ['code' => 'IF211', 'name' => 'Statistika'],
    ];

    private const SESSION_COUNT = 16;

    private const ATTENDANCE_STATUSES = [
        'Hadir',
        'Tidak Hadir',
        'Izin',
        'Sakit',
        'Belum diisi',
    ];

    private const STUDENT_ATTENDANCE_STATUSES = [
        'Hadir',
        'Izin',
        'Sakit',
        'Alpa',
    ];

    /**
     * @return list<array{code: string, name: string}>
     */
    public function courses(): array
    {
        return self::COURSES;
    }

    /**
     * @return array{code: string, name: string}|null
     */
    public function course(string $courseCode): ?array
    {
        foreach (self::COURSES as $course) {
            if ($course['code'] === $courseCode) {
                return $course;
            }
        }

        return null;
    }

    /**
     * @return list<array{nim: string, name: string}>
     */
    public function studentsForCourse(string $courseCode): array
    {
        if ($this->course($courseCode) === null) {
            return [];
        }

        $students = [];
        foreach ($this->gradebook() as $record) {
            if ($record['course_code'] !== $courseCode) {
                continue;
            }

            $students[$record['student_nim']] = [
                'nim' => $record['student_nim'],
                'name' => $record['student_name'],
            ];
        }

        return array_values($students);
    }

    /**
     * @return list<array{number: int, name: string, topic: string|null, attendance_status: string, materials: list<array<string, string>>, task_grades: array<string, float>, student_attendance: array<string, string>}>
     */
    public function sessions(string $courseCode): array
    {
        if ($this->course($courseCode) === null) {
            return [];
        }

        return $this->state()['sessions'][$courseCode] ?? [];
    }

    /**
     * @return array{number: int, name: string, topic: string|null, attendance_status: string, materials: list<array<string, string>>, task_grades: array<string, float>, student_attendance: array<string, string>}|null
     */
    public function courseSession(string $courseCode, int $sessionNumber): ?array
    {
        foreach ($this->sessions($courseCode) as $session) {
            if ($session['number'] === $sessionNumber) {
                return $session;
            }
        }

        return null;
    }

    /**
     * @return array<string, array{present: int, total: int}>
     */
    public function attendanceSummaries(): array
    {
        $summaries = [];

        foreach ($this->state()['sessions'] as $courseCode => $sessions) {
            $presentCount = count(array_filter(
                $sessions,
                static fn (array $session): bool => $session['attendance_status'] === 'Hadir',
            ));

            $summaries[$courseCode] = [
                'present' => $presentCount,
                'total' => count($sessions),
            ];
        }

        return $summaries;
    }

    public function attendanceStatusForStudent(
        string $courseCode,
        int $sessionNumber,
        string $studentNim,
    ): ?string {
        $session = $this->courseSession($courseCode, $sessionNumber);
        if ($session === null) {
            return null;
        }

        return $this->resolveStudentAttendanceStatus($session, $studentNim);
    }

    /**
     * @return list<array{number: int, name: string, topic: string|null, attendance_status: string, materials: list<array<string, string>>, task_grades: array<string, float>, student_attendance: array<string, string>}>
     */
    public function sessionsForStudent(string $courseCode, string $studentNim): array
    {
        return array_map(
            function (array $session) use ($studentNim): array {
                $session['attendance_status'] = $this->resolveStudentAttendanceStatus(
                    $session,
                    $studentNim,
                ) ?? 'Belum diisi';

                return $session;
            },
            $this->sessions($courseCode),
        );
    }

    /**
     * @return array{present: int, sick: int, excused: int, absent: int, total: int}
     */
    public function attendanceSummaryForStudent(string $courseCode, string $studentNim): array
    {
        $sessions = $this->sessions($courseCode);
        $summary = [
            'present' => 0,
            'sick' => 0,
            'excused' => 0,
            'absent' => 0,
            'total' => count($sessions),
        ];

        foreach ($sessions as $session) {
            $status = $this->resolveStudentAttendanceStatus($session, $studentNim);
            if ($status === 'Hadir') {
                $summary['present']++;
            } elseif ($status === 'Sakit') {
                $summary['sick']++;
            } elseif ($status === 'Izin') {
                $summary['excused']++;
            } elseif (in_array($status, ['Alpa', 'Tidak Hadir'], true)) {
                $summary['absent']++;
            }
        }

        return $summary;
    }

    /**
     * @param  array{number: int, name: string, topic: string|null, attendance_status: string, materials: list<array<string, string>>, task_grades: array<string, float>, student_attendance: array<string, string>}  $session
     */
    private function resolveStudentAttendanceStatus(array $session, string $studentNim): ?string
    {
        $studentStatus = $session['student_attendance'][$studentNim] ?? null;
        if (is_string($studentStatus) && in_array($studentStatus, self::STUDENT_ATTENDANCE_STATUSES, true)) {
            return $studentStatus;
        }

        return $session['attendance_status'] === 'Belum diisi'
            ? null
            : $session['attendance_status'];
    }

    /**
     * @return list<string>
     */
    public function attendanceStatuses(): array
    {
        return self::ATTENDANCE_STATUSES;
    }

    /**
     * @return list<string>
     */
    public function studentAttendanceStatuses(): array
    {
        return self::STUDENT_ATTENDANCE_STATUSES;
    }

    /**
     * @return list<int>
     */
    public function sessionNumbers(): array
    {
        return range(1, self::SESSION_COUNT);
    }

    public function addSessionMaterial(
        string $courseCode,
        int $sessionNumber,
        string $sessionName,
        string $title,
        string $path,
        string $originalName,
    ): void {
        $state = $this->state();
        $sessionIndex = $this->sessionIndex($state['sessions'][$courseCode] ?? [], $sessionNumber);

        if ($sessionIndex === null) {
            throw new InvalidArgumentException('The course session is not recognized.');
        }

        $state['sessions'][$courseCode][$sessionIndex]['name'] = $sessionName;
        $state['sessions'][$courseCode][$sessionIndex]['materials'][] = [
            'id' => (string) Str::uuid(),
            'title' => $title,
            'original_name' => $originalName,
            'path' => $path,
            'uploaded_at' => now()->locale('id')->translatedFormat('j M Y'),
        ];

        $this->save($state);
    }

    public function updateSessionTopic(string $courseCode, int $sessionNumber, ?string $topic): void
    {
        $state = $this->state();
        $sessionIndex = $this->sessionIndex($state['sessions'][$courseCode] ?? [], $sessionNumber);

        if ($sessionIndex === null) {
            throw new InvalidArgumentException('The course session is not recognized.');
        }

        $topic = trim($topic ?? '');
        $state['sessions'][$courseCode][$sessionIndex]['topic'] = $topic !== '' ? $topic : null;

        $this->save($state);
    }

    public function updateAttendance(string $courseCode, int $sessionNumber, string $status): void
    {
        if (! in_array($status, self::ATTENDANCE_STATUSES, true)) {
            throw new InvalidArgumentException('The attendance status is not recognized.');
        }

        $state = $this->state();
        $sessionIndex = $this->sessionIndex($state['sessions'][$courseCode] ?? [], $sessionNumber);

        if ($sessionIndex === null) {
            throw new InvalidArgumentException('The course session is not recognized.');
        }

        $state['sessions'][$courseCode][$sessionIndex]['attendance_status'] = $status;

        $this->save($state);
    }

    /**
     * @param  array<int|string, mixed>  $studentStatuses
     */
    public function updateStudentAttendance(
        string $courseCode,
        int $sessionNumber,
        array $studentStatuses,
    ): bool {
        $state = $this->state();
        $sessionIndex = $this->sessionIndex($state['sessions'][$courseCode] ?? [], $sessionNumber);
        if ($sessionIndex === null) {
            return false;
        }

        $rosterNims = array_column($this->studentsForCourse($courseCode), 'nim');
        $submittedNims = array_map('strval', array_keys($studentStatuses));
        if (
            $rosterNims === []
            || array_diff($rosterNims, $submittedNims) !== []
            || array_diff($submittedNims, $rosterNims) !== []
        ) {
            return false;
        }

        $normalizedStatuses = [];
        foreach ($studentStatuses as $studentNim => $status) {
            $studentNim = (string) $studentNim;
            if (
                ! in_array($studentNim, $rosterNims, true)
                || ! is_string($status)
                || ! in_array($status, self::STUDENT_ATTENDANCE_STATUSES, true)
            ) {
                return false;
            }

            $normalizedStatuses[$studentNim] = $status;
        }

        $state['sessions'][$courseCode][$sessionIndex]['student_attendance'] = $normalizedStatuses;
        $this->save($state);

        return true;
    }

    /**
     * @return array<string, string>|null
     */
    public function sessionMaterial(string $courseCode, int $sessionNumber, string $materialId): ?array
    {
        $session = $this->courseSession($courseCode, $sessionNumber);

        if ($session === null) {
            return null;
        }

        foreach ($session['materials'] as $material) {
            if ($material['id'] === $materialId) {
                return $material;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function tasks(): array
    {
        return $this->state()['tasks'];
    }

    public function addTask(string $courseCode, string $title, string $description, string $deadline): void
    {
        $course = null;

        foreach (self::COURSES as $candidate) {
            if ($candidate['code'] === $courseCode) {
                $course = $candidate;
                break;
            }
        }

        if ($course === null) {
            throw new InvalidArgumentException('The task course code is not recognized.');
        }

        $state = $this->state();
        $state['tasks'][] = [
            'id' => (string) Str::uuid(),
            'course_code' => $course['code'],
            'course' => $course['name'],
            'title' => $title,
            'description' => $description,
            'deadline' => Carbon::parse($deadline)->locale('id')->translatedFormat('l, j M Y').' · 23.59 WIB',
            'status' => 'Belum dikumpulkan',
        ];

        $this->save($state);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function gradebook(): array
    {
        return $this->state()['gradebook'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function gradeManagementRecords(): array
    {
        $state = $this->state();
        $records = [];

        foreach ($state['gradebook'] as $record) {
            $sessionTaskGrades = [];

            foreach ($state['sessions'][$record['course_code']] ?? [] as $session) {
                $sessionTaskGrades[$session['number']] = $session['task_grades'][$record['student_nim']] ?? null;
            }

            $record['session_task_grades'] = $sessionTaskGrades;
            $record['scored_sessions'] = array_filter(
                $sessionTaskGrades,
                static fn (mixed $score): bool => $score !== null,
            );
            $record['exam_scores'] = $state['exam_scores'][$record['student_nim']][$record['course_code']]
                ?? ['uts' => null, 'uas' => null];
            $records[] = $record;
        }

        return $records;
    }

    /**
     * @return list<string>
     */
    public function gradeOptions(): array
    {
        return array_keys(self::GRADE_WEIGHTS);
    }

    public function updateGrade(string $studentNim, string $courseCode, string $grade): bool
    {
        $state = $this->state();

        foreach ($state['gradebook'] as $index => $record) {
            if ($record['student_nim'] === $studentNim && $record['course_code'] === $courseCode) {
                $state['gradebook'][$index]['grade'] = $grade;
                $this->save($state);

                return true;
            }
        }

        return false;
    }

    public function updateSessionTaskGrade(
        string $studentNim,
        string $courseCode,
        int $sessionNumber,
        float $score,
    ): bool {
        if (! is_finite($score) || $score < 0 || $score > 100) {
            throw new InvalidArgumentException('The task score must be between 0 and 100.');
        }

        $state = $this->state();
        if (! $this->hasGradeRecord($state['gradebook'], $studentNim, $courseCode)) {
            return false;
        }

        $sessionIndex = $this->sessionIndex($state['sessions'][$courseCode] ?? [], $sessionNumber);
        if ($sessionIndex === null) {
            return false;
        }

        $state['sessions'][$courseCode][$sessionIndex]['task_grades'][$studentNim] = round($score, 2);
        $this->save($state);

        return true;
    }

    public function updateExamScores(string $studentNim, string $courseCode, float $uts, float $uas): bool
    {
        foreach ([$uts, $uas] as $score) {
            if (! is_finite($score) || $score < 0 || $score > 100) {
                throw new InvalidArgumentException('Exam scores must be between 0 and 100.');
            }
        }

        $state = $this->state();
        if (! $this->hasGradeRecord($state['gradebook'], $studentNim, $courseCode)) {
            return false;
        }

        $state['exam_scores'][$studentNim][$courseCode] = [
            'uts' => round($uts, 2),
            'uas' => round($uas, 2),
        ];
        $this->save($state);

        return true;
    }

    /**
     * @return list<array{course_code: string, course_name: string, uts: float|null, uas: float|null}>
     */
    public function examScoresForStudent(string $studentNim): array
    {
        $records = [];

        foreach ($this->gradeManagementRecords() as $record) {
            if ($record['student_nim'] !== $studentNim) {
                continue;
            }

            $records[] = [
                'course_code' => $record['course_code'],
                'course_name' => $record['course_name'],
                'uts' => $record['exam_scores']['uts'],
                'uas' => $record['exam_scores']['uas'],
            ];
        }

        return $records;
    }

    /**
     * @param  list<array{heading: string, summary: string, rows: list<array<string, mixed>>}>  $semesterGroups
     * @return list<array{heading: string, summary: string, rows: list<array<string, mixed>>}>
     */
    public function transcriptGroups(array $semesterGroups, string $studentNim): array
    {
        foreach ($this->gradebook() as $record) {
            if ($record['student_nim'] !== $studentNim || $record['grade'] === null) {
                continue;
            }

            $groupIndex = null;

            foreach ($semesterGroups as $index => $group) {
                if (str_starts_with($group['heading'], $record['semester'].' ·')) {
                    $groupIndex = $index;
                    break;
                }
            }

            if ($groupIndex === null) {
                $semesterGroups[] = [
                    'heading' => $record['semester_heading'],
                    'summary' => '',
                    'rows' => [],
                ];
                $groupIndex = array_key_last($semesterGroups);
            }

            $weight = self::GRADE_WEIGHTS[$record['grade']];
            $semesterGroups[$groupIndex]['rows'][] = [
                'code' => $record['course_code'],
                'name' => $record['course_name'],
                'sks' => $record['sks'],
                'grade' => $record['grade'],
                'weight' => number_format($weight, 2, ',', '.'),
                'total' => number_format($record['sks'] * $weight, 2, ',', '.'),
                'note' => $this->isPassingGrade($record['grade']) ? '' : 'TIDAK LULUS',
            ];
            $semesterGroups[$groupIndex]['summary'] = $this->groupSummary($semesterGroups[$groupIndex]['rows']);
        }

        return array_values($semesterGroups);
    }

    /**
     * @param  list<array{heading: string, summary: string, rows: list<array<string, mixed>>}>  $semesterGroups
     * @return array{ipk: string, totalBobot: string, totalSksDihitung: int, totalSksLulus: int, bebanSksSemesterIni: int}
     */
    public function transcriptSummary(array $semesterGroups): array
    {
        $attemptedSks = 0;
        $passedSks = 0;
        $weightedPoints = 0.0;

        foreach ($semesterGroups as $group) {
            foreach ($group['rows'] as $row) {
                $grade = $row['grade'];
                if (! array_key_exists($grade, self::GRADE_WEIGHTS)) {
                    continue;
                }

                $attemptedSks += $row['sks'];
                $weightedPoints += $row['sks'] * self::GRADE_WEIGHTS[$grade];

                if ($this->isPassingGrade($grade)) {
                    $passedSks += $row['sks'];
                }
            }
        }

        return [
            'ipk' => number_format($attemptedSks > 0 ? $weightedPoints / $attemptedSks : 0, 2, ',', '.'),
            'totalBobot' => number_format($weightedPoints, 2, ',', '.'),
            'totalSksDihitung' => $attemptedSks,
            'totalSksLulus' => $passedSks,
            'bebanSksSemesterIni' => $this->state()['current_semester_sks'],
        ];
    }

    public function clearSessionData(): void
    {
        $state = session(self::SESSION_KEY, []);
        $disk = Storage::disk('local');
        $sessionsByCourse = is_array($state) ? ($state['sessions'] ?? []) : [];

        foreach ($sessionsByCourse as $sessions) {
            foreach ($sessions as $session) {
                foreach ($session['materials'] ?? [] as $material) {
                    $path = $material['path'] ?? null;

                    if (is_string($path) && $disk->exists($path) && ! $disk->delete($path)) {
                        throw new RuntimeException('An uploaded course material could not be removed.');
                    }
                }
            }
        }

        session()->forget(self::SESSION_KEY);
    }

    /**
     * @return array{tasks: list<array<string, mixed>>, gradebook: list<array<string, mixed>>, current_semester_sks: int, exam_scores: array<string, mixed>, sessions: array<string, list<array<string, mixed>>>}
     */
    private function state(): array
    {
        $state = session(self::SESSION_KEY);

        if (! is_array($state) || ! isset($state['tasks'], $state['gradebook'], $state['current_semester_sks'])) {
            $state = $this->initialState();
            $this->save($state);
        } else {
            $sessions = is_array($state['sessions'] ?? null) ? $state['sessions'] : [];
            $initializedSessions = $this->mergeSessions($sessions);

            $examScores = is_array($state['exam_scores'] ?? null) ? $state['exam_scores'] : [];
            $initializedExamScores = $this->mergeExamScores($examScores, $state['gradebook']);
            if ($sessions !== $initializedSessions || $examScores !== $initializedExamScores) {
                $state['sessions'] = $initializedSessions;
                $state['exam_scores'] = $initializedExamScores;
                $this->save($state);
            }
        }

        return $state;
    }

    /**
     * @param  array{tasks: list<array<string, mixed>>, gradebook: list<array<string, mixed>>, current_semester_sks: int, exam_scores: array<string, mixed>, sessions: array<string, list<array<string, mixed>>>}  $state
     */
    private function save(array $state): void
    {
        session([self::SESSION_KEY => $state]);
    }

    /**
     * @return array{tasks: list<array<string, mixed>>, gradebook: list<array<string, mixed>>, current_semester_sks: int, exam_scores: array<string, mixed>, sessions: array<string, list<array<string, mixed>>>}
     */
    private function initialState(): array
    {
        return [
            'tasks' => [
                [
                    'id' => 'seed-if201',
                    'course_code' => 'IF201',
                    'course' => 'Pemrograman Web',
                    'title' => 'Tugas 2: REST API Katalog Buku',
                    'description' => '',
                    'deadline' => 'Senin, 2 Nov 2026, 23.59 WIB',
                    'status' => 'Belum dikumpulkan',
                ],
                [
                    'id' => 'seed-if203',
                    'course_code' => 'IF203',
                    'course' => 'Basis Data',
                    'title' => 'Laporan Praktikum 5: Normalisasi',
                    'description' => '',
                    'deadline' => 'Rabu, 4 Nov 2026, 12.00 WIB',
                    'status' => 'Belum dikumpulkan',
                ],
                [
                    'id' => 'seed-if205',
                    'course_code' => 'IF205',
                    'course' => 'Interaksi Manusia dan Komputer',
                    'title' => 'Rancangan Wireframe Aplikasi',
                    'description' => '',
                    'deadline' => 'Minggu, 15 Nov 2026, 23.59 WIB',
                    'status' => 'Belum dikumpulkan',
                ],
            ],
            'gradebook' => [
                [
                    'student_nim' => '312020001',
                    'student_name' => 'Budi Santoso',
                    'course_code' => 'IF201',
                    'course_name' => 'Pemrograman Web',
                    'semester' => '20261',
                    'semester_heading' => '20261 · Ganjil 2026/2027 · semester 3',
                    'sks' => 3,
                    'grade' => null,
                ],
                [
                    'student_nim' => '312020001',
                    'student_name' => 'Budi Santoso',
                    'course_code' => 'IF203',
                    'course_name' => 'Basis Data',
                    'semester' => '20261',
                    'semester_heading' => '20261 · Ganjil 2026/2027 · semester 3',
                    'sks' => 3,
                    'grade' => null,
                ],
                [
                    'student_nim' => '312020002',
                    'student_name' => 'Andi Pratama',
                    'course_code' => 'IF201',
                    'course_name' => 'Pemrograman Web',
                    'semester' => '20261',
                    'semester_heading' => '20261 · Ganjil 2026/2027 · semester 3',
                    'sks' => 3,
                    'grade' => null,
                ],
                [
                    'student_nim' => '312020002',
                    'student_name' => 'Andi Pratama',
                    'course_code' => 'IF205',
                    'course_name' => 'Interaksi Manusia dan Komputer',
                    'semester' => '20261',
                    'semester_heading' => '20261 · Ganjil 2026/2027 · semester 3',
                    'sks' => 3,
                    'grade' => null,
                ],
                [
                    'student_nim' => '312020003',
                    'student_name' => 'Siti Nurhaliza',
                    'course_code' => 'IF203',
                    'course_name' => 'Basis Data',
                    'semester' => '20261',
                    'semester_heading' => '20261 · Ganjil 2026/2027 · semester 3',
                    'sks' => 3,
                    'grade' => null,
                ],
                [
                    'student_nim' => '312020003',
                    'student_name' => 'Siti Nurhaliza',
                    'course_code' => 'IF205',
                    'course_name' => 'Interaksi Manusia dan Komputer',
                    'semester' => '20261',
                    'semester_heading' => '20261 · Ganjil 2026/2027 · semester 3',
                    'sks' => 3,
                    'grade' => null,
                ],
            ],
            'current_semester_sks' => 18,
            'exam_scores' => [],
            'sessions' => $this->initialSessions(),
        ];
    }

    /**
     * @return array<string, list<array{number: int, name: string, topic: string|null, attendance_status: string, materials: list<array<string, string>>, task_grades: array<string, float>, student_attendance: array<string, string>}>>
     */
    private function initialSessions(): array
    {
        $attendanceDefaults = array_column(
            config('sia.dashboards.mahasiswa.classes', []),
            'attendance',
            'code',
        );
        $sessionsByCourse = [];

        foreach (self::COURSES as $course) {
            $presentCount = $attendanceDefaults[$course['code']]['present'] ?? 0;

            for ($sessionNumber = 1; $sessionNumber <= self::SESSION_COUNT; $sessionNumber++) {
                $sessionsByCourse[$course['code']][] = [
                    'number' => $sessionNumber,
                    'name' => 'Pertemuan '.$sessionNumber,
                    'topic' => null,
                    'attendance_status' => $sessionNumber <= $presentCount ? 'Hadir' : 'Belum diisi',
                    'materials' => [],
                    'task_grades' => [],
                    'student_attendance' => [],
                ];
            }
        }

        return $sessionsByCourse;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $storedSessions
     * @return array<string, list<array{number: int, name: string, topic: string|null, attendance_status: string, materials: list<array<string, string>>, task_grades: array<string, float>, student_attendance: array<string, string>}>>
     */
    private function mergeSessions(array $storedSessions): array
    {
        $defaultSessions = $this->initialSessions();
        $mergedSessions = [];

        foreach ($defaultSessions as $courseCode => $courseDefaults) {
            $storedByNumber = [];
            $storedCourseSessions = $storedSessions[$courseCode] ?? [];

            if (! is_array($storedCourseSessions)) {
                $storedCourseSessions = [];
            }

            foreach ($storedCourseSessions as $session) {
                if (! is_array($session) || ! isset($session['number']) || ! is_numeric($session['number'])) {
                    continue;
                }

                $number = (int) $session['number'];
                if ($number >= 1 && $number <= self::SESSION_COUNT) {
                    $storedByNumber[$number] = $session;
                }
            }

            foreach ($courseDefaults as $defaultSession) {
                $session = $storedByNumber[$defaultSession['number']] ?? [];
                $mergedSession = array_replace($defaultSession, $session);
                $mergedSession['number'] = $defaultSession['number'];
                $storedAttendance = $mergedSession['student_attendance'] ?? [];
                $mergedSession['student_attendance'] = [];
                if (is_array($storedAttendance)) {
                    foreach ($storedAttendance as $studentNim => $status) {
                        if (
                            is_string($status)
                            && in_array($status, self::STUDENT_ATTENDANCE_STATUSES, true)
                        ) {
                            $mergedSession['student_attendance'][(string) $studentNim] = $status;
                        }
                    }
                }

                $mergedSessions[$courseCode][] = $mergedSession;
            }
        }

        return $mergedSessions;
    }

    /**
     * @param  array<string, mixed>  $storedScores
     * @param  list<array<string, mixed>>  $gradebook
     * @return array<string, array<string, array{uts: float|null, uas: float|null}>>
     */
    private function mergeExamScores(array $storedScores, array $gradebook): array
    {
        $scoresByStudent = [];

        foreach ($gradebook as $record) {
            $studentNim = $record['student_nim'];
            $courseCode = $record['course_code'];
            $storedCourseScores = $storedScores[$studentNim][$courseCode] ?? [];
            if (! is_array($storedCourseScores)) {
                $storedCourseScores = [];
            }

            $scoresByStudent[$studentNim][$courseCode] = [
                'uts' => is_numeric($storedCourseScores['uts'] ?? null) ? (float) $storedCourseScores['uts'] : null,
                'uas' => is_numeric($storedCourseScores['uas'] ?? null) ? (float) $storedCourseScores['uas'] : null,
            ];
        }

        return $scoresByStudent;
    }

    /**
     * @param  list<array<string, mixed>>  $gradebook
     */
    private function hasGradeRecord(array $gradebook, string $studentNim, string $courseCode): bool
    {
        foreach ($gradebook as $record) {
            if ($record['student_nim'] === $studentNim && $record['course_code'] === $courseCode) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{number: int, name: string, topic: string|null, attendance_status: string, materials: list<array<string, string>>, task_grades: array<string, float>, student_attendance: array<string, string>}>  $sessions
     */
    private function sessionIndex(array $sessions, int $sessionNumber): ?int
    {
        foreach ($sessions as $index => $session) {
            if ($session['number'] === $sessionNumber) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function groupSummary(array $rows): string
    {
        $sks = 0;
        $weightedPoints = 0.0;

        foreach ($rows as $row) {
            $sks += $row['sks'];
            $weightedPoints += $row['sks'] * self::GRADE_WEIGHTS[$row['grade']];
        }

        $gpa = $sks > 0 ? $weightedPoints / $sks : 0;

        return $sks.' SKS · IP '.number_format($gpa, 2, ',', '.');
    }

    private function isPassingGrade(string $grade): bool
    {
        return self::GRADE_WEIGHTS[$grade] >= self::GRADE_WEIGHTS['C'];
    }
}
