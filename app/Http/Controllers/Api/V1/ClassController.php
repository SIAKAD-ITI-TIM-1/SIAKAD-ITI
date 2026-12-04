<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClassRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\GradeService;
use App\Support\AuditAction;
use App\Support\Concerns\NarrowsByScope;
use App\Support\QueryFilter;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Classes: a course offered in an academic period, taught by one lecturer.
 *
 * The contract declares nine list filters. All nine are read here —
 * `academicPeriodId`, `courseId`, `semester`, `totalCredits`, `classSystem`,
 * `hasSchedule`, `isRetake`, plus the pagination pair — and every value may be sent as a
 * comma-separated list (contract 6.17). Without `academicPeriodId` the list is the
 * active period only, because the contract describes this endpoint as "the classes
 * offered in the running period".
 *
 * `hasSchedule` reads the meeting table from T-18 (issue #143) and `isRetake` reads the
 * caller's own locked grades (issue #144): a retake is a course whose best attempt does not
 * pass. The second filter is about the caller's record, so a staff account asking for it has
 * nothing to narrow by and is answered 422 with the parameter named.
 *
 * How far `classes.view` reaches narrows the list by study programme, and only by that. SELF
 * is deliberately not applied here: this list is the catalogue a KRS is filled from, so
 * narrowing it to the caller's own classes would hide the classes they are choosing between.
 */
class ClassController extends Controller
{
    use NarrowsByScope;

    /**
     * GET /classes
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'academicPeriodId' => ['sometimes', 'string', 'max:2000'],
            'courseId' => ['sometimes', 'string', 'max:2000'],
            'semester' => ['sometimes', 'string', 'max:200'],
            'totalCredits' => ['sometimes', 'string', 'max:200'],
            'classSystem' => ['sometimes', 'string', 'max:60'],
            // A query string carries a boolean as the word `true` or `false`, which
            // Laravel's own boolean rule refuses; the four accepted spellings are named.
            'hasSchedule' => ['sometimes', 'in:true,false,1,0,TRUE,FALSE'],
            'isRetake' => ['sometimes', 'in:true,false,1,0,TRUE,FALSE'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);

        $query = $this->withDetails();

        // The contract calls this list "the classes offered in the running period", so
        // without the parameter the answer is the active period only. No active period
        // means nothing is offered, and the empty id keeps that an empty list.
        $periods = QueryFilter::ids($filters, 'academicPeriodId') ?? [
            DB::table('academic_periods')->where('academic_period_is_active', true)->value('academic_period_id') ?? '',
        ];

        $query->whereIn('classes.class_academic_period_id', $periods);

        // How far the caller's `classes.view` reaches (CR-2026-10 Paket A). A programme or
        // faculty scope keeps the classes of those programmes; a SELF scope is left alone on
        // purpose, because this is the catalogue a KRS is filled from.
        $reach = $this->rowReach($request->user(), 'classes.view');

        if (! $reach->reachesAll() && ! $reach->reachesOwnRowsOnly()) {
            $query->whereIn('courses.course_study_program_id', $reach->studyProgramsOrNothing());
        }

        if (($courses = QueryFilter::ids($filters, 'courseId')) !== null) {
            $query->whereIn('classes.class_course_id', $courses);
        }

        if (($semesters = QueryFilter::numbers($filters, 'semester', 1, 14)) !== null) {
            $query->whereIn('courses.course_semester', $semesters);
        }

        if (($credits = QueryFilter::numbers($filters, 'totalCredits', 1, 6)) !== null) {
            $query->whereIn('courses.course_sks', $credits);
        }

        // CR-2026-08.4: `class_system` holds REGULER, KARYAWAN, or MBKM. A value outside
        // the enum is a 422 naming the parameter, the same rule every other filter follows.
        if (($systems = QueryFilter::enums($filters, 'classSystem', ['REGULER', 'KARYAWAN', 'MBKM'])) !== null) {
            $query->whereIn('classes.class_system', $systems);
        }

        // Issue #143. The meeting table makes this filter answerable: `true` keeps the
        // classes the department has already scheduled, `false` the ones still waiting
        // for a timetable. Without the parameter nothing is narrowed.
        if (array_key_exists('hasSchedule', $filters)) {
            $meetings = fn (Builder $query) => $query->select(DB::raw(1))
                ->from('schedules')
                ->whereColumn('schedules.schedule_class_id', 'classes.class_id');

            filter_var($filters['hasSchedule'], FILTER_VALIDATE_BOOLEAN)
                ? $query->whereExists($meetings)
                : $query->whereNotExists($meetings);
        }

        // Issue #144. The filter is about the caller's own record: a course whose best
        // locked grade does not pass is a course to repeat.
        if (array_key_exists('isRetake', $filters)) {
            $student = DB::table('students')
                ->where('student_user_id', $request->user()->user_id)
                ->first();

            if ($student === null) {
                return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                    ['field' => 'isRetake', 'message' => 'Filter isRetake memakai nilai mahasiswa pemanggil; akun ini tidak punya data mahasiswa.'],
                ]);
            }

            $failed = app(GradeService::class)->failedCourseIds($student->student_id) ?: ['-'];

            filter_var($filters['isRetake'], FILTER_VALIDATE_BOOLEAN)
                ? $query->whereIn('classes.class_course_id', $failed)
                : $query->whereNotIn('classes.class_course_id', $failed);
        }

        $paginator = $query
            ->orderBy('courses.course_code')
            ->orderBy('classes.class_name')
            ->paginate(perPage: $limit, page: $page);

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->present($row), $paginator->items()),
            'List retrieved successfully',
            200,
            [
                'page' => $paginator->currentPage(),
                'limit' => $paginator->perPage(),
                'totalItems' => $paginator->total(),
                'totalPages' => $paginator->lastPage(),
            ],
        );
    }

    /**
     * POST /classes
     */
    public function store(ClassRequest $request, AuditService $audit): JsonResponse
    {
        $input = $request->validated();

        $duplicate = DB::table('classes')
            ->where('class_course_id', $input['courseId'])
            ->where('class_name', $input['name'])
            ->where('class_academic_period_id', $input['academicPeriodId'])
            ->exists();

        if ($duplicate) {
            return ApiResponse::error('DUPLICATE_RESOURCE', 409, 'Kelas dengan nama itu sudah ada pada periode tersebut');
        }

        $classId = 'cls_'.Str::ulid();

        DB::table('classes')->insert([
            'class_id' => $classId,
            'class_course_id' => $input['courseId'],
            'class_academic_period_id' => $input['academicPeriodId'],
            'class_name' => $input['name'],
            'class_parallel_code' => $input['classParallelCode'] ?? null,
            'class_system' => $input['classSystem'] ?? 'REGULER',
            'class_quota' => $input['classQuota'] ?? null,
            'class_grade_components' => null,
            'class_lecturer_id' => $input['lecturerId'],
            'class_day' => $input['day'],
            'class_start_time' => $input['startTime'],
            'class_end_time' => $input['endTime'],
            'class_room' => $input['room'],
        ]);

        $row = $this->withDetails()->where('classes.class_id', $classId)->first();

        $audit->stateChanged($request, AuditAction::CLASS_CREATED, $classId);

        return ApiResponse::ok($this->present($row), 'Class created successfully', 201);
    }

    /**
     * DELETE /classes/{classId}
     */
    public function destroy(Request $request, string $classId, AuditService $audit): JsonResponse
    {
        if (! DB::table('classes')->where('class_id', $classId)->exists()) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        DB::table('classes')->where('class_id', $classId)->delete();

        $audit->stateChanged($request, AuditAction::CLASS_DELETED, $classId);

        return response()->json(null, 204);
    }

    private function withDetails(): Builder
    {
        return DB::table('classes')
            ->join('courses', 'courses.course_id', '=', 'classes.class_course_id')
            ->join('lecturers', 'lecturers.lecturer_id', '=', 'classes.class_lecturer_id')
            ->select(
                'classes.*',
                'courses.course_code',
                'courses.course_name',
                'courses.course_sks',
                'lecturers.lecturer_full_name',
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function present(object $row): array
    {
        return [
            'classId' => $row->class_id,
            'courseId' => $row->class_course_id,
            'courseCode' => $row->course_code,
            'courseName' => $row->course_name,
            'name' => $row->class_name,
            'lecturerId' => $row->class_lecturer_id,
            'lecturerName' => $row->lecturer_full_name,
            'academicPeriodId' => $row->class_academic_period_id,
            'day' => $row->class_day,
            'startTime' => $row->class_start_time,
            'endTime' => $row->class_end_time,
            'room' => $row->class_room,
            'credits' => (int) $row->course_sks,
            'classSystem' => $row->class_system,
            'classParallelCode' => $row->class_parallel_code,
            'classQuota' => $row->class_quota === null ? null : (int) $row->class_quota,
            'classEnrolledCount' => (int) $row->class_enrolled_count,
        ];
    }
}
