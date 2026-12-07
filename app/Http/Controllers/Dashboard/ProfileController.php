<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Support\Dashboard\ProfileForm;
use App\Support\Dashboard\Uploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/** Contributor Hub "Edit Profile" (legacy section=edit-profile). */
class ProfileController extends Controller
{
    public const NETWORKS = ProfileForm::NETWORKS;

    public function edit(Request $request): View
    {
        $user = $request->user()->load(['avatar', 'socialLinks']);

        return view('dashboard.profile.edit', [
            'user' => $user,
            'socials' => $user->socialLinks->pluck('url', 'network')->all(),
            'networks' => self::NETWORKS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $rules = ProfileForm::rules() + [
            'avatar' => Uploads::imageRules(),
            'remove_avatar' => ['nullable', 'boolean'],
        ];
        foreach (self::NETWORKS as $network) {
            $rules["social.{$network}"] = ProfileForm::socialRules();
        }
        $data = $request->validate($rules);

        if ($request->boolean('remove_avatar')) {
            $user->avatar_media_id = null;
        }
        if ($file = $request->file('avatar')) {
            ProfileForm::setAvatar($user, $file);
        }

        // The form sends every field: missing ones are cleared, as before
        $fields = Arr::only($data, ['display_name', 'locale']);
        foreach (['first_name', 'last_name', 'bio', 'public_email'] as $key) {
            $fields[$key] = $data[$key] ?? null;
        }
        if ($request->has('email_notifications')) {
            $fields['email_notifications'] = $request->boolean('email_notifications');
        }
        $fields['socials'] = collect(self::NETWORKS)->mapWithKeys(fn ($n) => [$n => $data['social'][$n] ?? ''])->all();
        ProfileForm::apply($user, $fields);

        app()->setLocale($user->locale);

        return redirect()->route('dashboard.profile.edit')->with('status', __('dashboard.messages.profile_updated'));
    }
}
