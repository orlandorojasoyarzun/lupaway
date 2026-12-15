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
     * The types in a list written by a person, such as "campsite,wild_spot", each once and in the order of the cases.
     * What is not a type is left out, so an address that is wrong shows all the places and not an error.
     *
     * @return list<self>
     */
    public static function listedIn(string $list): array
    {
        $listed = explode(',', $list);

        return array_values(array_filter(self::cases(), fn (self $type) => in_array($type->value, $listed, true)));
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
