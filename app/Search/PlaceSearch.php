<?php

namespace App\Search;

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
     * @return Collection<int, Place>
     */
    public function get(): Collection
    {
        return $this->query->get();
    }
}
