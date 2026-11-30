<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClassRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Classes: a course offered in an academic period, taught by one lecturer.
 *
 * The contract declares four more list filters for the KRS screens
 * (`totalCredits`, `isRetake`, `hasSchedule`, `classSystem`). They belong to the
 * KRS slice and are not read here yet; a request that sends them still gets the
 * unfiltered list instead of an error, and this string is the record of that.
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
            'academicPeriodId' => ['sometimes', 'string', 'max:64'],
            'courseId' => ['sometimes', 'string', 'max:64'],
            'semester' => ['sometimes', 'integer', 'min:1', 'max:14'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);

        $query = $this->withDetails();

        if (isset($filters['academicPeriodId'])) {
            $query->where('classes.class_academic_period_id', $filters['academicPeriodId']);
        }

        if (isset($filters['courseId'])) {
            $query->where('classes.class_course_id', $filters['courseId']);
        }

        if (isset($filters['semester'])) {
            $query->where('courses.course_semester', $filters['semester']);
        }

        $paginator = $query
            ->orderBy('courses.course_code')
            ->orderBy('classes.class_name')
            ->paginate(perPage: $limit, page: $page);

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->present($row), $paginator->items()),
            'Daftar kelas',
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
    public function store(ClassRequest $request): JsonResponse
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

        return ApiResponse::ok($this->present($row), 'Kelas dibuat', 201);
    }

    /**
     * DELETE /classes/{classId}
     */
    public function destroy(string $classId): JsonResponse
    {
        if (! DB::table('classes')->where('class_id', $classId)->exists()) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        DB::table('classes')->where('class_id', $classId)->delete();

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
        ];
    }
}
