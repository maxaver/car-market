<?php

namespace App\Http\Controllers;

use App\Models\Car;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Response;

class CarController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'priceFrom' => $this->normalizePriceBound($request->query('priceFrom')),
            'priceTo' => $this->normalizePriceBound($request->query('priceTo')),
        ];

        return inertia(
            'Car/Index',
            [
                'filters' => $filters,
                'cars' => Car::mostRecent()
                    ->filterCars($filters)
                    ->withoutSold()
                    ->orderByDesc('cars.id')
                    ->paginate(10)
                    ->withQueryString(),
            ]
        );
    }

    private function normalizePriceBound(mixed $value): ?int
    {
        if (! is_string($value) || ! ctype_digit($value)) {
            return null;
        }

        $price = (int) $value;

        return $price <= 4294967295 ? $price : null;
    }

    /**
     * Display the specified resource.
     */
    public function show(Car $car): Response
    {
        abort_if($car->sold_at !== null, 404);

        $car->load(['images']);
        $offer = ! Auth::user() ?
            null : $car->offers()->byMe()->first();

        return inertia(
            'Car/Show',
            [
                'car' => $car,
                'offerMade' => $offer,
            ]
        );
    }
}
