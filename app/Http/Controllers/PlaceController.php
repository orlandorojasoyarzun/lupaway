<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Http\Requests\StorePlaceRequest;
use App\Http\Requests\UpdatePlaceRequest;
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
     * The form to change a place. It is looked for among the places of the person, so someone else's place is not found.
     */
    public function edit(Request $request, string $place): View
    {
        return view('places.edit', ['place' => $request->user()->places()->where('slug', $place)->with('services')->firstOrFail()]);
    }

    /**
     * A place that a moderator already decided goes back to the queue, so what the public sees was always seen by one.
     * The owner, the slug and the status are never read from the request.
     */
    public function update(UpdatePlaceRequest $request): RedirectResponse
    {
        $place = $request->ownedPlace();
        $data = $request->validated();
        $backToReview = $place->status !== PlaceStatus::Pending;

        DB::transaction(function () use ($place, $data) {
            $place->fill($data)->forceFill([
                'status' => PlaceStatus::Pending,
                // A new decision will write these again; the old one must not be read as if it were about the new version.
                'rejection_reason' => null,
                'rejection_comment' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ])->save();

            $place->services()->sync(Service::whereIn('slug', $data['services'] ?? [])->pluck('id'));
        });

        return redirect()->route('places.mine')->with('place_updated', $backToReview ? 'review' : 'saved');
    }

    /**
     * The places the person proposed, with what a moderator decided about each one. Only their own, whatever the status.
     */
    public function mine(Request $request): View
    {
        return view('places.mine', ['places' => $request->user()->places()->latest()->latest('id')->get()]);
    }
}
