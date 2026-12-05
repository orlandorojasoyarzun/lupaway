<?php

namespace App\Search;

use App\Enums\PlaceType;
use App\Models\Place;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * The only door for public place searches. It starts from the approved places and
 * offers no way to ask for the others, so a search can not forget the rule.
 * Moderation looks at pending places through the Place model, not through here.
 */
final class PlaceSearch
{
    public const MAX_RADIUS_KM = 200;

    public const MAX_RESULTS = 200;

    /** @var Builder<Place> */
    private Builder $query;

    private int $limit = self::MAX_RESULTS;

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
        if ($radiusKm <= 0) {
            throw new InvalidArgumentException('The search radius must be more than zero.');
        }

        // "All of Chile" is not a search: a bigger radius is cut down to the maximum.
        $this->query->near($latitude, $longitude, min($radiusKm, self::MAX_RADIUS_KM));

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
     * Fewer results than the maximum, never more.
     */
    public function limit(int $limit): self
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('The limit must be at least one.');
        }

        $this->limit = min($limit, self::MAX_RESULTS);

        return $this;
    }

    /**
     * @return Collection<int, Place>
     */
    public function get(): Collection
    {
        // The id breaks ties, so a search without distance is cut the same way every time.
        return (clone $this->query)->orderBy('places.id')->limit($this->limit)->get();
    }
}
