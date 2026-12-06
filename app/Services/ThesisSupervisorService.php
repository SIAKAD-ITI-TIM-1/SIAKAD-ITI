<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Who supervises and who examines one thesis (ERD T53, CR-2026-10 Paket D).
 *
 * A row names its parent twice over: either the proposal it was decided at, or the thesis it
 * belongs to. Reading asks for both, because an examiner named at the proposal defence is
 * still the examiner at the thesis defence, and hiding them would make the screen disagree
 * with the decision the student already received. Writing always names the thesis in the
 * path, so the two parents never end up describing the same assignment from two directions.
 */
class ThesisSupervisorService
{
    /**
     * The thesis row, or null when the id names nothing.
     */
    public function thesis(string $thesisId): ?object
    {
        return DB::table('theses')->where('thesis_id', $thesisId)->first();
    }

    /**
     * Every assignment that belongs to this thesis, supervisors first.
     *
     * `thesis_supervisor_role` sorts into the order the screen wants (PEMBIMBING_1,
     * PEMBIMBING_2, PENGUJI_1, PENGUJI_2) because the four codes are alphabetical.
     *
     * @return list<object>
     */
    public function listForThesis(object $thesis): array
    {
        return $this->reachableFrom($thesis)
            ->orderBy('thesis_supervisor_role')
            ->orderBy('lecturer_full_name')
            ->get()
            ->all();
    }

    /**
     * Assign one lecturer to one role on this thesis.
     *
     * `duplicate` covers the proposal side as well: a lecturer already named PEMBIMBING_1 at
     * the proposal defence is the same supervisor to the reader, so naming them again on the
     * thesis would print the same person twice.
     *
     * @return array{status: string, row: object|null}
     */
    public function assign(object $thesis, string $lecturerId, string $role): array
    {
        $duplicate = $this->reachableFrom($thesis)
            ->where('thesis_supervisor_lecturer_id', $lecturerId)
            ->where('thesis_supervisor_role', $role)
            ->exists();

        if ($duplicate) {
            return ['status' => 'duplicate', 'row' => null];
        }

        $id = 'tsv_'.Str::ulid();

        DB::table('thesis_supervisors')->insert([
            'thesis_supervisor_id' => $id,
            'thesis_supervisor_proposal_id' => null,
            'thesis_supervisor_thesis_id' => $thesis->thesis_id,
            'thesis_supervisor_lecturer_id' => $lecturerId,
            'thesis_supervisor_role' => $role,
            'thesis_supervisor_created_at' => now(),
        ]);

        return ['status' => 'created', 'row' => $this->rows()->where('thesis_supervisor_id', $id)->first()];
    }

    /**
     * Remove one assignment, but only one this thesis can see: an id from another thesis is a
     * 404, not a delete that looks successful.
     */
    public function remove(object $thesis, string $supervisorId): bool
    {
        // Asked first, deleted second: the read carries the join that proves the row belongs
        // to this thesis, and PostgreSQL cannot run a delete over that join directly.
        $reachable = $this->reachableFrom($thesis)
            ->where('thesis_supervisor_id', $supervisorId)
            ->exists();

        if (! $reachable) {
            return false;
        }

        return DB::table('thesis_supervisors')->where('thesis_supervisor_id', $supervisorId)->delete() === 1;
    }

    /**
     * The shape of `ThesisSupervisor` in docs/openapi.yaml.
     *
     * Exactly one of `proposalId` and `thesisId` is filled, because the row sits under one
     * parent — the check constraint says so.
     *
     * @return array<string, mixed>
     */
    public function present(object $row): array
    {
        return [
            'thesisSupervisorId' => $row->thesis_supervisor_id,
            'proposalId' => $row->thesis_supervisor_proposal_id,
            'thesisId' => $row->thesis_supervisor_thesis_id,
            'lecturerId' => $row->thesis_supervisor_lecturer_id,
            'lecturerName' => $row->lecturer_full_name,
            'role' => $row->thesis_supervisor_role,
            'createdAt' => date(DATE_ATOM, strtotime((string) $row->thesis_supervisor_created_at)),
        ];
    }

    /**
     * The assignments of this thesis plus the ones its proposal already carries.
     */
    private function reachableFrom(object $thesis): Builder
    {
        return $this->rows()->where(function (Builder $query) use ($thesis): void {
            $query->where('thesis_supervisor_thesis_id', $thesis->thesis_id);

            if ($thesis->thesis_source_proposal_id !== null) {
                $query->orWhere('thesis_supervisor_proposal_id', $thesis->thesis_source_proposal_id);
            }
        });
    }

    /**
     * The row plus the lecturer's name, which the screen shows instead of the id.
     */
    private function rows(): Builder
    {
        return DB::table('thesis_supervisors')
            ->join('lecturers', 'lecturer_id', '=', 'thesis_supervisor_lecturer_id')
            ->select([
                'thesis_supervisor_id',
                'thesis_supervisor_proposal_id',
                'thesis_supervisor_thesis_id',
                'thesis_supervisor_lecturer_id',
                'thesis_supervisor_role',
                'thesis_supervisor_created_at',
                'lecturer_full_name',
            ]);
    }
}
