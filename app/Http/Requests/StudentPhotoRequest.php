<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The multipart body of `PUT /students/{studentId}/photo`.
 *
 * FR-T1-018 fixes the two limits: 1 MB at most, and images only. The same clause wants
 * the bytes kept outside the public directory, which is the service's job — this class
 * only decides what may come in.
 *
 * The accepted types are the three every browser renders back (JPEG, PNG, WebP). SVG is
 * deliberately absent: an SVG carries a script, and a profile picture never needs one.
 *
 * PHP fills `$_FILES` for POST bodies only, so a real client sends this upload as a POST
 * with `_method=PUT`; Laravel's method override turns it into the PUT route below.
 */
class StudentPhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route carries `role:STUDENT,ADMIN_ACADEMIC`; the controller checks whose
        // record the id belongs to, because only it has the row.
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
        ];
    }
}
