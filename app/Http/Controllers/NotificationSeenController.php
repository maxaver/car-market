<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;

class NotificationSeenController extends Controller
{
    public function __invoke(DatabaseNotification $notification): RedirectResponse
    {
        abort_unless(
            $notification->notifiable_id === Auth::id()
                && $notification->notifiable_type === User::class,
            403
        );

        $notification->markAsRead();

        return redirect()->back()
            ->with('success', 'Notification marked as read');
    }
}
