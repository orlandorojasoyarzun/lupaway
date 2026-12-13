<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The window of the map the person is looking at. The map asks with JavaScript, so a refusal is always JSON.
 */
class MapWindowRequest extends FormRequest
{
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        // "bail" so a list or a text is refused by the first rule and the comparisons never see it.
        return [
            'south' => ['bail', 'required', 'numeric', 'between:-90,90', 'lte:north'],
            'north' => ['bail', 'required', 'numeric', 'between:-90,90'],
            'west' => ['bail', 'required', 'numeric', 'between:-180,180', 'lte:east'],
            'east' => ['bail', 'required', 'numeric', 'between:-180,180'],
        ];
    }
}
