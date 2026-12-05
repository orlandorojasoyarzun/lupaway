<?php

namespace App\Search;

use App\Enums\PlaceType;
use App\Models\Place;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The only door for public place searches. It starts from the approved places and
 * offers no way to ask for the others, so a search can not forget the rule.
 * Moderation looks at pending places through the Place model, not through here.
 */
final class PlaceSearch
{
    /** @var Builder<Place> */
    private Builder $query;

    private function __construct()
    {
        $this->query = Place::query()->approved();
    }

    public static function new(): self
    {
        return new self;
    }

    public function near(float $latitude, float $longitude, float $radiusKm): self
    {
        $this->query->near($latitude, $longitude, $radiusKm);

        return $this;
    }

    public function within(float $south, float $west, float $north, float $east): self
    {
        $this->query->withinBounds($south, $west, $north, $east);

        return $this;
    }

    /**
     * Places of any of the given types. A type that does not exist is an error,
     * so a typo is not mistaken for "no results".
     */
    public function ofType(PlaceType|string ...$types): self
    {
        $values = array_map(
            fn (PlaceType|string $type) => ($type instanceof PlaceType ? $type : PlaceType::from($type))->value,
            $types,
        );

        if ($values !== []) {
            $this->query->whereIn('places.type', $values);
        }

        return $this;
    }

    /**
     * Places that offer all the given services, each place returned once.
     */
    public function offering(string ...$serviceSlugs): self
    {
        foreach ($serviceSlugs as $slug) {
            $this->query->whereHas('services', fn (Builder $services) => $services->where('services.slug', $slug));
        }

        return $this;
    }

    /**
     * @return Collection<int, Place>
     */
    public function get(): Collection
    {
        return $this->query->get();
    }
}
