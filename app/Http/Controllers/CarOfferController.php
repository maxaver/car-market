<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\Offer;
use App\Notifications\OfferMade;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class CarOfferController extends Controller
{
    /**
     * Stores the offer in the db.
     */
    public function store(Car $car, Request $request): RedirectResponse
    {
        $offer = new Offer($request->validate([
            'amount' => 'required|integer|min:1|max:20000000',
        ]));

        $offer->bidder()->associate($request->user());

        $car->owner->notify(
            new OfferMade($offer)
        );

        return redirect()->back()->with(
            'success',
            'Offer was made!'
        );
    }
}
