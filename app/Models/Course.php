<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'course_study_program_id',
    'course_code',
    'course_name',
    'course_sks',
    'course_semester',
    'course_type',
    'course_replaces_course_id',
])]
class Course extends Model
{
    protected $primaryKey = 'course_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'course_sks' => 'integer',
            'course_semester' => 'integer',
        ];
    }
}
