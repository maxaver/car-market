<?php

namespace App\Http\Controllers;

use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Http\RedirectResponse;

class NotificationSeenController extends Controller
{
    public function __invoke(DatabaseNotification $notification): RedirectResponse
    {
        $notification->markAsRead();

        return redirect()->back()
            ->with('success', 'Notification marked as read');
    }
}
