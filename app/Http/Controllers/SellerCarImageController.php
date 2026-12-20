<?php

namespace App\Http\Controllers;

use App\Enums\ModerationStatus;
use App\Models\Car;
use App\Models\CarImage;
use App\Models\User;
use App\Services\ImageFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class SellerCarImageController extends Controller
{
    public function create(Car $car): Response
    {
        abort_unless($car->by_user_id === Auth::id(), 403);
        $car->load(['images']);

        return inertia('Seller/CarImage/Create', ['car' => $car]);
    }

    public function store(Car $car, Request $request, ImageFiles $files): RedirectResponse
    {
        abort_unless($car->by_user_id === Auth::id(), 403);
        abort_if($car->sold_at !== null || $car->trashed(), 403);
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
        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Image uploads require a top-level transaction.');
        }
        if (! $files->beginUpload()) {
            throw ValidationException::withMessages(['images' => 'Image storage is busy. Please try again.']);
        }
        $owned = [];
        $paths = [];
        $commitAttempted = false;
        $failure = null;
        try {
            foreach ($validated['images'] as $file) {
                $paths[] = $files->write($file, $owned);
            }
            DB::transaction(function () use ($car, $paths, &$commitAttempted): void {
                $car = Car::withTrashed()->lockForUpdate()->findOrFail($car->id);
                $seller = User::find(Auth::id());
                abort_unless($seller !== null && $seller->hasVerifiedEmail() && $car->by_user_id === $seller->id, 403);
                abort_if($car->sold_at !== null || $car->trashed(), 403);
                $images = $car->images()->orderBy('id')->lockForUpdate()->get();
                if ($images->count() + count($paths) > 5) {
                    throw ValidationException::withMessages(['images' => 'A vehicle may have at most five images.']);
                }
                foreach ($paths as $path) {
                    if ($car->images()->save(new CarImage(['filename' => $path])) === false) {
                        throw new RuntimeException('Image record could not be saved.');
                    }
                }
                $this->resubmit($car);
                // A failure after this point may mean that the database committed.
                $commitAttempted = true;
            });
        } catch (Throwable $exception) {
            $failure = $exception;
            if ($commitAttempted) {
                try {
                    if ($paths !== [] && DB::table('car_images')->useWritePdo()->where('car_id', $car->id)->whereIn('filename', $paths)->count() === count($paths)) {
                        $failure = null;
                    }
                } catch (Throwable $checkException) {
                    report($checkException);
                }
            }
        } finally {
            $files->endUpload();
        }
        if ($failure !== null) {
            // An attempted commit has an uncertain outcome: retain every file.
            if (! $commitAttempted) {
                foreach ($owned as $path => $identity) {
                    try {
                        $files->cleanup($path, $identity);
                    } catch (Throwable $cleanupException) {
                        report($cleanupException);
                    }
                }
            }
            if ($failure instanceof ValidationException || $failure instanceof HttpExceptionInterface) {
                throw $failure;
            }
            report($failure);
            throw ValidationException::withMessages(['images' => 'The images could not be saved. Please try again.']);
        }

        return redirect()->back()->with('success', 'Images Uploaded!');
    }

    public function destroy(Car $car, CarImage $image, ImageFiles $files): RedirectResponse
    {
        abort_unless($car->by_user_id === Auth::id(), 403);
        $path = DB::transaction(function () use ($car, $image): string {
            $car = Car::withTrashed()->lockForUpdate()->findOrFail($car->id);
            $seller = User::find(Auth::id());
            abort_unless($seller !== null && $seller->hasVerifiedEmail() && $car->by_user_id === $seller->id, 403);
            abort_if($car->sold_at !== null || $car->trashed(), 403);
            $images = $car->images()->orderBy('id')->lockForUpdate()->get();
            $image = $images->firstWhere('id', $image->id);
            abort_unless($image instanceof CarImage, 404);
            if ($images->count() <= 1) {
                throw ValidationException::withMessages(['image' => 'A vehicle must retain at least one image.']);
            }
            if ($image->delete() === false) {
                throw new RuntimeException('Image record could not be deleted.');
            }
            $this->resubmit($car);

            return $image->filename;
        });
        DB::afterCommit(function () use ($files, $path): void {
            try {
                $files->cleanup($path);
            } catch (Throwable $exception) {
                report($exception);
            }
        });

        return redirect()->back()->with('success', 'Image was deleted!');
    }

    private function resubmit(Car $car): void
    {
        $car->moderation_status = ModerationStatus::Pending->value;
        $car->moderation_revision++;
        $car->reviewed_at = null;
        $car->reviewed_by_user_id = null;
        $car->rejection_reason = null;
        if (! $car->save()) {
            throw new RuntimeException('Vehicle moderation update failed.');
        }
    }
}
