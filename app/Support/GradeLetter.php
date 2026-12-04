<?php

namespace App\Support;

/**
 * The nine letters of the `grade_letter` enum, best first.
 *
 * A letter is not a number: PHP would order `'B' < 'B+'` and `'A-' < 'A'`, so the
 * comparison BR-034 needs is done on this order instead of on the strings. M02 uses
 * it to validate the minimum letter of a prerequisite; M03 uses it to decide whether
 * the best locked grade a student holds satisfies that minimum.
 */
final class GradeLetter
{
    /** @var list<string> */
    public const ORDER = ['A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'D', 'E'];

    /** The letters that count as passed: every one above E (BR-T1-009). */
    public const PASSING = ['A', 'A-', 'B+', 'B', 'B-', 'C+', 'C', 'D'];

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return self::ORDER;
    }

    /**
     * True for every letter a student does not have to repeat.
     */
    public static function isPassing(?string $letter): bool
    {
        return $letter !== null && in_array($letter, self::PASSING, true);
    }

    /**
     * Position in the order, or null when the letter is not one of the nine.
     */
    public static function rank(string $letter): ?int
    {
        $index = array_search($letter, self::ORDER, true);

        return $index === false ? null : $index;
    }

    /**
     * True when `$earned` is at least as good as `$minimum`; unknown letters never pass.
     */
    public static function meets(string $earned, string $minimum): bool
    {
        $left = self::rank($earned);
        $right = self::rank($minimum);

        return $left !== null && $right !== null && $left <= $right;
    }
}
