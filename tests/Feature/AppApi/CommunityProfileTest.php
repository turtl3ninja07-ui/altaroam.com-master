<?php

use App\Models\HikeLog;
use App\Models\Media;
use App\Models\User;
use App\Models\UserSocialLink;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/CommunityHelpers.php';

beforeEach(function () {
    Storage::fake('uploads');
});

it('updates only the profile fields that are sent', function () {
    [$user, $token] = appUser(['display_name' => 'Old', 'bio' => 'Keep me', 'locale' => 'el']);
    UserSocialLink::create(['user_id' => $user->id, 'network' => 'strava', 'url' => 'https://strava.com/old']);

    $this->withToken($token)->patchJson(APP_API.'/me', [
        'display_name' => '<b>Μαρία</b> ',
        'first_name' => 'Μαρία',
        'locale' => 'en',
        'email_notifications' => false,
        'socials' => ['instagram' => 'https://instagram.com/maria', 'strava' => ''],
    ])->assertOk()
        ->assertJsonPath('data.display_name', 'Μαρία')
        ->assertJsonPath('data.first_name', 'Μαρία')
        ->assertJsonPath('data.bio', 'Keep me')
        ->assertJsonPath('data.locale', 'en')
        ->assertJsonPath('data.email_notifications', false)
        ->assertJsonPath('data.socials.instagram', 'https://instagram.com/maria')
        ->assertJsonMissingPath('data.socials.strava');

    expect($user->fresh()->email_notifications)->toBeFalsy();
});

it('validates the profile update', function () {
    $this->patchJson(APP_API.'/me', ['bio' => 'x'])->assertUnauthorized();
    [, $token] = appUser();

    $this->withToken($token)->patchJson(APP_API.'/me', [
        'display_name' => '', 'public_email' => 'nope', 'locale' => 'de', 'socials' => ['myspace' => 'https://x.test', 'facebook' => 'javascript:alert(1)'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['display_name', 'public_email', 'locale', 'socials', 'socials.facebook']);
});

it('uploads and removes the profile photo', function () {
    [$user, $token] = appUser();

    $url = $this->withToken($token)->post(APP_API.'/me/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 300, 300)], ['Accept' => 'application/json'])
        ->assertOk()->json('data.avatar_url');

    $media = Media::findOrFail($user->fresh()->avatar_media_id);
    Storage::disk('uploads')->assertExists($media->path);
    expect($url)->toContain($media->path);

    $this->withToken($token)->post(APP_API.'/me/avatar', ['avatar' => UploadedFile::fake()->create('me.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('avatar');

    $this->withToken($token)->deleteJson(APP_API.'/me/avatar')->assertOk()->assertJsonPath('data.avatar_url', fn ($u) => str_contains($u, 'gravatar'));
    expect($user->fresh()->avatar_media_id)->toBeNull();
});

it('changes the password and can sign out the other devices', function () {
    $user = User::factory()->create(['password' => 'secret-123']);
    $token = $user->createToken('phone')->plainTextToken;
    $user->createToken('tablet');

    $this->withToken($token)->putJson(APP_API.'/me/password', ['current_password' => 'wrong', 'password' => 'new-secret-1'])
        ->assertUnprocessable()->assertJsonValidationErrors('current_password');
    $this->withToken($token)->putJson(APP_API.'/me/password', ['current_password' => 'secret-123', 'password' => 'short'])
        ->assertUnprocessable()->assertJsonValidationErrors('password');

    $this->withToken($token)->putJson(APP_API.'/me/password', ['current_password' => 'secret-123', 'password' => 'new-secret-1', 'revoke_other_tokens' => true])
        ->assertOk()->assertJsonStructure(['message']);

    expect($user->fresh()->checkPassword('new-secret-1'))->toBeTrue()
        ->and($user->tokens()->pluck('name')->all())->toBe(['phone']);
});

it('shows a public profile with passport stats and published routes', function () {
    $author = User::factory()->create(['username' => 'nikos', 'slug' => 'nikos-p', 'display_name' => 'Νίκος', 'public_email' => 'n@example.com']);
    UserSocialLink::create(['user_id' => $author->id, 'network' => 'instagram', 'url' => 'https://instagram.com/nikos']);
    $route = communityRoute(['user_id' => $author->id, 'title' => 'Βίκος']);
    communityRoute(['user_id' => $author->id, 'status' => 'draft', 'title' => 'Κρυφή']);
    HikeLog::create(['user_id' => $author->id, 'route_id' => $route->id, 'hiked_on' => '2026-10-01', 'is_public' => true, 'moderation_status' => 'published']);

    $this->getJson(APP_API.'/users/nikos?lang=en')->assertOk()
        ->assertJsonPath('data.username', 'nikos')
        ->assertJsonMissingPath('data.email')
        ->assertJsonPath('passport.routes', 1)
        ->assertJsonPath('passport.km', 13)
        ->assertJsonPath('passport.hikes.count', 1)
        ->assertJsonPath('passport.level', 'New Explorer')
        ->assertJsonPath('socials.instagram', 'https://instagram.com/nikos')
        ->assertJsonPath('public_email', 'n@example.com')
        ->assertJsonCount(1, 'routes')
        ->assertJsonPath('routes.0.id', $route->id)
        ->assertJsonPath('routes.0.title', 'Βίκος')
        ->assertJsonPath('routes.0.distance_km', 12.5);

    // The website slug works too; unknown users are 404
    $this->getJson(APP_API.'/users/nikos-p')->assertOk()->assertJsonPath('data.id', $author->id);
    $this->getJson(APP_API.'/users/nobody')->assertNotFound();
});
