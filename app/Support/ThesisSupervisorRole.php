<?php

namespace App\Support;

/**
 * The four roles a lecturer holds on a proposal or a thesis (ERD enum
 * `thesis_supervisor_role`, CR-2026-10 Paket D).
 *
 * The order is the order they are shown in: two supervisors first, then the two examiners.
 * It happens to be alphabetical, which is why the list query can sort on the stored column
 * instead of on a CASE expression, but the constant is what the validator reads, so a fifth
 * role arrives in one place.
 */
final class ThesisSupervisorRole
{
    /** @var list<string> */
    public const ORDER = ['PEMBIMBING_1', 'PEMBIMBING_2', 'PENGUJI_1', 'PENGUJI_2'];

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return self::ORDER;
    }
}
