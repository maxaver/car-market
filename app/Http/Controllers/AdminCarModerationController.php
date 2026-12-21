<?php

namespace App\Http\Controllers;

use App\Enums\ModerationStatus;
use App\Models\Car;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AdminCarModerationController extends Controller
{
    public function show(Request $request, string $car): JsonResponse
    {
        $car = Car::withTrashed()->findOrFail($car);
        Gate::forUser($request->user())->authorize('moderate', $car);

        return response()->json(['car' => $car->load('images')]);
    }

    public function approve(Request $request, Car $car): RedirectResponse
    {
        $validated = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $this->review($request, $car, (int) $validated['revision'], ModerationStatus::Approved, null);

        return back()->with('success', 'Vehicle approved.');
    }

    public function reject(Request $request, Car $car): RedirectResponse
    {
        $validated = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'max:2000', 'regex:/\S/u']]);
        $this->review($request, $car, (int) $validated['revision'], ModerationStatus::Rejected, trim($validated['reason']));

        return back()->with('success', 'Vehicle rejected.');
    }

    private function review(Request $request, Car $car, int $revision, ModerationStatus $status, ?string $reason): void
    {
        DB::transaction(function () use ($request, $car, $revision, $status, $reason): void {
            $car = Car::withTrashed()->lockForUpdate()->findOrFail($car->id);
            Gate::forUser($request->user())->authorize('moderate', $car);
            abort_if($car->trashed() || $car->sold_at !== null || $car->getRawOriginal('moderation_status') !== ModerationStatus::Pending->value, 409, 'The vehicle is not eligible for review.');
            abort_unless($car->moderation_revision === $revision, 409, 'The vehicle has changed. Refresh and review it again.');
            $car->moderation_status = $status->value;
            $car->reviewed_at = now();
            $car->reviewer()->associate($request->user());
            $car->rejection_reason = $reason;
            $car->save();
        });
    }

    public function destroy(Request $request, Car $car): RedirectResponse
    {
        DB::transaction(function () use ($request, $car): void {
            $car = Car::withTrashed()->lockForUpdate()->findOrFail($car->id);
            Gate::forUser($request->user())->authorize('moderate', $car);
            if (! $car->trashed()) {
                $car->deletion_origin = 'admin';
                $car->moderation_revision++;
                $car->save();
                $car->delete();
            }
        });

        return back()->with('success', 'Vehicle deleted.');
    }

    public function restore(Request $request, Car $car): RedirectResponse
    {
        DB::transaction(function () use ($request, $car): void {
            $car = Car::withTrashed()->lockForUpdate()->findOrFail($car->id);
            Gate::forUser($request->user())->authorize('moderate', $car);
            abort_unless($car->trashed(), 404);
            $car->moderation_status = ModerationStatus::Pending->value;
            $car->moderation_revision++;
            $car->reviewed_at = null;
            $car->reviewed_by_user_id = null;
            $car->rejection_reason = null;
            $car->deletion_origin = null;
            $car->restore();
        });

        return back()->with('success', 'Vehicle restored.');
    }
}
