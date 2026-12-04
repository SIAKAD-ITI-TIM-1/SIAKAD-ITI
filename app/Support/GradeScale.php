<?php

namespace App\Support;

/**
 * The grade scale: score to letter, letter to point (config/grades.php).
 *
 * SRS 5.3 fixes the letter-to-point scale; the score ranges that choose a letter are this
 * project's default until the decision lands, which is why they sit in configuration and
 * are named as an open question rather than buried in a conditional.
 */
final class GradeScale
{
    /**
     * The letter a final score earns. A score outside 0..100 never reaches here: the
     * request validates it first.
     */
    public static function letterFor(float $score): string
    {
        foreach (config('grades.letters', []) as $step) {
            if ($score >= $step['min']) {
                return $step['letter'];
            }
        }

        return 'E';
    }

    /**
     * The point of a letter, or 0.0 for a letter the scale does not know.
     */
    public static function pointFor(string $letter): float
    {
        return (float) (config('grades.points', [])[$letter] ?? 0.0);
    }

    /**
     * Weight = point × credits (BR-T1-009), rounded to the two decimals the column keeps.
     */
    public static function weightFor(string $letter, int $credits): float
    {
        return round(self::pointFor($letter) * $credits, 2);
    }
}
