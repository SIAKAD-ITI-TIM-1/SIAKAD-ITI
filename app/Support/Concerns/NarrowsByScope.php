<?php

namespace App\Support\Concerns;

use App\Models\User;
use App\Support\PermissionGate;
use App\Support\RowReach;
use Illuminate\Support\Facades\DB;

/**
 * How far a permission reaches for the caller (CR-2026-10 Paket A, issue #168).
 *
 * The matrix stores a scope per (role, code). SELF means the caller's own rows or the rows
 * assigned to them directly — the classes they teach, the students they advise. STUDY_PROGRAM,
 * FACULTY, and UNIVERSITY reach beyond that, and they differ in what a query filters on:
 * one programme's unit, every programme under a faculty, or nothing at all.
 *
 * A controller or service asks this instead of comparing role names, so a role an admin creates
 * tomorrow narrows exactly like the built-in one it copies. The value is read on every call and
 * never cached, for the same reason the gate never caches: a scope an admin widens has to take
 * effect on the next request.
 */
trait NarrowsByScope
{
    /**
     * The scope the caller holds a code at, or null when they do not hold it.
     */
    protected function scopeOf(User $user, string $code): ?string
    {
        return app(PermissionGate::class)->scopeFor($user, $code);
    }

    /**
     * How far a code reaches, turned into the study programmes a list query filters on.
     *
     * The widest answer wins, the rule `scopeFor` already follows: a caller whose two roles
     * reach differently is not narrowed by the narrower one.
     *
     * A STUDY_PROGRAM or FACULTY row without a unit cannot name a programme. The platform
     * reads that as reaching every row, because the alternative empties the account of
     * everybody whose assignment predates the rule that requires a unit, with nothing on the
     * screen explaining why. `RbacService::assignRole` refuses such an assignment from now on,
     * so the case is legacy data rather than a state to design for.
     */
    protected function rowReach(User $user, string $code): RowReach
    {
        $programs = [];
        $narrowed = false;

        foreach (app(PermissionGate::class)->reachFor($user, $code) as $row) {
            if ($row['scope'] === 'SELF') {
                continue;
            }

            if ($row['unitId'] === null) {
                return RowReach::all();
            }

            $narrowed = true;

            foreach ($this->programsUnder($row['scope'], $row['unitId']) as $program) {
                $programs[$program] = true;
            }
        }

        if (! $narrowed) {
            return RowReach::own();
        }

        $ids = array_keys($programs);
        sort($ids);

        return RowReach::programmes($ids);
    }

    /**
     * Whether a code reaches one row that belongs to a study programme.
     *
     * This is the question a single-record read asks, and it is not the same as "reaches beyond
     * SELF": a STUDY_PROGRAM scope reaches the rows of the programme it was assigned for, not
     * every row in the table. A row that carries no programme cannot be placed, so it is out of
     * reach for a caller who only holds a programme scope.
     */
    protected function reachesProgramme(User $user, string $code, ?string $programId): bool
    {
        $reach = $this->rowReach($user, $code);

        if ($reach->reachesAll()) {
            return true;
        }

        return $programId !== null && in_array($programId, $reach->studyPrograms(), true);
    }

    /**
     * The study programmes one unit stands for.
     *
     * A programme-scoped unit is a programme's own unit, so the answer is that one row. A
     * faculty reaches its programmes through the unit tree: children are found by
     * `unit_parent_id`, and a faculty may sit above another faculty before the programmes
     * start, so the walk is recursive rather than one level deep.
     *
     * @return list<string>
     */
    private function programsUnder(string $scope, string $unitId): array
    {
        if ($scope === 'STUDY_PROGRAM') {
            return DB::table('study_programs')
                ->where('study_program_unit_id', $unitId)
                ->pluck('study_program_id')
                ->all();
        }

        $units = DB::select(
            'with recursive tree as (
                 select unit_id from units where unit_id = ?
                 union all
                 select child.unit_id from units child join tree on child.unit_parent_id = tree.unit_id
             )
             select unit_id from tree',
            [$unitId],
        );

        return DB::table('study_programs')
            ->whereIn('study_program_unit_id', array_map(fn (object $row) => $row->unit_id, $units))
            ->pluck('study_program_id')
            ->all();
    }

    /**
     * Whether the code reaches rows the caller neither owns nor is assigned to.
     */
    protected function reachesEveryRow(User $user, string $code): bool
    {
        $scope = $this->scopeOf($user, $code);

        return $scope !== null && $scope !== 'SELF';
    }

    /**
     * Whether the code reaches only the caller's own rows and the rows assigned to them.
     */
    protected function reachesOwnRowsOnly(User $user, string $code): bool
    {
        return $this->scopeOf($user, $code) === 'SELF';
    }
}
