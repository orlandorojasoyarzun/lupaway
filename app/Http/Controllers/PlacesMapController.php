<?php

namespace App\Http\Controllers;

use App\Http\Requests\MapWindowRequest;
use App\Models\Place;
use App\Models\Service;
use App\Search\PlaceSearch;
use Illuminate\Http\JsonResponse;

/**
 * The approved places inside the window of the map, for anyone. Only what the public sees of a place is said: no owner,
 * no status, no decision, no description and no ids.
 */
class PlacesMapController extends Controller
{
    public function __invoke(MapWindowRequest $request): JsonResponse
    {
        $places = PlaceSearch::new()
            ->within(
                $request->float('south'),
                $request->float('west'),
                $request->float('north'),
                $request->float('east'),
            )
            // Before the cut at two hundred, so a type with few places is not hidden by one with many.
            ->ofType(...$request->types())
            ->get()
            ->load('services');

        return response()->json([
            'data' => $places->map(fn (Place $place) => [
                'name' => $place->name,
                'type' => $place->type->value,
                'type_label' => $place->type->label(),
                'services' => $place->services->map(fn (Service $service) => $service->label())->sort()->values()->all(),
                'latitude' => $place->latitude,
                'longitude' => $place->longitude,
                // Where the map leads. The photo is null when there is none, and neither says where the file is kept.
                'url' => route('places.show', $place),
                'photo' => $place->photoUrl(),
            ])->all(),
            // When the list is as long as it can be there may be more: the map asks the person to zoom in.
            'truncated' => $places->count() >= PlaceSearch::MAX_RESULTS,
        ]);
    }
}
