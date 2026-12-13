<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
{
    /**
     * The same rules as to sign up (length and not being leaked), plus knowing the current one and not repeating it.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // bail: the rule that checks the password can not take something that is not text.
            'old_password' => ['bail', 'required', 'string', 'current_password:web'],
            'new_password' => ['required', 'string', Password::default(), 'confirmed', 'different:old_password'],
        ];
    }
}
