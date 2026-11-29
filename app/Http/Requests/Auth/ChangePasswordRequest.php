<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The contract names the fields oldPassword, newPassword, and confirmPassword;
     * it does not state a length rule, so the eight-character floor is this
     * repository's choice and lives here until SRS names one. The 72-byte ceiling
     * matches bcrypt: anything longer would be silently truncated.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'oldPassword' => ['required', 'string'],
            'newPassword' => ['required', 'string', 'min:8', 'max:72', 'different:oldPassword'],
            'confirmPassword' => ['required', 'string', 'same:newPassword'],
        ];
    }
}
