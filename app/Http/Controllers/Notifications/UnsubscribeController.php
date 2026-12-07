<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Notifications\ActivityMailer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Signed link in every activity email: turns users.email_notifications off (no login needed). */
class UnsubscribeController extends Controller
{
    public function __invoke(Request $request, User $user): Response
    {
        if ($user->email_notifications ?? true) {
            $user->forceFill(['email_notifications' => false])->save();
        }

        if ($request->isMethod('post')) {
            return response('', 204);
        }

        app()->setLocale(ActivityMailer::locale($user));

        return response()->view('notifications.unsubscribed', ['user' => $user]);
    }
}
