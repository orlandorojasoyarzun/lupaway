<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DeleteAccountRequest extends FormRequest
{
    /**
     * The password that proves who asks, and the box that says it was meant.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            // bail: the rule that checks the password can not take something that is not text.
            'delete_password' => ['bail', 'required', 'string', 'current_password:web'],
            'confirm_deletion' => ['accepted'],
        ];
    }

    /**
     * The last administrator stays: without one, nobody could review the places or give the role to somebody else.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $user = $this->user();

                if ($user->role === UserRole::Admin && ! User::where('role', UserRole::Admin)->whereKeyNot($user->getKey())->exists()) {
                    $validator->errors()->add('account', __('settings.delete.last_admin'));
                }
            },
        ];
    }
}
