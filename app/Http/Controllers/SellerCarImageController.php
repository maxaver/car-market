<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\CarImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Response;

class SellerCarImageController extends Controller
{
    public function create(Car $car): Response
    {
        abort_unless($car->by_user_id === Auth::id(), 403);

        $car->load(['images']);

        return inertia('Seller/CarImage/Create', ['car' => $car]);
    }

    public function store(Car $car, Request $request): RedirectResponse
    {
        abort_unless($car->by_user_id === Auth::id(), 403);

        if ($request->hasFile('images')) {
            $request->validate(
                [
                    'images.*' => 'mimes:jpeg,png,jpg|max:5000',
                ],
                [
                    'images.*.mimes' => 'The file should be in one of these formats: .jpeg, .png, or .jpg',
                ]
            );
            foreach ($request->file('images') as $file) {
                $path = $file->store('images', 'public');

                $car->images()->save(new CarImage(['filename' => $path]));
            }
        }

        return redirect()->back()->with('success', 'Images Uploaded!');
    }

    public function destroy(Car $car, CarImage $image): RedirectResponse
    {
        abort_unless($car->by_user_id === Auth::id(), 403);

        $car->images()->findOrFail($image->id);

        Storage::disk('public')->delete($image->filename);
        $image->delete();

        return redirect()->back()->with('success', 'Image was deleted!');
    }
}
