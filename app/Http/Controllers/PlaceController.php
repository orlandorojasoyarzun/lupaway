<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlaceRequest;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class PlaceController extends Controller
{
    /**
     * A proposal always starts pending and owned by the person who sends it: neither is read from the request.
     */
    public function store(StorePlaceRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $data) {
            $place = $request->user()->places()->create($data);

            $place->services()->sync(Service::whereIn('slug', $data['services'] ?? [])->pluck('id'));
        });

        return redirect()->route('places.create')->with('place_submitted', true);
    }
}
