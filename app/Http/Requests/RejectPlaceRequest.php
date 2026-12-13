<?php

namespace App\Http\Requests;

use App\Enums\RejectionReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The reason comes from the list, so the answer does not depend on who is moderating; the comment is for what the list
 * does not say, and is needed when the reason is "Other".
 */
class RejectPlaceRequest extends FormRequest
{
    /** How long the comment for the owner can be. */
    public const MAX_COMMENT = 500;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(RejectionReason::class)],
            'comment' => [
                'nullable', 'string', 'max:'.self::MAX_COMMENT,
                Rule::requiredIf(fn () => $this->input('reason') === RejectionReason::Other->value),
            ],
        ];
    }
}
