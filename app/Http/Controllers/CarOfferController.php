<?php

namespace App\Http\Controllers;

use App\Notifications\OfferMade;
use App\Models\Offer;
use Illuminate\Http\Request;
use App\Models\Car;

class CarOfferController extends Controller
{
    public function store(Car $car, Request $request)
    {
        $offer = $car->offers()->save(
            Offer::make(
                $request->validate([
                    'amount' => 'required|integer|min:1|max:20000000'
                ])
            )->bidder()->associate($request->user())
        );

        $car->owner->notify(
            new OfferMade($offer)
        );

        return redirect()->back()->with(
            'success',
            'Offer was made!'
        );
    }
}
