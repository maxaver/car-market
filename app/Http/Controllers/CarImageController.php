<?php

namespace App\Http\Controllers;

use App\Models\CarImage;
use App\Models\User;
use ErrorException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\Response;

class CarImageController extends Controller
{
    public function __invoke(Request $request, string $image): Response
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $carImage = CarImage::query()->find($image);
        $car = $carImage?->car()->withTrashed()->first();

        if (! $carImage || ! $car) {
            return response('', 404, $headers);
        }

        if (! $car->isPubliclyVisible()) {
            $user = $request->user();

            if (! $user instanceof User || ! $user->hasVerifiedEmail() || ($user->id !== $car->by_user_id && ! $user->is_admin)) {
                return response('', 404, $headers);
            }
        }

        try {
            $stream = Storage::disk('public')->readStream($carImage->filename);
        } catch (FilesystemException) {
            return response('', 404, $headers);
        }

        if (! is_resource($stream)) {
            return response('', 404, $headers);
        }

        try {
            $mimeType = mime_content_type($stream);
        } catch (ErrorException) {
            $mimeType = false;
        }

        if (! in_array($mimeType, ['image/jpeg', 'image/png'], true)) {
            fclose($stream);

            return response('', 404, $headers);
        }

        $headers['Content-Type'] = $mimeType;
        $headers['X-Content-Type-Options'] = 'nosniff';

        if ($request->isMethod('HEAD')) {
            fclose($stream);

            return response('', 200, $headers);
        }

        return response()->stream(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, headers: $headers);
    }
}
