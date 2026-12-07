<?php

namespace App\Enums;

enum PlaceStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /**
     * The name in the language being used.
     */
    public function label(): string
    {
        return __("place_statuses.$this->value");
    }
}
