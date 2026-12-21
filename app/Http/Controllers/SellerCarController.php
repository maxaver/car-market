<?php

namespace App\Http\Controllers;

use App\Enums\ModerationStatus;
use App\Enums\VehicleType;
use App\Models\Car;
use App\Models\User;
use Closure;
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
        return inertia('Seller/Create', ['vehicleTypes' => VehicleType::options()]);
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
                'type' => ['required', 'string', 'max:255', $this->vehicleTypeRule()],
                'price' => 'required|integer|min:0|max:4294967295',
            ])
        );

        return redirect()->route('seller.car.index')
            ->with('success', 'Vehicle submitted successfully. Your vehicle listing is pending administrator review and will become publicly visible only after approval.');
    }

    public function edit(Car $car): Response
    {
        abort_unless($car->by_user_id === Auth::id(), 403);
        abort_if($car->sold_at !== null || $car->trashed(), 403);

        return inertia(
            'Seller/Edit',
            [
                'car' => $car,
                'vehicleTypes' => VehicleType::options(),
            ]
        );
    }

    public function update(Request $request, Car $car): RedirectResponse
    {
        DB::transaction(function () use ($request, $car): void {
            $car = Car::withTrashed()->lockForUpdate()->findOrFail($car->id);

            abort_unless($car->by_user_id === Auth::id(), 403);
            abort_if($car->sold_at !== null || $car->trashed(), 403);

            $validated = $request->validate([
                'year' => 'required|integer|min:1970|max:'.(date('Y') + 1),
                'brand' => 'required|string|max:255',
                'model' => 'required|string|max:255',
                'type' => ['required', 'string', 'max:255', $this->vehicleTypeRule($car->type)],
                'price' => 'required|integer|min:0|max:4294967295',
            ]);

            $changed = (int) $validated['year'] !== (int) $car->year
                || (int) $validated['price'] !== (int) $car->price
                || $validated['brand'] !== $car->brand
                || $validated['model'] !== $car->model
                || $validated['type'] !== $car->type;

            if ($changed) {
                $car->offers()->outstanding()->lockForUpdate()->get();
                $car->offers()->outstanding()->update(['invalidated_at' => now()]);
                $car->fill($validated);
                $car->moderation_revision++;
                $car->moderation_status = ModerationStatus::Pending->value;
                $car->reviewed_at = null;
                $car->reviewed_by_user_id = null;
                $car->rejection_reason = null;
                $car->save();
            }
        });

        return redirect()->route('seller.car.index')
            ->with('success', 'Car was changed!');
    }

    private function vehicleTypeRule(?string $currentType = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($currentType): void {
            if (! is_string($value) || (! in_array($value, VehicleType::values(), true) && $value !== $currentType)) {
                $fail('The selected type is invalid.');
            }
        };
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
                ->withCount(['offers', 'offers as outstanding_offers_count' => fn ($query) => $query->outstanding()])
                ->paginate(5)
                ->withQueryString()
                ->through(fn (Car $car): array => [
                    ...$car->toArray(),
                    'actionable_offers_count' => $car->isPubliclyVisible() ? (int) $car->getAttribute('outstanding_offers_count') : 0,
                    'suspended_offers_count' => $car->isPubliclyVisible() ? 0 : (int) $car->getAttribute('outstanding_offers_count'),
                    'images_url' => $car->trashed()
                        ? route('seller.car.show', $car, absolute: false).'#images'
                        : route('seller.car.image.create', $car, absolute: false),
                ]),
        ]);
    }

    public function destroy(Car $car): RedirectResponse
    {
        DB::transaction(function () use ($car): void {
            $car = Car::withTrashed()->lockForUpdate()->findOrFail($car->id);
            abort_unless($car->by_user_id === Auth::id(), 403);
            if (! $car->trashed()) {
                $car->deletion_origin = 'seller';
                $car->moderation_revision++;
                $car->save();
                $car->delete();
            }
        });

        return redirect()->back()
            ->with('success', 'Car deleted successfully.');
    }

    public function restore(Car $car): RedirectResponse
    {
        DB::transaction(function () use ($car): void {
            $car = Car::withTrashed()->lockForUpdate()->findOrFail($car->id);
            abort_unless($car->by_user_id === Auth::id(), 403);
            abort_unless($car->trashed(), 404);
            abort_unless($car->deletion_origin === 'seller', 403);
            $car->moderation_status = ModerationStatus::Pending->value;
            $car->moderation_revision++;
            $car->reviewed_at = null;
            $car->reviewed_by_user_id = null;
            $car->rejection_reason = null;
            $car->deletion_origin = null;
            $car->restore();
        });

        return redirect()->back()->with('success', 'Car was restored!');
    }

    public function show(Car $car): Response
    {
        abort_unless($car->by_user_id === Auth::id(), 404);

        if ($car->trashed()) {
            $car->load('images');
        }

        $car->load('offers', 'offers.bidder');
        $car->offers->each(function ($offer) use ($car): void {
            $status = $offer->accepted_at !== null ? 'accepted'
                : ($offer->rejected_at !== null ? 'rejected'
                    : ($offer->invalidated_at !== null ? 'invalidated'
                        : ($car->isPubliclyVisible() ? 'outstanding' : 'suspended')));
            $offer->setAttribute('presentation_status', $status);
        });

        return inertia(
            'Seller/Show',
            ['car' => $car]
        );
    }
}
