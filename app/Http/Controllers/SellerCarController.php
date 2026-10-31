<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use App\Models\Car;
use Illuminate\Http\Request;

class SellerCarController extends Controller
{
    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        // $this->authorize('create', Listing::class);
        return inertia('Seller/Create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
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

    public function edit(Car $car)
    {
        return inertia(
            'Seller/Edit',
            [
                'car' => $car
            ]
        );
    }

    public function update(Request $request, Car $car)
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


    public function index(Request $request)
    {
        $filters = [
            'deleted' => $request->boolean('deleted'),
            ...$request->only(['by', 'order'])
        ];

        return inertia('Seller/Index', [
            'filters' => $filters,
            'cars' => Auth::user()->cars()
                ->filter($filters)
                ->withCount('images')
                ->withCount('offers')
                ->paginate(5)
                ->withQueryString()
        ]);
    }

    public function destroy(Car $car)
    {
        $car->delete();

        return redirect()->back()
            ->with('success', 'Car deleted successfully.');
    }

    public function restore(Car $car)
    {
        $car->restore();

        return redirect()->back()->with('success', 'Car was restored!');
    }

    public function show(Car $car)
    {
        return inertia(
            'Seller/Show',
            ['car' => $car->load('offers', 'offers.bidder')]
        );
    }
}
