<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\CarImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use RuntimeException;
use Throwable;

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

        /** @var array{images: list<UploadedFile>} $validated */
        $validated = $request->validate([
            'images' => ['bail', 'required', 'array', 'list', 'max:5'],
            'images.*' => ['bail', 'required', 'file', 'mimes:jpeg,png,jpg', 'max:5000'],
        ], [
            'images.required' => 'Select at least one image to upload.',
            'images.array' => 'Submit the images as a list of files.',
            'images.list' => 'Submit the images as a list of files.',
            'images.max' => 'Upload no more than 5 images at a time.',
            'images.*.required' => 'Each image must be an uploaded file.',
            'images.*.file' => 'Each image must be an uploaded file.',
            'images.*.uploaded' => 'An image failed to upload. Select a file of 5,000 KB or less and try again.',
            'images.*.mimes' => 'The file should be in one of these formats: .jpeg, .png, or .jpg',
            'images.*.max' => 'Each image must be 5,000 KB or less.',
        ]);

        $paths = [];

        try {
            $disk = Storage::disk('public');

            foreach ($validated['images'] as $file) {
                $path = $file->hashName('images');

                if ($disk->exists($path)) {
                    throw new RuntimeException("Car image path already exists [{$path}].");
                }

                // A failed write can leave a partial file at the destination.
                $paths[] = $path;

                if ($disk->putFileAs('images', $file, basename($path)) === false) {
                    throw new RuntimeException("Unable to write car image [{$path}].");
                }
            }

            DB::transaction(function () use ($car, $paths): void {
                foreach ($paths as $path) {
                    if ($car->images()->save(new CarImage(['filename' => $path])) === false) {
                        throw new RuntimeException("Unable to save car image [{$path}].");
                    }
                }
            });
        } catch (Throwable $exception) {
            foreach ($paths as $path) {
                try {
                    $this->deleteStoredImage($path);
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            report($exception);

            throw ValidationException::withMessages([
                'images' => 'The images could not be saved. Please try again.',
            ]);
        }

        return redirect()->back()->with('success', 'Images Uploaded!');
    }

    public function destroy(Car $car, CarImage $image): RedirectResponse
    {
        abort_unless($car->by_user_id === Auth::id(), 403);

        $image = $car->images()->findOrFail($image->id);

        try {
            $this->deleteStoredImage($image->filename);

            if (! $image->delete()) {
                throw new RuntimeException("Unable to remove car image record [{$image->id}].");
            }
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->back()->with('error', 'The image could not be deleted. Please try again.');
        }

        return redirect()->back()->with('success', 'Image was deleted!');
    }

    private function deleteStoredImage(string $path): void
    {
        if (! Storage::disk('public')->delete($path)) {
            throw new RuntimeException("Unable to delete car image [{$path}].");
        }
    }
}
