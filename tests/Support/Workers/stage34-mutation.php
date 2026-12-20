<?php

declare(strict_types=1);

use App\Http\Controllers\AdminCarModerationController;
use App\Http\Controllers\CarOfferController;
use App\Http\Controllers\SellerCarAcceptOfferController;
use App\Http\Controllers\SellerCarController;
use App\Http\Controllers\SellerCarImageController;
use App\Models\Car;
use App\Models\CarImage;
use App\Models\Offer;
use App\Models\User;
use App\Services\ImageFiles;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ConcurrencyEnvironment;

try {
    if ($argc !== 5 || ! in_array($argv[1], ['submit', 'edit', 'approve', 'reject', 'accept', 'delete_car', 'add_image', 'remove_image'], true)
        || ! ctype_digit($argv[2]) || ! ctype_digit($argv[3]) || ! ctype_digit($argv[4])) {
        throw new RuntimeException('Invalid worker arguments.');
    }
    define('CONCURRENCY_LIBRARY_ONLY', true);
    require '/var/www/tests/Support/ConcurrencyEnvironment.php';
    $app = ConcurrencyEnvironment::application();
    ConcurrencyEnvironment::verifySchema(required: true);
    $user = User::findOrFail((int) $argv[2]);
    $car = Car::withTrashed()->findOrFail((int) $argv[3]);
    $related = (int) $argv[4];
    Auth::setUser($user);
    $session = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
    echo 'READY '.getmypid().' '.$session."\n";
    flush();
    $read = [STDIN];
    $write = $except = null;
    if (stream_select($read, $write, $except, 15) !== 1 || trim((string) fgets(STDIN)) !== 'run') {
        throw new RuntimeException('Worker barrier failed.');
    }
    $reported = false;
    DB::connection()->beforeExecuting(function (string $query) use (&$reported): void {
        if (! $reported && str_contains(strtolower($query), 'from `cars`') && str_contains(strtolower($query), 'for update')) {
            $reported = true;
            echo "LOCKING\n";
            flush();
        }
    });
    $status = 302;
    try {
        $request = Request::create('/', 'PUT', ['year' => 2021, 'brand' => 'Changed', 'model' => 'Model', 'type' => 'Sedan', 'price' => 1000, 'revision' => 1, 'reason' => 'Correction required', 'amount' => 500]);
        $request->setUserResolver(fn () => $user);
        match ($argv[1]) {
            'submit' => $app->make(CarOfferController::class)->store($car, $request),
            'edit' => $app->make(SellerCarController::class)->update($request, $car),
            'approve' => $app->make(AdminCarModerationController::class)->approve($request, $car),
            'reject' => $app->make(AdminCarModerationController::class)->reject($request, $car),
            'accept' => $app->make(SellerCarAcceptOfferController::class)(Offer::findOrFail($related)),
            'delete_car' => $app->make(SellerCarController::class)->destroy($car),
            'add_image' => (function () use ($app, $car, $user, $related): void {
                $images = array_map(fn (int $i) => UploadedFile::fake()->image("race-{$i}.png"), range(1, max(1, $related)));
                $request = Request::create('/', 'POST', [], [], ['images' => $images]);
                $request->setUserResolver(fn () => $user);
                $app->make(SellerCarImageController::class)->store($car, $request, $app->make(ImageFiles::class));
            })(),
            'remove_image' => $app->make(SellerCarImageController::class)->destroy($car, CarImage::findOrFail($related), $app->make(ImageFiles::class)),
        };
    } catch (ValidationException) {
        $status = 422;
    } catch (HttpExceptionInterface $exception) {
        $status = $exception->getStatusCode();
    } catch (Throwable) {
        $status = 500;
    }
    echo 'RESULT '.$status."\n";
    flush();
} catch (Throwable) {
    fwrite(STDOUT, "WORKER_FAILED\n");
    exit(1);
}
