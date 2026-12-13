<?php

namespace App\Http\Controllers;

use App\Enums\PlaceStatus;
use App\Models\Place;
use Illuminate\Contracts\View\View;

/**
 * What moderators and administrators see of the places. The routes are behind the "moderate" gate.
 */
class ModerationController extends Controller
{
    /** How many places of the queue are shown; the count says how many wait in all. */
    private const SHOWN = 50;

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
     * Any place can be read, whatever its status: a decision can be looked at again.
     */
    public function show(Place $place): View
    {
        return view('moderation.show', ['place' => $place->load(['owner', 'services'])]);
    }
}
