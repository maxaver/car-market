<?php

use App\Enums\ModerationStatus;
use App\Http\Controllers\AdminCarModerationController;
use App\Http\Controllers\SellerCarController;
use App\Models\Car;
use App\Models\User;
use App\Services\ImageStorageLock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/** @param array{string,int,int} $a @param array{string,int,int} $b @return array{int,int} */
function stage34Race(int $carId, array $a, array $b): array
{
    $connection = DB::connection('mariadb');
    $workers = [];
    $inputs = [];
    $sessions = [];
    $connection->beginTransaction();
    try {
        DB::table('cars')->where('id', $carId)->lockForUpdate()->first();
        foreach ([$a, $b] as [$action, $userId, $relatedId]) {
            $input = new InputStream;
            $worker = new Process([PHP_BINARY, __DIR__.'/../Support/Workers/stage34-mutation.php', $action, (string) $userId, (string) $carId, (string) $relatedId], '/var/www', timeout: 15);
            $worker->setInput($input);
            $worker->start();
            $workers[] = $worker;
            $inputs[] = $input;
            $buffer = '';
            $ready = $worker->waitUntil(function ($type, $output) use (&$buffer): bool {
                $buffer .= $output;

                return preg_match('/READY (\d+) (\d+)\n/', $buffer) === 1 || str_contains($buffer, 'WORKER_FAILED');
            });
            expect($ready)->toBeTrue();
            expect(preg_match('/READY (\d+) (\d+)\n/', $buffer, $matches))->toBe(1);
            $sessions[] = [(int) $matches[1], (int) $matches[2]];
        }
        expect($sessions[0][0])->not->toBe($sessions[1][0]);
        expect($sessions[0][1])->not->toBe($sessions[1][1]);
        foreach ($inputs as $input) {
            $input->write("run\n");
        }
        foreach ($workers as $worker) {
            $buffer = '';
            $reached = $worker->waitUntil(function ($type, $output) use (&$buffer): bool {
                $buffer .= $output;

                return str_contains($buffer, "LOCKING\n") || str_contains($buffer, 'WORKER_FAILED') || str_contains($buffer, 'RESULT ');
            });
            expect($reached)->toBeTrue();
            expect($buffer)->toContain("LOCKING\n");
        }
        $connection->commit();
        $results = [];
        foreach ($workers as $worker) {
            $worker->wait();
            expect($worker->isSuccessful())->toBeTrue();
            expect(preg_match('/RESULT (\d+)\n/', $worker->getOutput(), $matches))->toBe(1);
            $results[] = (int) $matches[1];
        }

        return [$results[0], $results[1]];
    } finally {
        if ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
        foreach ($workers as $worker) {
            if ($worker->isRunning()) {
                $worker->stop(1, 9);
            }
        }
        foreach ($inputs as $input) {
            $input->close();
        }
    }
}

/** @return array{User,User,User,User,Car} */
function stage34RaceFixture(ModerationStatus $status): array
{
    $seller = User::factory()->create();
    $buyer = User::factory()->create();
    $other = User::factory()->create();
    $admin = User::factory()->create()->forceFill(['is_admin' => true]);
    $admin->save();
    $car = Car::factory()->for($seller, 'owner')->create(['year' => 2020, 'brand' => 'Brand', 'model' => 'Model', 'type' => 'Sedan', 'price' => 1000, 'moderation_status' => $status]);

    return [$seller, $buyer, $other, $admin, $car];
}

/** @param list<User> $users */
function stage34CleanupFixture(Car $car, array $users): void
{
    DB::table('notifications')->whereIn('notifiable_id', array_map(fn (User $user) => $user->id, $users))->where('notifiable_type', User::class)->delete();
    DB::table('offers')->where('car_id', $car->id)->delete();
    $paths = DB::table('car_images')->where('car_id', $car->id)->pluck('filename');
    DB::table('car_images')->where('car_id', $car->id)->delete();
    foreach ($paths as $path) {
        if (preg_match('~\Aimages/cm_[A-Za-z0-9]{40}\.(jpg|png)\z~D', $path) === 1) {
            Storage::disk('public')->delete($path);
        }
    }
    DB::table('cars')->where('id', $car->id)->delete();
    DB::table('users')->whereIn('id', array_map(fn (User $user) => $user->id, $users))->delete();
}

test('MariaDB serializes concurrent initial and replacement offer submissions', function (bool $replacement) {
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    try {
        if ($replacement) {
            $old = $car->offers()->create(['bidder_id' => $buyer->id, 'amount' => 100]);
            $old->forceFill(['invalidated_at' => now()])->save();
        }
        $result = stage34Race($car->id, ['submit', $buyer->id, 0], ['submit', $buyer->id, 0]);
        sort($result);
        expect($result)->toBe([302, 403])
            ->and(DB::table('offers')->where('car_id', $car->id)->where('bidder_id', $buyer->id)->whereNull('invalidated_at')->count())->toBe(1)
            ->and(DB::table('notifications')->where('notifiable_id', $seller->id)->count())->toBe(1);
        if ($replacement) {
            expect(DB::table('offers')->where('id', $old->id)->value('invalidated_at'))->not->toBeNull();
        }
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
})->with([false, true]);

test('MariaDB serializes a meaningful field update against an offer submission', function () {
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    try {
        [$submit, $edit] = stage34Race($car->id, ['submit', $buyer->id, 0], ['edit', $seller->id, 0]);
        expect($edit)->toBe(302)->and($submit)->toBeIn([302, 404]);
        $car->refresh();
        expect($car->moderation_status)->toBe(ModerationStatus::Pending)->and($car->moderation_revision)->toBe(2);
        $offers = DB::table('offers')->where('car_id', $car->id)->get();
        expect($offers)->toHaveCount($submit === 302 ? 1 : 0);
        if ($submit === 302) {
            expect($offers[0]->invalidated_at)->not->toBeNull();
        }
        expect(DB::table('notifications')->where('notifiable_id', $seller->id)->count())->toBe($submit === 302 ? 1 : 0);
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});

test('MariaDB serializes acceptance against permanent invalidation', function () {
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    $offer = $car->offers()->create(['bidder_id' => $buyer->id, 'amount' => 100]);
    try {
        [$accept, $edit] = stage34Race($car->id, ['accept', $seller->id, $offer->id], ['edit', $seller->id, 0]);
        $car->refresh();
        $offer->refresh();
        if ($accept === 302) {
            expect($edit)->toBe(403)->and($car->sold_at)->not->toBeNull()->and($offer->accepted_at)->not->toBeNull()->and($offer->invalidated_at)->toBeNull();
        } else {
            expect($accept)->toBe(409)->and($edit)->toBe(302)->and($car->sold_at)->toBeNull()->and($offer->accepted_at)->toBeNull()->and($offer->invalidated_at)->not->toBeNull();
        }
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});

test('MariaDB serializes competing acceptances into one completed sale', function () {
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    $first = $car->offers()->create(['bidder_id' => $buyer->id, 'amount' => 100]);
    $second = $car->offers()->create(['bidder_id' => $other->id, 'amount' => 200]);
    try {
        $result = stage34Race($car->id, ['accept', $seller->id, $first->id], ['accept', $seller->id, $second->id]);
        sort($result);
        expect($result)->toBe([302, 409])->and($car->fresh()->sold_at)->not->toBeNull()
            ->and(DB::table('offers')->where('car_id', $car->id)->whereNotNull('accepted_at')->count())->toBe(1)
            ->and(DB::table('offers')->where('car_id', $car->id)->whereNotNull('rejected_at')->count())->toBe(1);
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});

test('MariaDB review races cannot approve or reject a newer field revision', function (string $decision) {
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Pending);
    try {
        [$review, $edit] = stage34Race($car->id, [$decision, $admin->id, 0], ['edit', $seller->id, 0]);
        expect($review)->toBeIn([302, 409])->and($edit)->toBe(302)
            ->and($car->fresh()->moderation_status)->toBe(ModerationStatus::Pending)
            ->and($car->fresh()->moderation_revision)->toBe(2)->and($car->fresh()->reviewed_at)->toBeNull();
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
})->with(['approve', 'reject']);

test('MariaDB serializes competing administrator decisions', function () {
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Pending);
    try {
        $result = stage34Race($car->id, ['approve', $admin->id, 0], ['reject', $admin->id, 0]);
        sort($result);
        expect($result)->toBe([302, 409])->and($car->fresh()->moderation_revision)->toBe(1)
            ->and($car->fresh()->moderation_status)->toBeIn([ModerationStatus::Approved, ModerationStatus::Rejected]);
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});

function stage34EnsureImageLock(): void
{
    $disk = Storage::disk('public');
    if (! file_exists($disk->path('.car-image-maintenance.lock'))) {
        provisionImageTestLock($disk);
    }
    $lock = app(ImageStorageLock::class);
    if (! $lock->acquire(false)) {
        throw new RuntimeException('Disposable image lock is unavailable.');
    }
    $lock->release();
}

test('MariaDB serializes competing image additions at the five-image limit', function (int $existing, int $batch) {
    stage34EnsureImageLock();
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    for ($i = 0; $i < $existing; $i++) {
        $car->images()->create(['filename' => 'images/'.str_repeat((string) $i, 40).'.jpg']);
    }
    $offer = $car->offers()->create(['bidder_id' => $buyer->id, 'amount' => 100]);
    try {
        $result = stage34Race($car->id, ['add_image', $seller->id, $batch], ['add_image', $seller->id, $batch]);
        sort($result);
        expect($result)->toBe([302, 422])->and($car->images()->count())->toBe(5)
            ->and($car->fresh()->moderation_revision)->toBe(2)->and($car->fresh()->moderation_status)->toBe(ModerationStatus::Pending)
            ->and($offer->fresh()->invalidated_at)->toBeNull();
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
})->with([[4, 1], [3, 2]]);

test('MariaDB serializes deletions near the one-image minimum', function () {
    stage34EnsureImageLock();
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    $first = $car->images()->create(['filename' => 'images/'.str_repeat('A', 40).'.jpg']);
    $second = $car->images()->create(['filename' => 'images/'.str_repeat('B', 40).'.jpg']);
    try {
        $result = stage34Race($car->id, ['remove_image', $seller->id, $first->id], ['remove_image', $seller->id, $second->id]);
        sort($result);
        expect($result)->toBe([302, 422])->and($car->images()->count())->toBe(1)
            ->and($car->fresh()->moderation_revision)->toBe(2)->and($car->fresh()->moderation_status)->toBe(ModerationStatus::Pending);
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});

test('MariaDB approval cannot publish an older image revision', function (string $mutation) {
    stage34EnsureImageLock();
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Pending);
    $imageId = 0;
    if ($mutation === 'remove_image') {
        $imageId = $car->images()->create(['filename' => 'images/'.str_repeat('C', 40).'.jpg'])->id;
        $car->images()->create(['filename' => 'images/'.str_repeat('D', 40).'.jpg']);
    }
    try {
        [$review, $image] = stage34Race($car->id, ['approve', $admin->id, 0], [$mutation, $seller->id, $imageId]);
        expect($review)->toBeIn([302, 409])->and($image)->toBe(302)
            ->and($car->fresh()->moderation_status)->toBe(ModerationStatus::Pending)
            ->and($car->fresh()->moderation_revision)->toBe(2)->and($car->fresh()->reviewed_at)->toBeNull();
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
})->with(['add_image', 'remove_image']);

test('MariaDB serializes image addition against deletion without violating counts', function () {
    stage34EnsureImageLock();
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    $image = $car->images()->create(['filename' => 'images/'.str_repeat('E', 40).'.jpg']);
    $car->images()->create(['filename' => 'images/'.str_repeat('F', 40).'.jpg']);
    try {
        $result = stage34Race($car->id, ['add_image', $seller->id, 1], ['remove_image', $seller->id, $image->id]);
        expect($result)->toBe([302, 302])->and($car->images()->count())->toBe(2)
            ->and($car->fresh()->moderation_status)->toBe(ModerationStatus::Pending)->and($car->fresh()->moderation_revision)->toBe(3);
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});

test('MariaDB serializes image addition against completing a sale', function () {
    stage34EnsureImageLock();
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    $offer = $car->offers()->create(['bidder_id' => $buyer->id, 'amount' => 100]);
    try {
        [$image, $accept] = stage34Race($car->id, ['add_image', $seller->id, 1], ['accept', $seller->id, $offer->id]);
        $car->refresh();
        $offer->refresh();
        if ($image === 302) {
            expect($accept)->toBe(409)->and($car->sold_at)->toBeNull()->and($car->moderation_status)->toBe(ModerationStatus::Pending)
                ->and($offer->accepted_at)->toBeNull()->and($offer->invalidated_at)->toBeNull();
        } else {
            expect($image)->toBe(403)->and($accept)->toBe(302)->and($car->sold_at)->not->toBeNull()
                ->and($offer->accepted_at)->not->toBeNull()->and($car->images()->count())->toBe(0);
        }
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});

test('MariaDB serializes image addition against vehicle deletion', function () {
    stage34EnsureImageLock();
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    try {
        [$image, $delete] = stage34Race($car->id, ['add_image', $seller->id, 1], ['delete_car', $seller->id, 0]);
        expect($delete)->toBe(302)->and($image)->toBeIn([302, 403]);
        $car = Car::withTrashed()->findOrFail($car->id);
        expect($car->trashed())->toBeTrue()->and($car->images()->count())->toBe($image === 302 ? 1 : 0)
            ->and($car->moderation_revision)->toBe($image === 302 ? 3 : 2);
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});

test('MariaDB review racing deletion and restoration cannot reuse the old revision', function () {
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Pending);
    try {
        [$review, $delete] = stage34Race($car->id, ['approve', $admin->id, 0], ['delete_car', $seller->id, 0]);
        expect($review)->toBeIn([302, 409])->and($delete)->toBe(302);
        $car = Car::withTrashed()->findOrFail($car->id);
        expect($car->trashed())->toBeTrue()->and($car->moderation_revision)->toBe(2);
        Auth::setUser($seller);
        app(SellerCarController::class)->restore($car);
        $car->refresh();
        expect($car->moderation_status)->toBe(ModerationStatus::Pending)->and($car->moderation_revision)->toBe(3);
        $request = Request::create('/', 'PUT', ['revision' => 1]);
        $request->setUserResolver(fn () => $admin);
        expect(fn () => app(AdminCarModerationController::class)->approve($request, $car))
            ->toThrow(HttpException::class);
        expect($car->fresh()->moderation_status)->toBe(ModerationStatus::Pending);
    } finally {
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});

test('MariaDB concurrent deletion preserves a shared file until its final reference is removed', function () {
    stage34EnsureImageLock();
    [$seller, $buyer, $other, $admin, $car] = stage34RaceFixture(ModerationStatus::Approved);
    $path = 'images/'.str_repeat('S', 40).'.jpg';
    Storage::disk('public')->put($path, 'shared');
    $first = $car->images()->create(['filename' => $path]);
    $second = $car->images()->create(['filename' => $path]);
    $car->images()->create(['filename' => 'images/'.str_repeat('T', 40).'.jpg']);
    try {
        expect(stage34Race($car->id, ['remove_image', $seller->id, $first->id], ['remove_image', $seller->id, $second->id]))->toBe([302, 302]);
        expect($car->images()->count())->toBe(1)->and($car->fresh()->moderation_revision)->toBe(3);
        if (Storage::disk('public')->exists($path)) {
            expect(Storage::disk('public')->get($path))->toBe('shared');
        }
    } finally {
        Storage::disk('public')->delete($path);
        stage34CleanupFixture($car, [$seller, $buyer, $other, $admin]);
    }
});
