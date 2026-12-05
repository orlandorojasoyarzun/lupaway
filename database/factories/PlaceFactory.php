<?php

namespace Database\Factories;

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use App\Models\Place;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Place>
 */
class PlaceFactory extends Factory
{
    /**
     * Real towns between Araucanía and Los Lagos, as latitude and longitude. Places land
     * near one of them, so a development map looks like the real south and not like noise.
     *
     * @var array<string, array{float, float}>
     */
    private const TOWNS = [
        'Temuco' => [-38.7359, -72.5904],
        'Villarrica' => [-39.2857, -72.2279],
        'Pucón' => [-39.2823, -71.9542],
        'Licán Ray' => [-39.4894, -72.1403],
        'Curarrehue' => [-39.3589, -71.5875],
        'Panguipulli' => [-39.6433, -72.3319],
        'Valdivia' => [-39.8142, -73.2459],
        'Osorno' => [-40.5739, -73.1332],
        'Frutillar' => [-41.1263, -73.0617],
        'Puerto Varas' => [-41.3195, -72.9855],
        'Puerto Montt' => [-41.4689, -72.9411],
    ];

    private const PLACE_NAMES = [
        'Los Coihues', 'El Bosque', 'Lago Azul', 'Las Araucarias', 'Río Claro',
        'Los Alerces', 'Vista Volcán', 'El Pehuén', 'La Frontera', 'Los Notros',
    ];

    private const NAME_PREFIXES = [
        'motorhome_park' => 'Parque de autocaravanas',
        'campsite' => 'Camping',
        'service_area' => 'Área de servicio',
        'wild_spot' => 'Mirador',
    ];

    private const DESCRIPTIONS = [
        'Sitios planos de ripio junto al río, con sombra de árboles nativos.',
        'Espacio tranquilo con vista al volcán, ideal para pasar la noche.',
        'Entrada amplia para autocaravanas y baños limpios cerca de los sitios.',
        'A pocos minutos del pueblo, con leña disponible y zona de fogón.',
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(PlaceType::cases());
        [$latitude, $longitude] = fake()->randomElement(self::TOWNS);

        return [
            'user_id' => User::factory(),
            'name' => self::NAME_PREFIXES[$type->value].' '.fake()->randomElement(self::PLACE_NAMES),
            'description' => fake()->randomElement(self::DESCRIPTIONS),
            'type' => $type,
            // About 5 km of spread around the town.
            'latitude' => round($latitude + fake()->randomFloat(5, -0.05, 0.05), 5),
            'longitude' => round($longitude + fake()->randomFloat(5, -0.05, 0.05), 5),
        ];
    }

    public function ofType(PlaceType $type): static
    {
        return $this->state(fn () => ['type' => $type]);
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => PlaceStatus::Approved]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['status' => PlaceStatus::Rejected]);
    }

    public function at(float $latitude, float $longitude): static
    {
        return $this->state(fn () => ['latitude' => $latitude, 'longitude' => $longitude]);
    }

    public function ownedBy(User $owner): static
    {
        return $this->state(fn () => ['user_id' => $owner->id]);
    }

    public function withoutOwner(): static
    {
        return $this->state(fn () => ['user_id' => null]);
    }

    public function offering(string ...$serviceSlugs): static
    {
        return $this->afterCreating(function (Place $place) use ($serviceSlugs) {
            $ids = array_map(
                fn (string $slug) => Service::firstOrCreate(['slug' => $slug], ['name' => Str::headline($slug)])->id,
                $serviceSlugs,
            );

            $place->services()->syncWithoutDetaching($ids);
        });
    }
}
