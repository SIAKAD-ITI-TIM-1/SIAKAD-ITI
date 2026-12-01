<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CourseResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Read-only master data the KRS screens need: the study programmes and the
 * curricula with the courses each one offers.
 */
class MasterDataController extends Controller
{
    /**
     * GET /study-programs
     */
    public function studyPrograms(): JsonResponse
    {
        $rows = DB::table('study_programs')
            ->orderBy('study_program_name')
            ->get()
            ->map(fn (object $row) => [
                'studyProgramId' => $row->study_program_id,
                'name' => $row->study_program_name,
                'level' => $row->study_program_level,
                'faculty' => $row->study_program_faculty_name,
                'unitId' => $row->study_program_unit_id,
            ])
            ->all();

        return ApiResponse::ok($rows, 'List retrieved successfully', 200, ['totalItems' => count($rows)]);
    }

    /**
     * GET /curricula — each curriculum with its courses, ordered by the semester
     * the curriculum offers them in.
     */
    public function curricula(): JsonResponse
    {
        $curricula = DB::table('curricula')
            ->orderBy('curriculum_study_program_id')
            ->orderBy('curriculum_year')
            ->get();

        $courses = DB::table('courses')->get()->keyBy('course_id');
        $placements = DB::table('curriculum_courses')
            ->orderBy('curriculum_course_semester')
            ->get()
            ->groupBy('curriculum_course_curriculum_id');

        $data = $curricula->map(function (object $curriculum) use ($courses, $placements) {
            $rows = Collection::make($placements->get($curriculum->curriculum_id, []))
                ->map(fn (object $placement) => $courses->get($placement->curriculum_course_course_id))
                ->filter()
                ->map(fn (object $course) => (new CourseResource((object) array_merge(
                    (array) $course,
                    ['curriculum_id' => $curriculum->curriculum_id],
                )))->resolve())
                ->values()
                ->all();

            return [
                'curriculumId' => $curriculum->curriculum_id,
                'studyProgramId' => $curriculum->curriculum_study_program_id,
                'year' => (int) $curriculum->curriculum_year,
                'name' => $curriculum->curriculum_name,
                'courses' => $rows,
            ];
        })->all();

        return ApiResponse::ok($data, 'List retrieved successfully', 200, ['totalItems' => count($data)]);
    }
}
