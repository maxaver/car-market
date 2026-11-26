<?php

use App\Models\Offer;
use App\Notifications\OfferMade;
use Tests\TestCase;

uses(TestCase::class);

test('offer email displays the amount as Canadian dollars', function () {
    $offer = new Offer(['amount' => 45000]);
    $offer->car_id = 1;

    $message = (new OfferMade($offer))->toMail(new stdClass);

    expect($message->introLines)->toContain('New offer (CA$45,000) was made for your car.');
});
