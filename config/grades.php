<?php

/**
 * The grade scale (SRS 5.3, FR-T1-012 AC 2).
 *
 * The letter-to-point half is fixed by the SRS: A 4,00 · A- 3,75 · B+ 3,50 · B 3,00 ·
 * B- 2,75 · C+ 2,50 · C 2,00 · D 1,00 · E 0,00, in steps of 0,25.
 *
 * The score-to-letter half is NOT in the SRS: 5.3 fixes the scale of the letters, never the
 * numeric range that picks one. Until the lecturer or the programme decides, the ranges
 * below are this project's default, and open question OI-003 on issue #22 carries the
 * question. They live here, not inside the service, so changing them is one file and no
 * deploy of logic.
 */
return [

    // Highest first: the first minimum a score reaches decides its letter.
    'letters' => [
        ['min' => 80, 'letter' => 'A'],
        ['min' => 75, 'letter' => 'A-'],
        ['min' => 70, 'letter' => 'B+'],
        ['min' => 65, 'letter' => 'B'],
        ['min' => 60, 'letter' => 'B-'],
        ['min' => 55, 'letter' => 'C+'],
        ['min' => 50, 'letter' => 'C'],
        ['min' => 40, 'letter' => 'D'],
        ['min' => 0, 'letter' => 'E'],
    ],

    // SRS 5.3, in steps of 0,25; there is no C-, D+, or D-.
    'points' => [
        'A' => 4.00,
        'A-' => 3.75,
        'B+' => 3.50,
        'B' => 3.00,
        'B-' => 2.75,
        'C+' => 2.50,
        'C' => 2.00,
        'D' => 1.00,
        'E' => 0.00,
    ],
];
