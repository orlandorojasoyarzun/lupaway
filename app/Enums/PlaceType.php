<?php

namespace App\Enums;

enum PlaceType: string
{
    case MotorhomePark = 'motorhome_park';
    case Campsite = 'campsite';
    case ServiceArea = 'service_area';
    case WildSpot = 'wild_spot';

    /**
     * The name in the language being used.
     */
    public function label(): string
    {
        return __("place_types.$this->value");
    }

    /**
     * For a dropdown: the stored value mapped to its name in the language being used.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $type) => [$type->value => $type->label()])->all();
    }
}
