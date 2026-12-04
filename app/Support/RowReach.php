<?php

namespace App\Support;

/**
 * How far one code reaches for one caller, in the shape a list query needs.
 *
 * `PermissionGate` answers the same question as a bare scope name, which is enough for a
 * single record ("may I read this row?"). A list asks one step more: the scope name has to
 * become the study programmes the query filters on, and "every row" has to stay
 * distinguishable from "no programme at all" — an empty programme list is a real answer,
 * and reading it as "no restriction" would hand out rows instead of withholding them.
 *
 * ALL is every row. PROGRAMMES is every row inside the named programmes. OWN is the
 * caller's own rows and the rows assigned to them, which a caller filters by ownership
 * rather than by programme, because a row of this kind does not carry a programme to
 * compare — a class a lecturer teaches belongs to a programme, but "mine" is the narrower
 * question.
 */
final class RowReach
{
    /**
     * @param  'ALL'|'PROGRAMMES'|'OWN'  $kind
     * @param  list<string>  $programmes
     */
    private function __construct(
        private readonly string $kind,
        private readonly array $programmes = [],
    ) {}

    public static function all(): self
    {
        return new self('ALL');
    }

    /**
     * @param  list<string>  $programmes
     */
    public static function programmes(array $programmes): self
    {
        return new self('PROGRAMMES', $programmes);
    }

    public static function own(): self
    {
        return new self('OWN');
    }

    public function reachesAll(): bool
    {
        return $this->kind === 'ALL';
    }

    public function reachesOwnRowsOnly(): bool
    {
        return $this->kind === 'OWN';
    }

    /**
     * The programmes a query filters on, or an empty list when the unit carries none.
     *
     * @return list<string>
     */
    public function studyPrograms(): array
    {
        return $this->programmes;
    }

    /**
     * The same list, in the shape `whereIn` needs: an empty reach becomes a value no row
     * carries, so the query returns nothing instead of everything.
     *
     * @return list<string>
     */
    public function studyProgramsOrNothing(): array
    {
        return $this->programmes === [] ? ['-'] : $this->programmes;
    }
}
