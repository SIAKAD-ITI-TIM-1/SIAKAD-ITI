<?php

namespace App\Http\Controllers;

use App\Services\AcademicWorkService;
use Carbon\Carbon;
use Illuminate\View\View;

class BerandaController extends Controller
{
    public function index(AcademicWorkService $academicWorkService): View
    {
        $activeRole = session('sia_role', 'mahasiswa');
        $roles = config('sia.roles', []);
        $periods = config('sia.periods', []);

        if (! isset($roles[$activeRole])) {
            $activeRole = 'mahasiswa';
        }

        $role = $roles[$activeRole];
        $dashboard = config("sia.dashboards.{$activeRole}", config('sia.dashboards.mahasiswa'));

        $viewData = [
            'dashboard' => $dashboard,
            'modules' => $role['modules'],
            'roleLabel' => $role['label'],
            'user' => session('auth_user', []),
        ];

        if ($activeRole !== 'mahasiswa') {
            return view('dashboard.home', $viewData);
        }

        $requestedPeriod = request()->query('periode', session('sia_periode', '20261'));
        $activePeriod = is_string($requestedPeriod) && array_key_exists($requestedPeriod, $periods)
            ? $requestedPeriod
            : '20261';
        $period = $periods[$activePeriod];
        $classes = $activePeriod === $dashboard['period_code'] ? $dashboard['classes'] : [];

        if ($classes !== []) {
            $studentNim = (string) session('auth_user.nim', '312020001');
            $attendanceSummaries = [];
            foreach ($classes as $class) {
                $attendanceSummaries[$class['code']] = $academicWorkService->attendanceSummaryForStudent(
                    $class['code'],
                    $studentNim,
                );
            }

            $classes = array_map(
                static fn (array $class): array => [
                    ...$class,
                    'attendance' => $attendanceSummaries[$class['code']] ?? ['present' => 0, 'total' => 16],
                ],
                $classes,
            );
        }

        $weekDayDefinitions = $dashboard['week_days'];
        $dayKeys = array_column($weekDayDefinitions, 'key');
        $requestedDay = request()->query('day', $dayKeys[0]);
        $activeDay = is_string($requestedDay) && in_array($requestedDay, $dayKeys, true)
            ? $requestedDay
            : $dayKeys[0];
        $activeDayIndex = array_search($activeDay, $dayKeys, true);
        $weekStart = Carbon::parse($period['week_start']);
        $weekDays = [];

        foreach ($weekDayDefinitions as $index => $day) {
            $dayClasses = array_filter(
                $classes,
                static fn (array $class): bool => $class['day'] === $day['key'],
            );
            $date = $weekStart->copy()->addDays($index);

            $weekDays[] = [
                ...$day,
                'date' => $date->format('j'),
                'date_label' => $date->copy()->locale('id')->translatedFormat('l, j M Y'),
                'class_count' => count($dayClasses),
                'has_classes' => $dayClasses !== [],
                'is_active' => $day['key'] === $activeDay,
                'classes' => array_values($dayClasses),
            ];
        }

        $courseColors = array_column($classes, 'color', 'code');
        $tasks = array_map(
            static fn (array $task): array => [
                'course_code' => $task['course_code'],
                'course' => $task['course'],
                'title' => $task['title'],
                'deadline' => $task['deadline'],
                'color' => $courseColors[$task['course_code']] ?? '#64748b',
            ],
            $activePeriod === $dashboard['period_code'] ? $academicWorkService->tasks() : [],
        );

        return view('dashboard.mahasiswa', [
            ...$viewData,
            'periodCode' => $activePeriod,
            'academicYear' => $period['academic_year'],
            'semesterCredits' => $activePeriod === $dashboard['period_code'] ? $dashboard['semester_credits'] : 0,
            'classes' => $classes,
            'weekDays' => $weekDays,
            'selectedDay' => $weekDays[$activeDayIndex],
            'tasks' => $tasks,
        ]);
    }
}
