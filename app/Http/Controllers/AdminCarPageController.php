<?php

namespace App\Http\Controllers;

use App\Models\Car;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Response;

class AdminCarPageController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('moderate', new Car);
        $filter = $request->query('filter');
        $filter = in_array($filter, ['pending', 'approved', 'deleted', 'all'], true) ? $filter : 'pending';
        $query = Car::query()->select(['id', 'year', 'brand', 'model', 'type', 'price', 'moderation_status', 'sold_at', 'deleted_at', 'created_at'])
            ->with('representativeImage:id,car_id')->withCount('images');
        if ($filter === 'deleted') {
            $query->onlyTrashed();
        } elseif ($filter === 'all') {
            $query->withTrashed();
        } else {
            $query->where('moderation_status', $filter)->whereNull('sold_at');
        }

        return inertia('Admin/Index', [
            'filter' => $filter,
            'cars' => $query->orderByDesc('created_at')->orderByDesc('id')->paginate(10)->appends(['filter' => $filter]),
        ]);
    }

    public function show(Request $request, string $car): Response
    {
        $car = Car::withTrashed()->select(['id', 'year', 'brand', 'model', 'type', 'price', 'by_user_id', 'moderation_status', 'moderation_revision', 'sold_at', 'deleted_at', 'created_at', 'updated_at'])
            ->with(['owner:id,name', 'images:id,car_id'])->findOrFail($car);
        Gate::authorize('moderate', $car);
        $filter = $request->query('filter');
        $filter = in_array($filter, ['pending', 'approved', 'deleted', 'all'], true) ? $filter : 'pending';

        return inertia('Admin/Show', ['car' => $car, 'filter' => $filter]);
    }
}
