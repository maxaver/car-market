<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class UserAccountController extends Controller
{
    public function create(): Response
    {
        return inertia('UserAccount/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = User::create($request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]));

        Auth::login($user);
        try {
            // A future Registered listener may also throw this exception or be skipped after a failure.
            event(new Registered($user));
        } catch (TransportExceptionInterface) {
            try {
                Log::warning('Registration verification email failed.', ['user_id' => $user->id]);
            } catch (Throwable) {
                // Logging must not prevent recovery from a mail failure.
            }

            return redirect()->route('verification.notice')
                ->with('error', 'Your account was created, but the verification email could not be sent. Please try again.');
        }

        return redirect()->route('verification.notice')
            ->with('success', 'Your account was created and a verification email was sent.');
    }
}
