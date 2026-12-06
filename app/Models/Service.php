<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Lang;

#[Fillable(['slug'])]
class Service extends Model
{
    /**
     * The name in the language being used, or the slug when nobody has translated it yet.
     */
    public function label(): string
    {
        $key = "services.$this->slug";

        return Lang::has($key) ? __($key) : $this->slug;
    }

    /**
     * @return BelongsToMany<Place, $this>
     */
    public function places(): BelongsToMany
    {
        return $this->belongsToMany(Place::class);
    }
}
