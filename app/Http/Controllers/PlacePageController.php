<?php

namespace App\Http\Controllers;

use App\Models\Place;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The page of a place: what a traveller needs to decide. It is where the map leads. The place of anyone who may not see it
 * does not exist, so nothing is given away.
 */
class PlacePageController extends Controller
{
    public function __invoke(Request $request, Place $place): View
    {
        abort_unless(Gate::forUser($request->user())->allows('view', $place), 404);

        return view('places.show', ['place' => $place->load('services')]);
    }
}
