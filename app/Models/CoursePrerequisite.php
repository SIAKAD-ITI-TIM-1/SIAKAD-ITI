<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of T49: a course plus the course that must be passed before it (CR-2026-09).
 *
 * The row carries no status and no timestamps the caller sends; it is a rule, not a
 * record with a life cycle, so `timestamps` stays off and the two columns are written
 * by the service that inserts it.
 */
#[Fillable([
    'course_prerequisite_course_id',
    'course_prerequisite_required_course_id',
    'course_prerequisite_min_grade_letter',
])]
class CoursePrerequisite extends Model
{
    protected $table = 'course_prerequisites';

    protected $primaryKey = 'course_prerequisite_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';
}
