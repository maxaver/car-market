<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Illuminate\Support\Facades\Auth;

class SellerCarController extends Controller
{
    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create(): Response
    {
        // $this->authorize('create', Listing::class);
        return inertia('Seller/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $request->user()->cars()->create(
            $request->validate([
                'year' => 'required|integer|min:1970|max:' . (date('Y') + 1),
                'brand' => 'required|string|max:255',
                'model' => 'required|string|max:255',
                'type' => 'required|string|max:255',
                'price' => 'required|integer',
            ])
        );

        return redirect()->route('seller.car.index')
            ->with('success', 'Car was added!');
    }

    public function edit(Car $car): Response
    {
        return inertia(
            'Seller/Edit',
            [
                'car' => $car,
            ]
        );
    }

    public function update(Request $request, Car $car): RedirectResponse
    {
        $car->update(
            $request->validate([
                'year' => 'required|integer|min:1970|max:' . (date('Y') + 1),
                'brand' => 'required|string|max:255',
                'model' => 'required|string|max:255',
                'type' => 'required|string|max:255',
                'price' => 'required|integer',
            ])
        );

        return redirect()->route('seller.car.index')
            ->with('success', 'Car was changed!');
    }

    public function index(Request $request): Response
    {
        $filters = [
            'deleted' => $request->boolean('deleted'),
            ...$request->only(['by', 'order']),
        ];

        /** @var User $user */
        $user = Auth::user();

        return inertia('Seller/Index', [
            'filters' => $filters,
            'cars' => $user->cars()
                ->filterCars($filters)
                ->withCount('images')
                ->withCount('offers')
                ->paginate(5)
                ->withQueryString(),
        ]);
    }

    public function destroy(Car $car): RedirectResponse
    {
        $car->delete();

        return redirect()->back()
            ->with('success', 'Car deleted successfully.');
    }

    public function restore(Car $car): RedirectResponse
    {
        $car->restore();

        return redirect()->back()->with('success', 'Car was restored!');
    }

    public function show(Car $car): Response
    {
        return inertia(
            'Seller/Show',
            ['car' => $car->load('offers', 'offers.bidder')]
        );
    }
}
