<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\Offer;
use App\Notifications\OfferMade;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CarOfferController extends Controller
{
    /**
     * Stores the offer in the db.
     */
    public function store(Car $car, Request $request): RedirectResponse
    {
        DB::transaction(function () use ($car, $request): void {
            $car = Car::query()->lockForUpdate()->findOrFail($car->id);

            abort_unless($car->sold_at === null, 404);
            abort_unless($car->by_user_id !== $request->user()->id, 403);
            abort_if(
                $car->offers()->where('bidder_id', $request->user()->id)->exists(),
                403
            );

            $offer = new Offer($request->validate([
                'amount' => 'required|integer|min:1|max:20000000',
            ]));

            $offer->bidder()->associate($request->user());

            try {
                $car->offers()->save($offer);
            } catch (UniqueConstraintViolationException $exception) {
                if ($exception->index === 'offers_car_id_bidder_id_unique'
                    || $exception->columns === ['car_id', 'bidder_id']) {
                    abort(403);
                }

                throw $exception;
            }

            DB::afterCommit(fn () => $car->owner->notify(new OfferMade($offer)));
        });

        return redirect()->back()->with(
            'success',
            'Offer was made!'
        );
    }
}
