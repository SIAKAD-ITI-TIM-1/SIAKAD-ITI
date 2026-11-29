<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The identifier is capped at the column width. The password is capped at 72
     * bytes because bcrypt silently ignores anything past that: a longer password
     * would be accepted and then not fully checked.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:32'],
            'password' => ['required', 'string', 'max:72'],
        ];
    }
}
