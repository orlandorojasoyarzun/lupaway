<?php

namespace App\Http\Requests;

use App\Enums\PlaceStatus;
use App\Models\Place;
use Illuminate\Contracts\Validation\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Changing a place of one's own: the same rules as to propose it. The place is looked for among the places of the
 * person, so someone else's place is a place that does not exist, and that is decided before anything is validated.
 */
class UpdatePlaceRequest extends StorePlaceRequest
{
    private ?Place $ownedPlace = null;

    public function ownedPlace(): ?Place
    {
        return $this->ownedPlace ??= $this->user()->places()->where('slug', $this->route('place'))->first();
    }

    public function authorize(): bool
    {
        return $this->ownedPlace() !== null;
    }

    protected function failedAuthorization(): never
    {
        throw new NotFoundHttpException;
    }

    /**
     * Only a change that puts the place in the queue of the moderators counts for the limit: one that already waits adds none.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($this->ownedPlace()->status === PlaceStatus::Pending) {
                    return;
                }

                $waiting = $this->user()->places()->where('status', PlaceStatus::Pending)->count();

                if ($waiting >= self::MAX_PENDING) {
                    $validator->errors()->add('limit', __('places.create.limit_reached', ['max' => self::MAX_PENDING]));
                }
            },
        ];
    }
}
