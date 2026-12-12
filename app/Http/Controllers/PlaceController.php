<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePlaceRequest;
use App\Models\Service;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        return redirect()->route('places.mine')->with('place_submitted', true);
    }

    /**
     * The places the person proposed, with what a moderator decided about each one. Only their own, whatever the status.
     */
    public function mine(Request $request): View
    {
        return view('places.mine', ['places' => $request->user()->places()->latest()->latest('id')->get()]);
    }
}
