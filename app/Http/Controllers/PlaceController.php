<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Events\PlaceChanged;
use App\Events\PlaceProposed;
use App\Http\Requests\StorePlaceRequest;
use App\Http\Requests\UpdatePlaceRequest;
use App\Models\Place;
use App\Models\Service;
use App\Photos\PlacePhotos;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

class PlaceController extends Controller
{
    /**
     * A proposal always starts pending and owned by the person who sends it: neither is read from the request.
     */
    public function store(StorePlaceRequest $request, PlacePhotos $photos): RedirectResponse
    {
        $data = $request->validated();

        // The photo is written first: if it can not be read the person is told and nothing else happens. If the place
        // can not be saved afterwards, the photo goes too, so no file is left that nothing points to.
        $path = $request->hasFile('photo') ? $photos->store($request->file('photo')) : null;

        try {
            $place = DB::transaction(function () use ($request, $data, $path) {
                $place = $request->user()->places()->make(Arr::except($data, ['photo', 'remove_photo']))->forceFill(['photo_path' => $path]);
                $place->save();

                $place->services()->sync(Service::whereIn('slug', $data['services'] ?? [])->pluck('id'));

                return $place;
            });
        } catch (Throwable $error) {
            $photos->delete($path);

            throw $error;
        }

        // The moderators are told once the place is saved, never before: a refused proposal tells nobody anything.
        PlaceProposed::dispatch($place);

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
    public function update(UpdatePlaceRequest $request, PlacePhotos $photos): RedirectResponse
    {
        $place = $request->ownedPlace();
        $data = $request->validated();
        $before = $place->status;
        $backToReview = $before !== PlaceStatus::Pending;

        // A new photo wins over asking to remove the old one. The old file goes only once the change is saved.
        $old = $place->photo_path;
        $new = $request->hasFile('photo') ? $photos->store($request->file('photo')) : null;
        $kept = $new ?? ($request->boolean('remove_photo') ? null : $old);

        try {
            DB::transaction(function () use ($place, $data, $kept) {
                $this->saveChanges($place, Arr::except($data, ['photo', 'remove_photo']), $kept);
            });
        } catch (Throwable $error) {
            $photos->delete($new);

            throw $error;
        }

        if ($old !== $kept) {
            $photos->delete($old);
        }

        // A place that already waited was announced when it came; one that was decided is back in the queue unseen.
        if ($backToReview) {
            PlaceChanged::dispatch($place, $before);
        }

        return redirect()->route('places.mine')->with('place_updated', $backToReview ? 'review' : 'saved');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveChanges(Place $place, array $data, ?string $photoPath): void
    {
        $place->fill($data)->forceFill([
            'photo_path' => $photoPath,
            'status' => PlaceStatus::Pending,
            // A new decision will write these again; the old one must not be read as if it were about the new version.
            'rejection_reason' => null,
            'rejection_comment' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ])->save();

        $place->services()->sync(Service::whereIn('slug', $data['services'] ?? [])->pluck('id'));
    }

    /**
     * The places the person proposed, with what a moderator decided about each one. Only their own, whatever the status.
     */
    public function mine(Request $request): View
    {
        return view('places.mine', ['places' => $request->user()->places()->latest()->latest('id')->get()]);
    }
}
