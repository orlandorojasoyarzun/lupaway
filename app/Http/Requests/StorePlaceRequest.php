<?php

namespace App\Http\Requests;

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlaceRequest extends FormRequest
{
    /** How many proposals one person can have waiting for a moderator. */
    public const MAX_PENDING = 5;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'type' => ['required', Rule::enum(PlaceType::class)],
            'services' => ['nullable', 'array'],
            'services.*' => ['string', Rule::exists('services', 'slug')],
            // Any point on Earth for now, so an impossible value is a message and not a database error.
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $waiting = $this->user()->places()->where('status', PlaceStatus::Pending)->count();

                if ($waiting >= self::MAX_PENDING) {
                    $validator->errors()->add('limit', __('places.create.limit_reached', ['max' => self::MAX_PENDING]));
                }
            },
        ];
    }
}
