<?php

namespace App\Http\Controllers;

use App\Enums\PlaceType;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The home page: the map of the approved places. The types that the address says are the ones with the switch on, so a
 * link can be shared; with none that exists it is all of them.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $list = $request->query('types');
        $selected = is_string($list) ? PlaceType::listedIn($list) : [];

        return view('home', ['selectedTypes' => $selected === [] ? PlaceType::cases() : $selected]);
    }
}
