<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Enums\RejectionReason;
use App\Events\PlaceApproved;
use App\Events\PlaceRejected;
use App\Http\Requests\RejectPlaceRequest;
use App\Models\Place;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * What moderators and administrators see of the places. The routes are behind the "moderate" gate.
 */
class ModerationController extends Controller
{
    /** How many places of the queue are shown; the count says how many wait in all. */
    private const SHOWN = 50;

    /** How many places of the list of all of them are shown at a time. */
    private const PER_PAGE = 20;

    /**
     * The places that wait for a decision, the oldest first, so nobody waits more than the others.
     */
    public function index(): View
    {
        $waiting = Place::query()->where('status', PlaceStatus::Pending);

        return view('moderation.index', [
            'total' => $waiting->count(),
            'places' => $waiting->with('owner')->oldest()->oldest('id')->limit(self::SHOWN)->get(),
        ]);
    }

    /**
     * Every place, whatever its status, the newest first, optionally only those of one status. A value that is not a
     * status is ignored and everything is shown.
     */
    public function places(Request $request): View
    {
        $filter = $request->query('status');
        $status = is_string($filter) ? PlaceStatus::tryFrom($filter) : null;

        return view('moderation.places', [
            'status' => $status,
            'places' => Place::query()
                ->when($status, fn ($query) => $query->where('status', $status))
                ->with('owner')
                ->latest()
                ->latest('id')
                ->simplePaginate(self::PER_PAGE)
                ->withQueryString(),
        ]);
    }

    /**
     * Any place can be read, whatever its status: a decision can be looked at again.
     */
    public function show(Place $place): View
    {
        return view('moderation.show', ['place' => $place->load(['owner', 'services'])]);
    }

    public function approve(Request $request, Place $place): RedirectResponse
    {
        $decided = $this->decide($place, $request, [
            'status' => PlaceStatus::Approved->value,
            'rejection_reason' => null,
            'rejection_comment' => null,
        ]);

        if (! $decided) {
            return $this->alreadyDecided($place);
        }

        PlaceApproved::dispatch($place);

        return redirect()->route('moderation.index')->with('moderation_approved', $place->name);
    }

    public function reject(RejectPlaceRequest $request, Place $place): RedirectResponse
    {
        $decided = $this->decide($place, $request, [
            'status' => PlaceStatus::Rejected->value,
            'rejection_reason' => $request->validated('reason'),
            'rejection_comment' => $request->validated('comment'),
        ]);

        if (! $decided) {
            return $this->alreadyDecided($place);
        }

        PlaceRejected::dispatch($place, RejectionReason::from($request->validated('reason')), $request->validated('comment'));

        return redirect()->route('moderation.index')->with('moderation_rejected', $place->name);
    }

    /**
     * Sends a place that was decided back to the queue and forgets the decision. Like deciding, the check and the
     * change are one statement, so a place that already waits is left as it is.
     */
    public function reopen(Place $place): RedirectResponse
    {
        $reopened = Place::query()
            ->whereKey($place->id)
            ->whereIn('status', [PlaceStatus::Approved, PlaceStatus::Rejected])
            ->update([
                'status' => PlaceStatus::Pending->value,
                'rejection_reason' => null,
                'rejection_comment' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'updated_at' => now(),
            ]) === 1;

        return $reopened
            ? redirect()->route('moderation.places')->with('moderation_reopened', $place->name)
            : redirect()->route('moderation.show', $place)->withErrors(['decision' => __('moderation.already_waiting')]);
    }

    /**
     * Only a place that still waits is decided, and the check and the change are one statement: if two moderators
     * press at the same time, one of them changes nothing and is told so, instead of overwriting the first decision.
     *
     * @param  array<string, mixed>  $decision
     */
    private function decide(Place $place, Request $request, array $decision): bool
    {
        return Place::query()
            ->whereKey($place->id)
            ->where('status', PlaceStatus::Pending)
            ->update($decision + [
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ]) === 1;
    }

    private function alreadyDecided(Place $place): RedirectResponse
    {
        return redirect()->route('moderation.show', $place)->withErrors(['decision' => __('moderation.already_decided')]);
    }
}
