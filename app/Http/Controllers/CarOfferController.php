<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\Offer;
use App\Notifications\OfferMade;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CarOfferController extends Controller
{
    /**
     * Stores the offer in the db.
     */
    public function store(Car $car, Request $request): RedirectResponse
    {
        DB::transaction(function () use ($car, $request): void {
            $car = Car::query()->lockForUpdate()->findOrFail($car->id);

            abort_unless($car->isPubliclyVisible(), 404);
            abort_unless($car->by_user_id !== $request->user()->id, 403);
            abort_if(
                $car->offers()->where('bidder_id', $request->user()->id)->nonInvalidated()->exists(),
                403
            );

            $validated = $request->validate([
                'amount' => 'required|integer|min:1|max:20000000',
            ]);
            $validated['amount'] = (int) $validated['amount'];
            $offer = new Offer($validated);

            $offer->bidder()->associate($request->user());

            try {
                $car->offers()->save($offer);
            } catch (UniqueConstraintViolationException $exception) {
                if ($exception->index === 'offers_car_bidder_slot_unique'
                    || $exception->columns === ['car_id', 'bidder_id', 'offer_uniqueness_slot']) {
                    abort(403);
                }

                throw $exception;
            }

            $owner = $car->owner;
            $notification = new OfferMade($offer);
            $owner->notifyNow($notification, ['database']);

            DB::afterCommit(function () use ($owner, $notification, $offer): void {
                try {
                    $owner->notifyNow($notification, ['mail']);
                } catch (Throwable) {
                    try {
                        Log::warning('Offer notification email failed.', ['offer_id' => $offer->id]);
                    } catch (Throwable) {
                        // A logging failure must also leave the committed offer response intact.
                    }
                }
            });
        });

        return redirect()->back()->with(
            'success',
            'Offer was made!'
        );
    }
}
