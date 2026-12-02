<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClassRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Support\AuditAction;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Classes: a course offered in an academic period, taught by one lecturer.
 *
 * The contract declares nine list filters. Six are read here — `academicPeriodId`,
 * `courseId`, `semester`, `totalCredits`, plus the pagination pair — and every
 * value may be sent as a comma-separated list (contract 6.17). Without
 * `academicPeriodId` the list is the active period only, because the contract
 * describes this endpoint as "the classes offered in the running period".
 *
 * The other three are declared but have nothing to filter on that the database
 * keeps today, so a request that sends them still gets the active period list
 * unchanged: `classSystem` has no column in the ERD (SRS 8.3 and the ERD only
 * carry `class_parallel_code`), `isRetake` needs the student's past grades (M04),
 * and `hasSchedule` cannot narrow anything while `class_day`,
 * `class_start_time`, and `class_end_time` are mandatory on every class. Issue
 * #98 records this.
 */
class ClassController extends Controller
{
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
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);

        $query = $this->withDetails();

        // The contract calls this list "the classes offered in the running period", so
        // without the parameter the answer is the active period only. No active period
        // means nothing is offered, and the empty id keeps that an empty list.
        $periods = $this->identifierList($filters, 'academicPeriodId') ?? [
            DB::table('academic_periods')->where('academic_period_is_active', true)->value('academic_period_id') ?? '',
        ];

        $query->whereIn('classes.class_academic_period_id', $periods);

        if (($courses = $this->identifierList($filters, 'courseId')) !== null) {
            $query->whereIn('classes.class_course_id', $courses);
        }

        if (($semesters = $this->numberList($filters, 'semester', 1, 8)) !== null) {
            $query->whereIn('courses.course_semester', $semesters);
        }

        if (($credits = $this->numberList($filters, 'totalCredits', 1, 6)) !== null) {
            $query->whereIn('courses.course_sks', $credits);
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
            'class_parallel_code' => null,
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

    /**
     * A filter that carries ids: one id, or several separated by commas.
     *
     * @param  array<string, mixed>  $filters
     * @return list<string>|null
     */
    private function identifierList(array $filters, string $key): ?array
    {
        if (! isset($filters[$key])) {
            return null;
        }

        $values = array_values(array_filter(
            array_map('trim', explode(',', (string) $filters[$key])),
            fn (string $value) => $value !== '',
        ));

        if ($values === []) {
            throw ValidationException::withMessages([
                $key => ["Parameter {$key} tidak boleh kosong."],
            ]);
        }

        return $values;
    }

    /**
     * A filter that carries whole numbers inside one range, separated by commas.
     *
     * The contract wants a 422 for a value outside the range, so the list is
     * checked value by value instead of being passed to the query as it came in.
     *
     * @param  array<string, mixed>  $filters
     * @return list<int>|null
     */
    private function numberList(array $filters, string $key, int $min, int $max): ?array
    {
        $values = $this->identifierList($filters, $key);

        if ($values === null) {
            return null;
        }

        $numbers = [];

        foreach ($values as $value) {
            if (! ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
                throw ValidationException::withMessages([
                    $key => ["Parameter {$key} berisi nilai {$min} sampai {$max}, dipisah koma bila lebih dari satu."],
                ]);
            }

            $numbers[] = (int) $value;
        }

        return $numbers;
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
        ];
    }
}
