<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Community\Passport;
use Illuminate\View\View;

/** Explorer Passport: public contributor profile at /author/{slug} (core community/077). */
class PassportController extends Controller
{
    public function __invoke(User $user): View
    {
        $user->load(['avatar', 'socialLinks']);

        return view('passport.show', [
            'user' => $user,
            'passport' => Passport::build($user),
        ]);
    }
}
