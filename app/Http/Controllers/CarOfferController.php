<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\Offer;
use App\Notifications\OfferMade;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CarOfferController extends Controller
{
    /**
     * Stores the offer in the db.
     */
    public function store(Car $car, Request $request): RedirectResponse
    {
        abort_unless($car->sold_at === null, 404);
        abort_unless($car->by_user_id !== $request->user()->id, 403);
        abort_if(
            $car->offers()
                ->where('bidder_id', $request->user()->id)
                ->exists(),
            403
        );

        $offer = new Offer($request->validate([
            'amount' => 'required|integer|min:1|max:20000000',
        ]));

        $offer->bidder()->associate($request->user());

        $car->offers()->save($offer);

        $car->owner->notify(
            new OfferMade($offer)
        );

        return redirect()->back()->with(
            'success',
            'Offer was made!'
        );
    }
}
