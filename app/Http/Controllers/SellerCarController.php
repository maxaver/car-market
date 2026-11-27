<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Response;

class SellerCarController extends Controller
{
    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        // $this->authorize('create', Listing::class);
        return inertia('Seller/Create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->user()->cars()->create(
            $request->validate([
                'year' => 'required|integer|min:1970|max:'.(date('Y') + 1),
                'brand' => 'required|string|max:255',
                'model' => 'required|string|max:255',
                'type' => 'required|string|max:255',
                'price' => 'required|integer|min:0|max:4294967295',
            ])
        );

        return redirect()->route('seller.car.index')
            ->with('success', 'Car was added!');
    }

    public function edit(Car $car): Response
    {
        abort_unless($car->by_user_id === Auth::id(), 403);
        abort_if($car->sold_at !== null || $car->trashed(), 403);

        return inertia(
            'Seller/Edit',
            [
                'car' => $car,
            ]
        );
    }

    public function update(Request $request, Car $car): RedirectResponse
    {
        DB::transaction(function () use ($request, $car): void {
            $car = Car::withTrashed()->lockForUpdate()->findOrFail($car->id);

            abort_unless($car->by_user_id === Auth::id(), 403);
            abort_if($car->sold_at !== null || $car->trashed(), 403);

            $car->update(
                $request->validate([
                    'year' => 'required|integer|min:1970|max:'.(date('Y') + 1),
                    'brand' => 'required|string|max:255',
                    'model' => 'required|string|max:255',
                    'type' => 'required|string|max:255',
                    'price' => 'required|integer|min:0|max:4294967295',
                ])
            );
        });

        return redirect()->route('seller.car.index')
            ->with('success', 'Car was changed!');
    }

    public function index(Request $request): Response
    {
        $by = $request->query('by');
        $order = $request->query('order');

        if (! in_array($by, ['created_at', 'price'], true)) {
            $by = 'created_at';
            $order = null;
        }

        $filters = [
            'deleted' => $request->boolean('deleted'),
            'by' => $by,
            'order' => is_string($order) && strtolower($order) === 'asc' ? 'asc' : 'desc',
        ];

        /** @var User $user */
        $user = Auth::user();

        return inertia('Seller/Index', [
            'filters' => $filters,
            'cars' => $user->cars()
                ->filterCars($filters)
                ->orderBy($filters['by'], $filters['order'])
                ->orderByDesc('cars.id')
                ->with('representativeImage:id,car_id')
                ->withCount('images')
                ->withCount('offers')
                ->paginate(5)
                ->withQueryString()
                ->through(fn (Car $car): array => [
                    ...$car->toArray(),
                    'images_url' => $car->trashed()
                        ? route('seller.car.show', $car, absolute: false).'#images'
                        : route('seller.car.image.create', $car, absolute: false),
                ]),
        ]);
    }

    public function destroy(Car $car): RedirectResponse
    {
        abort_unless($car->by_user_id === Auth::id(), 403);

        $car->delete();

        return redirect()->back()
            ->with('success', 'Car deleted successfully.');
    }

    public function restore(Car $car): RedirectResponse
    {
        abort_unless($car->by_user_id === Auth::id(), 403);
        abort_unless($car->trashed(), 404);

        $car->restore();

        return redirect()->back()->with('success', 'Car was restored!');
    }

    public function show(Car $car): Response
    {
        abort_unless($car->by_user_id === Auth::id(), 403);

        if ($car->trashed()) {
            $car->load('images');
        }

        return inertia(
            'Seller/Show',
            ['car' => $car->load('offers', 'offers.bidder')]
        );
    }
}
