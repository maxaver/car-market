<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SellerCarAcceptOfferController extends Controller
{
    public function __invoke(Offer $offer): RedirectResponse
    {

        DB::transaction(function () use ($offer): void {
            $car = $offer->car()->lockForUpdate()->firstOrFail();

            abort_unless($car->by_user_id === Auth::id(), 403);

            $selectedOffer = $car->offers()->lockForUpdate()->findOrFail($offer->id);

            abort_unless($car->isPubliclyVisible(), 409);
            abort_if($selectedOffer->accepted_at !== null || $selectedOffer->rejected_at !== null || $selectedOffer->invalidated_at !== null, 409);

            $now = now();

            $selectedOffer->update(['accepted_at' => $now]);

            $car->sold_at = $now;
            $car->save();

            $car->offers()->except($selectedOffer)
                ->outstanding()
                ->lockForUpdate()->get();

            $car->offers()->except($selectedOffer)
                ->outstanding()
                ->update(['rejected_at' => $now]);
        });

        return redirect()->back()
            ->with(
                'success',
                "Offer #{$offer->id} accepted, other offers rejected"
            );
    }
}
