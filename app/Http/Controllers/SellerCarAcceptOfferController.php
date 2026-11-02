<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use Illuminate\Http\RedirectResponse;


class SellerCarAcceptOfferController extends Controller
{
    public function __invoke(Offer $offer): RedirectResponse
    {

        $car = $offer->car;

        // Accept selected offer
        $offer->update(['accepted_at' => now()]);

        $car->sold_at = now();
        $car->save();

        // Reject all other offers
        $car->offers()->except($offer)
            ->update(['rejected_at' => now()]);

        return redirect()->back()
            ->with(
                'success',
                "Offer #{$offer->id} accepted, other offers rejected"
            );
    }
}
