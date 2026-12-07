<?php

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');
    $this->org = Organization::create(['title' => 'Καλλιστώ', 'slug' => 'callisto', 'status' => 'published', 'dashboard_status' => 'published', 'show_about' => true]);
    $this->owner = User::forceCreate([
        'username' => 'rtowner', 'slug' => 'rtowner', 'email' => 'rtowner@example.com',
        'password' => 'secret-password', 'display_name' => 'Owner', 'role' => 'member',
    ]);
    OrganizationMember::create(['organization_id' => $this->org->id, 'user_id' => $this->owner->id, 'role' => 'owner', 'status' => 'approved', 'joined_at' => now()]);
});

it('renders the dark rich-text editor for the profile HTML fields (EL + EN)', function () {
    $html = $this->actingAs($this->owner)->get(route('ecosystem.dashboard.edit', $this->org->id))->assertOk()->getContent();

    // body, mission, vision in Greek and English; volunteer_text stays a plain textarea (rendered as text)
    expect(substr_count($html, 'x-data="richText"'))->toBe(6)
        ->and($html)->toContain('rt--dashboard')->toContain('name="en[body]"')->toContain(__('richtext.link_new_tab'))
        ->and(preg_match('/x-data="richText"[^<]*>\s*<div[^>]*role="toolbar"/s', $html))->toBe(1);
    $volunteer = strpos($html, 'name="volunteer_text"');
    expect($volunteer)->not->toBeFalse()
        ->and(substr($html, $volunteer - 400, 400))->not->toContain('role="dialog"'); // no editor wrapper right before it
});

it('stores sanitized HTML from the dashboard and the public profile renders it', function () {
    $this->actingAs($this->owner)->put(route('ecosystem.dashboard.update', $this->org->id), [
        'title' => 'Καλλιστώ', 'slug' => 'callisto', 'action' => 'save', 'show' => ['about' => 1], 'gallery_present' => 1,
        'body' => '<h2 class="x">Ποιοι είμαστε</h2><p style="color:red" onclick="x">Προστασία <em>άγριας</em> ζωής <a href="https://callisto.gr" target="_blank">site</a> <a href="javascript:alert(1)">x</a></p><script>alert(1)</script><iframe src="//evil"></iframe>',
        'mission' => '<p>Αποστολή</p><img src=x onerror=alert(1)>',
        'vision' => '<ul><li>Α<ul><li>Β</li></ul></li></ul>',
        'en' => ['title' => 'Callisto', 'body' => '<p data-x="1">About <strong>us</strong></p><style>p{}</style>', 'mission' => '<p></p>'],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $org = $this->org->fresh();
    expect($org->body)->toBe('<h2>Ποιοι είμαστε</h2><p>Προστασία <em>άγριας</em> ζωής <a href="https://callisto.gr" target="_blank" rel="noopener">site</a> x</p>')
        ->and($org->mission)->toBe('<p>Αποστολή</p>')
        ->and($org->vision)->toBe('<ul><li>Α<ul><li>Β</li></ul></li></ul>')
        ->and($org->translationFor('en', 'body'))->toBe('<p>About <strong>us</strong></p>')
        ->and($org->translationFor('en', 'mission'))->toBeNull();

    $this->get(lroute('ecosystem.show', $org))->assertOk()
        ->assertSee('<h2>Ποιοι είμαστε</h2>', false)->assertSee('rel="noopener"', false)->assertDontSee('alert(1)', false);
    $this->get(route('en.ecosystem.show', $org))->assertOk()->assertSee('About <strong>us</strong>', false);
});
