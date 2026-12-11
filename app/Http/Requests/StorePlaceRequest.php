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
            'latitude' => ['required', 'numeric', 'between:'.config('places.bounds.south').','.config('places.bounds.north')],
            'longitude' => ['required', 'numeric', 'between:'.config('places.bounds.west').','.config('places.bounds.east')],
        ];
    }

    /**
     * The limits of the country are the only reason for "between" to fail, so it says so instead of asking
     * for a number between two values without saying why.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'latitude.between' => __('places.create.latitude_outside', ['min' => config('places.bounds.south'), 'max' => config('places.bounds.north')]),
            'longitude.between' => __('places.create.longitude_outside', ['min' => config('places.bounds.west'), 'max' => config('places.bounds.east')]),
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
