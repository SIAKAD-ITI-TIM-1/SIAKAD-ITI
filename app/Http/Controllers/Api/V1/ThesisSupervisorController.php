<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ThesisSupervisorRequest;
use App\Http\Responses\ApiResponse;
use App\Services\AuditService;
use App\Services\ThesisSupervisorService;
use App\Support\AuditAction;
use App\Support\Concerns\NarrowsByScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Who supervises and who examines one thesis (ERD T53, CR-2026-10 Paket D, BR-040).
 *
 * Three accounts see the list, and each for a different reason: the student whose work it is,
 * the lecturer named on it, and the programme office that assigns it. The student asks about
 * their own work or is told nothing (404, the same answer KRS gives), the lecturer is answered
 * only for a thesis that names them, and the office is narrowed by the study programme their
 * `thesis_supervisors.*` grant covers.
 *
 * Writing is the office alone — the contract lists ADMIN_PRODI — and the same programme
 * narrowing applies, so an office cannot hand out a supervisor for a programme it does not
 * hold.
 */
class ThesisSupervisorController extends Controller
{
    use NarrowsByScope;

    public function __construct(
        private readonly ThesisSupervisorService $supervisors,
        private readonly AuditService $audit,
    ) {}

    /**
     * GET /theses/{thesisId}/supervisors — supervisors and examiners of one thesis.
     */
    public function index(Request $request, string $thesisId): JsonResponse
    {
        [$thesis, $refusal] = $this->reachable($request, $thesisId, 'thesis_supervisors.view');

        if ($refusal !== null) {
            return $refusal;
        }

        $rows = $this->supervisors->listForThesis($thesis);

        return ApiResponse::ok(
            array_map(fn (object $row) => $this->supervisors->present($row), $rows),
            'List retrieved successfully',
            200,
            ['totalItems' => count($rows)],
        );
    }

    /**
     * POST /theses/{thesisId}/supervisors — name one lecturer for one role.
     */
    public function store(ThesisSupervisorRequest $request, string $thesisId): JsonResponse
    {
        [$thesis, $refusal] = $this->reachable($request, $thesisId, 'thesis_supervisors.manage');

        if ($refusal !== null) {
            return $refusal;
        }

        $input = $request->validated();

        $result = $this->supervisors->assign(
            $thesis,
            (string) $input['lecturerId'],
            (string) $input['role'],
        );

        if ($result['status'] === 'duplicate') {
            return ApiResponse::error('VALIDATION_ERROR', 422, 'Isi permintaan tidak memenuhi aturan', [
                ['field' => 'role', 'message' => 'Dosen itu sudah memegang peran tersebut pada tugas akhir ini'],
            ]);
        }

        $row = $result['row'];

        $this->audit->stateChanged($request, AuditAction::THESIS_SUPERVISOR_ASSIGNED, $row->thesis_supervisor_id, [
            'thesisId' => $thesis->thesis_id,
            'role' => $row->thesis_supervisor_role,
        ]);

        return ApiResponse::ok(
            $this->supervisors->present($row),
            'Supervisor assigned successfully',
            201,
        );
    }

    /**
     * DELETE /theses/{thesisId}/supervisors/{thesisSupervisorId} — withdraw one assignment.
     */
    public function destroy(Request $request, string $thesisId, string $thesisSupervisorId): JsonResponse
    {
        [$thesis, $refusal] = $this->reachable($request, $thesisId, 'thesis_supervisors.manage');

        if ($refusal !== null) {
            return $refusal;
        }

        if (! $this->supervisors->remove($thesis, $thesisSupervisorId)) {
            return ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada');
        }

        $this->audit->stateChanged($request, AuditAction::THESIS_SUPERVISOR_REMOVED, $thesisSupervisorId, [
            'thesisId' => $thesis->thesis_id,
        ]);

        return response()->json(null, 204);
    }

    /**
     * The thesis this call is about, or the answer to send instead.
     *
     * A caller holding a student record is treated as that student and nothing else. A caller
     * holding a lecturer record is answered only when the thesis names them, at the thesis or
     * at its proposal: the row already says who supervises the work, so the programme a
     * lecturer's `SELF` grant covers adds nothing. Anyone else is staff, and the matrix decides
     * how far their code reaches.
     *
     * @return array{0: object|null, 1: JsonResponse|null} thesis, refusal
     */
    private function reachable(Request $request, string $thesisId, string $code): array
    {
        $thesis = $this->supervisors->thesis($thesisId);

        if ($thesis === null) {
            return [null, ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada')];
        }

        $user = $request->user();
        $userId = (string) $user->user_id;

        $student = DB::table('students')->where('student_user_id', $userId)->first();

        if ($student !== null) {
            return $student->student_id === $thesis->thesis_student_id
                ? [$thesis, null]
                : [null, ApiResponse::error('RESOURCE_NOT_FOUND', 404, 'Data yang diminta tidak ada')];
        }

        $lecturer = DB::table('lecturers')->where('lecturer_user_id', $userId)->first();

        if ($lecturer !== null) {
            return $this->namedOn($thesis, (string) $lecturer->lecturer_id)
                ? [$thesis, null]
                : [null, ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini')];
        }

        $programId = $this->programOf($thesis);

        return $this->reachesProgramme($user, $code, $programId)
            ? [$thesis, null]
            : [null, ApiResponse::error('FORBIDDEN_ACCESS', 403, 'Role tidak berhak atas data atau aksi ini')];
    }

    /**
     * Whether the thesis names this lecturer, at the thesis or at its proposal.
     */
    private function namedOn(object $thesis, string $lecturerId): bool
    {
        return DB::table('thesis_supervisors')
            ->where('thesis_supervisor_lecturer_id', $lecturerId)
            ->where(function ($query) use ($thesis): void {
                $query->where('thesis_supervisor_thesis_id', $thesis->thesis_id);

                if ($thesis->thesis_source_proposal_id !== null) {
                    $query->orWhere('thesis_supervisor_proposal_id', $thesis->thesis_source_proposal_id);
                }
            })
            ->exists();
    }

    /**
     * The study programme the work belongs to: the one the student is enrolled in.
     */
    private function programOf(object $thesis): ?string
    {
        $programId = DB::table('students')
            ->where('student_id', $thesis->thesis_student_id)
            ->value('student_study_program_id');

        return $programId === null ? null : (string) $programId;
    }
}
