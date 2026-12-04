<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CarController;
use App\Http\Controllers\CarImageController;
use App\Http\Controllers\CarOfferController;
use App\Http\Controllers\IndexController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationSeenController;
use App\Http\Controllers\SellerCarAcceptOfferController;
use App\Http\Controllers\SellerCarController;
use App\Http\Controllers\SellerCarImageController;
use App\Http\Controllers\UserAccountController;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

Route::get('/', [IndexController::class, 'show'])->name('main');

Route::resource('car', CarController::class)->only(['index', 'show']);

Route::get('car-images/{image}', CarImageController::class)->whereNumber('image')->name('car.image.show');

Route::resource('user-account', UserAccountController::class)->only(['create', 'store'])->middlewareFor('store', 'throttle:registration');

Route::resource('car.offer', CarOfferController::class)
    ->middleware(['auth', 'verified', 'throttle:offer-submission'])
    ->only(['store']);

Route::resource('notification', NotificationController::class)
    ->middleware(['auth', 'verified'])
    ->only(['index']);

Route::put(
    'notification/{notification}/seen',
    NotificationSeenController::class
)->middleware('auth', 'verified')->name('notification.seen');

Route::get('/email/verify', function () {
    return inertia('Auth/VerifyEmail');
})->middleware('auth')->name('verification.notice');

Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
    $request->fulfill();

    return redirect('/');
})->middleware(['auth', 'signed'])->name('verification.verify');

Route::post('/email/verification-notification', function (Request $request) {
    if ($request->user()->hasVerifiedEmail()) {
        return redirect()->route('main');
    }

    try {
        $request->user()->sendEmailVerificationNotification();
    } catch (TransportExceptionInterface) {
        try {
            Log::warning('Verification email resend failed.', ['user_id' => $request->user()->id]);
        } catch (Throwable) {
            // Logging must not prevent retrying the verification email.
        }

        return back()->with('error', 'The verification email could not be sent. Please try again.');
    }

    return back()->with('success', 'Verification link sent!');
})->middleware(['auth', 'throttle:verification-resend'])->name('verification.send');

Route::get('login', [AuthController::class, 'create'])->middleware('guest')->name('login');
Route::post('login', [AuthController::class, 'store'])->name('login.store');
Route::delete('logout', [AuthController::class, 'destroy'])->name('logout');

Route::prefix('seller')
    ->name('seller.')
    ->middleware(['auth', 'verified'])
    ->group(function () {
        Route::name('car.restore')
            ->put(
                'car/{car}/restore',
                [SellerCarController::class, 'restore']
            )->withTrashed();
        Route::resource('car', SellerCarController::class)
            ->withTrashed(['show', 'edit', 'update', 'destroy']);
        Route::name('offer.accept')
            ->put(
                'offer/{offer}/accept',
                SellerCarAcceptOfferController::class
            );
        Route::resource('car.image', SellerCarImageController::class)->only(['create', 'store', 'destroy']);
    });
