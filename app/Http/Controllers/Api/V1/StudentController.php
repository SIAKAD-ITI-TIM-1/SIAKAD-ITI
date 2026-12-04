<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentPhotoRequest;
use App\Http\Requests\StudentRequest;
use App\Http\Requests\StudentUpdateRequest;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Services\AuditService;
use App\Services\StudentService;
use App\Support\AuditAction;
use App\Support\Concerns\NarrowsByScope;
use App\Support\QueryFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Student records.
 *
 * Reading the list belongs to the roles the contract names as holding `students.view`. Reading
 * one record also admits `students.view_record`, and how far that code reaches is decided by the
 * matrix, not by a list of role names: a scope of SELF means the caller's own record and the
 * students in the classes they teach, a programme or faculty scope means the students of those
 * programmes, and a university scope means every record. The list applies the same reach, so a
 * page and a detail cannot disagree about who is visible.
 */
class StudentController extends Controller
{
    use NarrowsByScope;

    public function __construct(
        private readonly StudentService $students,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /students
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'studyProgramId' => ['sometimes', 'string', 'max:2000'],
            'entryYear' => ['sometimes', 'string', 'max:200'],
            'academicStatus' => ['sometimes', 'string', 'max:200'],
            'search' => ['sometimes', 'string', 'max:100'],
        ]);

        $page = (int) ($filters['page'] ?? 1);
        $limit = (int) ($filters['limit'] ?? 20);

        // Contract §6.17: more than one value for the same filter arrives as a comma
        // list (`?entryYear=2024,2025`). Splitting and checking happen here, so the
        // service receives lists and a bad value is a 422 naming the parameter.
        $paginator = $this->students->paginate(
            [
                'studyProgramId' => QueryFilter::ids($filters, 'studyProgramId'),
                'entryYear' => QueryFilter::numbers($filters, 'entryYear', 1900, 2200),
                'academicStatus' => QueryFilter::enums($filters, 'academicStatus', ['ACTIVE', 'CUTI', 'NON_ACTIVE']),
                'search' => $filters['search'] ?? null,
            ],
            $page,
            $limit,
            $this->rowReach($request->user(), 'students.view'),
            $request->user()->user_id,
        );

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->students->present($row), $paginator->items()),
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
     * GET /students/{studentId}
     */
    public function show(Request $request, string $studentId): JsonResponse
    {
        $row = $this->students->find($studentId);

        if ($row === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if (! $this->mayRead($request, $row)) {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini');
        }

        return ApiResponse::ok($this->students->present($row), 'Data retrieved successfully', 200);
    }

    private function mayRead(Request $request, object $row): bool
    {
        $user = $request->user();

        if ($this->reachesProgramme($user, 'students.view_record', $row->student_study_program_id)) {
            return true;
        }

        if ($row->student_user_id === $user->user_id) {
            return true;
        }

        return $this->teaches($user, $row->student_id);
    }

    /**
     * Whether the caller teaches a class the student has on a plan.
     *
     * This is what SELF means for a lecturer: their own rows, and the rows of the classes they
     * were assigned — not every record in the faculty.
     */
    private function teaches(User $user, string $studentId): bool
    {
        return $this->students->teaches($user->user_id, $studentId);
    }

    /**
     * A code that reaches every record may change any photo; SELF only the caller's own.
     */
    private function mayManagePhoto(Request $request, object $row): bool
    {
        $user = $request->user();

        if ($this->reachesProgramme($user, 'students.photo_manage', $row->student_study_program_id)) {
            return true;
        }

        return $row->student_user_id === $user->user_id;
    }

    /**
     * POST /students — the record and the account behind it, in one transaction.
     */
    public function store(StudentRequest $request): JsonResponse
    {
        $input = $request->validated();

        if ($refusal = $this->advisorRefusal($input['advisorLecturerId'] ?? null)) {
            return $refusal;
        }

        $result = $this->students->create($input, $input['password'] ?? null);

        if ($result['result'] === 'duplicate_nim') {
            return ApiResponse::error('DUPLICATE_RESOURCE', 409, 'NIM sudah dipakai');
        }

        $this->audit->stateChanged($request, AuditAction::STUDENT_CREATED, $result['row']->student_id);

        return ApiResponse::ok($this->students->present($result['row']), 'Student created successfully', 201);
    }

    /**
     * PUT /students/{studentId}
     */
    public function update(StudentUpdateRequest $request, string $studentId): JsonResponse
    {
        $input = $request->validated();

        if ($refusal = $this->advisorRefusal($input['advisorLecturerId'] ?? null)) {
            return $refusal;
        }

        $result = $this->students->update($studentId, $input);

        if ($result['result'] === 'missing') {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $this->audit->stateChanged($request, AuditAction::STUDENT_UPDATED, $studentId);

        return ApiResponse::ok($this->students->present($result['row']), 'Student updated successfully', 200);
    }

    /**
     * DELETE /students/{studentId}
     */
    public function destroy(Request $request, string $studentId): Response|JsonResponse
    {
        $result = $this->students->delete($studentId);

        if ($result === 'deleted') {
            $this->audit->stateChanged($request, AuditAction::STUDENT_DELETED, $studentId);

            return response()->noContent();
        }

        return match ($result) {
            'missing' => ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada'),
            'in_use' => ApiResponse::error('STATE_CONFLICT', 409, 'Mahasiswa sudah punya KRS, hapus KRS-nya dulu'),
        };
    }

    /**
     * PUT /students/{studentId}/photo
     *
     * The contract fixes the sizes and types (FR-T1-018): `StudentPhotoRequest` refuses
     * anything over 1 MB or not an image, and the service keeps the bytes on the private
     * disk. What is left here is whose record it is.
     */
    public function uploadPhoto(StudentPhotoRequest $request, string $studentId): JsonResponse
    {
        $row = $this->students->find($studentId);

        if ($row === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if (! $this->mayManagePhoto($request, $row)) {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini');
        }

        $result = $this->students->storePhoto($studentId, $request->file('file'));

        if ($result['result'] !== 'stored') {
            return ApiResponse::error('INTERNAL_SERVER_ERROR', 500, 'Kesalahan tak terduga di server');
        }

        $this->audit->stateChanged($request, AuditAction::STUDENT_PHOTO_UPDATED, $studentId);

        return ApiResponse::ok([
            'studentId' => $studentId,
            'photoPath' => $result['photoPath'],
            'updatedAt' => $result['updatedAt'],
        ], 'Photo uploaded successfully');
    }

    /**
     * GET /students/{studentId}/photo
     *
     * The bytes themselves, not the envelope: the photo sits on the private disk
     * (FR-T1-018 AC 3), so this answer is the only way a page can show it. The access
     * rule is the one the write endpoints already use — `ADMIN_PRODI` for any record,
     * a student only their own. A record without a photo answers 404 instead of an empty
     * body that would look like a broken image.
     */
    public function showPhoto(Request $request, string $studentId): Response|JsonResponse|BinaryFileResponse
    {
        $row = $this->students->find($studentId);

        if ($row === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if (! $this->mayManagePhoto($request, $row)) {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini');
        }

        $file = $this->students->photoFile($studentId);

        if ($file === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        // `response()->file()` marks the answer public by default, which is wrong for bytes
        // that depend on the token that asked for them: a shared cache would hand one
        // student's photo to the next caller. The headers are therefore set after the
        // response exists, and `no-store` keeps it out of every cache.
        $response = response()->file(Storage::disk('local')->path($file['path']));
        $response->headers->set('Content-Type', $file['mime']);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * DELETE /students/{studentId}/photo
     *
     * The answer is 204 whether or not a photo was there: the record ends in the state the
     * caller asked for either way. Only a real removal is a change worth a row in the trail.
     */
    public function deletePhoto(Request $request, string $studentId): Response|JsonResponse
    {
        $row = $this->students->find($studentId);

        if ($row === null) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        if (! $this->mayManagePhoto($request, $row)) {
            return ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini');
        }

        $result = $this->students->removePhoto($studentId);

        if ($result['removed']) {
            $this->audit->stateChanged($request, AuditAction::STUDENT_PHOTO_REMOVED, $studentId);
        }

        return response()->noContent();
    }

    /**
     * The contract declares `advisorLecturerId`, but no table stores it yet: the ERD
     * keeps the advisor on student_periods (M04). Dropping the value silently would
     * look like it was saved, so the request is refused until the relation has a home.
     */
    private function advisorRefusal(?string $advisorLecturerId): ?JsonResponse
    {
        if ($advisorLecturerId === null || $advisorLecturerId === '') {
            return null;
        }

        return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
            ['field' => 'advisorLecturerId', 'message' => 'Relasi pembimbing belum punya tempat penyimpanan (student_periods, M04).'],
        ]);
    }
}
