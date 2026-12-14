<?php

namespace App\Models;

use App\Enums\PlaceStatus;
use App\Enums\PlaceType;
use App\Enums\RejectionReason;
use Database\Factories\PlaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use InvalidArgumentException;

// status and what a moderator decided are not listed: only moderation changes them, never a form.
#[Fillable(['name', 'description', 'type', 'latitude', 'longitude'])]
class Place extends Model
{
    /** @use HasFactory<PlaceFactory> */
    use HasFactory;

    /** What is not a slug of a place because a page of the site already lives there, under /places/. */
    private const RESERVED_SLUGS = ['create'];

    // The database has the same default; this keeps a freshly created place coherent in memory.
    protected $attributes = ['status' => 'pending'];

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

        for ($suffix = 2; static::slugIsTaken($slug); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }

    /**
     * A slug that is in use, or that is the address of another page of the site: /places/create is the form to propose a
     * place, so a place called Create must not take it.
     */
    private static function slugIsTaken(string $slug): bool
    {
        return in_array($slug, self::RESERVED_SLUGS, true) || static::where('slug', $slug)->exists();
    }

    /**
     * Where the photo is seen, or null when there is none. The mark at the end changes with the photo, so a browser that
     * kept the old one asks again for the new one. It does not say where the file is kept.
     */
    public function photoUrl(): ?string
    {
        if (! $this->photo_path) {
            return null;
        }

        return route('places.photo', $this).'?v='.substr(sha1($this->photo_path), 0, 10);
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
            'rejection_reason' => RejectionReason::class,
            'reviewed_at' => 'datetime',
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
     * Places inside the visible map window, edges included.
     * Windows crossing the 180th meridian are not supported: nothing in Chile needs them.
     *
     * @param  Builder<Place>  $query
     */
    #[Scope]
    protected function withinBounds(Builder $query, float $south, float $west, float $north, float $east): void
    {
        if ($south > $north || $west > $east) {
            throw new InvalidArgumentException('The map window must have south <= north and west <= east.');
        }

        $query->whereBetween('places.latitude', [$south, $north])
            ->whereBetween('places.longitude', [$west, $east]);

        // The box test uses the spatial index; the comparisons above keep the edges exact.
        // A window of 180 degrees or more cannot be drawn as a geographic polygon, and
        // it would not benefit from the index anyway.
        if ($north - $south < 180 && $east - $west < 180) {
            $query->whereRaw('places.location && ST_MakeEnvelope(?, ?, ?, ?, 4326)::geography', [$west, $south, $east, $north]);
        }
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * The moderator who decided, or nobody when their account was deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @return BelongsToMany<Service, $this>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class);
    }
}
