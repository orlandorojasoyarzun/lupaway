<?php

namespace App\Models;

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

// status is not listed: only moderation changes it, never a form.
#[Fillable(['name', 'description', 'type', 'latitude', 'longitude'])]
class Place extends Model
{
    protected static function booted(): void
    {
        // The slug is set once, on creation, so shared links survive a rename.
        static::creating(function (Place $place) {
            $place->slug = static::uniqueSlug($place->name);
        });
    }

    // Counting existing slugs is enough for now; if two places with the same name
    // are created at the very same moment, the unique index rejects the second one.
    private static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'place';
        $slug = $base;

        for ($suffix = 2; static::where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PlaceType::class,
            'latitude' => 'float',
            'longitude' => 'float',
            'status' => PlaceStatus::class,
        ];
    }

    /**
     * What the public is allowed to see. Every public query must start from here.
     *
     * @param  Builder<Place>  $query
     */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->where('status', PlaceStatus::Approved);
    }

    /**
     * Places within a radius of a point, nearest first, each with its `distance_m` in metres.
     * The numbers travel as bindings, never glued into the SQL text.
     *
     * @param  Builder<Place>  $query
     */
    #[Scope]
    protected function near(Builder $query, float $latitude, float $longitude, float $radiusKm): void
    {
        $point = 'ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography';

        $query->select('places.*')
            ->selectRaw("ST_Distance(places.location, {$point}) as distance_m", [$longitude, $latitude])
            ->whereRaw("ST_DWithin(places.location, {$point}, ?)", [$longitude, $latitude, $radiusKm * 1000])
            ->orderBy('distance_m');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsToMany<Service, $this>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }
}
