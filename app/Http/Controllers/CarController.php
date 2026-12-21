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

        $cars = Car::mostRecent()
            ->filterCars($filters)
            ->publiclyVisible()
            ->orderByDesc('cars.id')
            ->with('representativeImage:id,car_id')
            ->paginate(10)
            ->withQueryString();
        $cars->getCollection()->each(fn (Car $car) => $car->makeHidden(Car::PRIVATE_MODERATION_FIELDS));

        $hasActiveFilters = $filters['priceFrom'] !== null || $filters['priceTo'] !== null;
        $hasAvailableCars = $cars->total() > 0
            || ($hasActiveFilters && Car::publiclyVisible()->exists());

        return inertia(
            'Car/Index',
            [
                'filters' => $filters,
                'cars' => $cars,
                'hasAvailableCars' => $hasAvailableCars,
            ]
        );
    }

    private function normalizePriceBound(mixed $value): ?int
    {
        if (! is_string($value) || ! ctype_digit($value)) {
            return null;
        }

        $value = ltrim($value, '0');

        if (strlen($value) > 10 || (strlen($value) === 10 && strcmp($value, '4294967295') > 0)) {
            return null;
        }

        return (int) $value;
    }

    /**
     * Display the specified resource.
     */
    public function show(Car $car): Response
    {
        abort_unless($car->isPubliclyVisible(), 404);

        $car->load(['images']);
        $car->makeHidden(Car::PRIVATE_MODERATION_FIELDS);
        $offer = ! Auth::user() ?
            null : $car->offers()->byMe()->nonInvalidated()->first();

        return inertia(
            'Car/Show',
            [
                'car' => $car,
                'offerMade' => $offer,
            ]
        );
    }
}
