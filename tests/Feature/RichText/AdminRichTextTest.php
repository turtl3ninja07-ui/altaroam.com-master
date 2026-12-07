<?php

use App\Models\Action;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\Page;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('uploads');
    $this->actingAs(User::factory()->create(['role' => 'editor']));
});

const XSS = '<p onclick="alert(1)" style="color:red">Καθαρό <strong>κείμενο</strong> <a href="javascript:alert(1)">κακό</a> <a href="https://altaroam.com" target="_blank">καλό</a></p><script>alert(1)</script><img src=x onerror=alert(1)><iframe src="https://evil.test"></iframe>';

const CLEAN = '<p>Καθαρό <strong>κείμενο</strong> κακό <a href="https://altaroam.com" target="_blank" rel="noopener">καλό</a></p>';

it('renders the rich-text editor over html fields, including the English tab', function () {
    $action = Action::create(['title' => 'Δράση', 'slug' => 'drasi', 'status' => 'published', 'type' => 'report']);

    $html = $this->get(route('admin.actions.edit', $action->id))->assertOk()->getContent();

    expect(substr_count($html, 'x-data="richText"'))->toBe(6) // intro, learnings, takeaway × EL + EN
        ->and($html)->toContain('name="intro"')->toContain('name="tr[en][intro]"')
        ->toContain(__('richtext.bold'))->toContain('role="toolbar"');
});

it('does not put the editor on plain-text or raw-source fields', function () {
    $route = Route::create(['title' => 'Μονοπάτι', 'slug' => 'monopati', 'status' => 'draft']);
    expect($this->get(route('admin.routes.edit', $route->id))->assertOk()->getContent())
        ->toContain('name="description"')->not->toContain('x-data="richText"');

    $page = Page::create(['title' => 'Home 3', 'slug' => 'home3', 'locale' => 'el', 'status' => 'draft', 'body' => '<div class="elementor">x</div>']);
    expect($this->get(route('admin.pages.edit', $page->id))->assertOk()->getContent())->not->toContain('x-data="richText"');
});

it('stores sanitized HTML for action fields and their English translation', function () {
    $this->post(route('admin.actions.store'), [
        'title' => 'Καθαρισμός μονοπατιού', 'status' => 'published', 'type' => 'report',
        'intro' => XSS, 'learnings' => "Γραμμή 1\nΓραμμή 2", 'takeaway' => '<p></p>',
        'tr' => ['en' => ['title' => 'Trail clean-up', 'intro' => '<p style="x">English <em>intro</em></p><script>bad()</script>']],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $action = Action::firstOrFail();
    expect($action->intro)->toBe(CLEAN)
        ->and($action->learnings)->toBe("Γραμμή 1\nΓραμμή 2")
        ->and($action->takeaway)->toBeNull()
        ->and($action->translationFor('en', 'intro'))->toBe('<p>English <em>intro</em></p>');

    $this->get(lroute('actions.show', $action))->assertOk()
        ->assertSee('<strong>κείμενο</strong>', false)->assertSee('rel="noopener"', false)
        ->assertSee('Γραμμή 1<br />', false)->assertDontSee('alert(1)', false);
});

it('stores sanitized HTML for guide sections (EL + EN) and the guide still renders', function () {
    $guide = Guide::create(['title' => 'Οδηγός', 'slug' => 'odigos', 'status' => 'published']);

    $this->put(route('admin.guides.update', $guide->id), [
        'title' => 'Οδηγός', 'slug' => 'odigos', 'status' => 'published', 'sections_present' => 1,
        'sections' => [[
            'title' => 'Ενότητα', 'content' => XSS, 'box_type' => 'tip', 'box_content' => '<p>Tip <b onmouseover="x">!</b></p><svg onload=alert(1)></svg>',
            'en' => ['title' => 'Section', 'content' => '<ul><li>One<ul><li>Nested</li></ul></li></ul><script>x</script>', 'box_content' => ''],
        ]],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $section = $guide->sections()->firstOrFail();
    expect($section->content)->toBe(CLEAN)
        ->and($section->box_content)->toBe('<p>Tip <b>!</b></p>')
        ->and($section->translationFor('en', 'content'))->toBe('<ul><li>One<ul><li>Nested</li></ul></li></ul>')
        ->and($section->translationFor('en', 'title'))->toBe('Section');

    $this->get(lroute('guides.show', $guide))->assertOk()->assertSee('<strong>κείμενο</strong>', false)->assertDontSee('alert(1)', false);
    $this->get(route('admin.guides.edit', $guide->id))->assertOk()->assertSee('x-data="richText"', false);
});

it('stores sanitized HTML for refuge and organization bodies', function () {
    $this->post(route('admin.refuges.store'), ['title' => 'Καταφύγιο', 'status' => 'published', 'body' => XSS])
        ->assertSessionHasNoErrors()->assertRedirect();
    $refuge = Refuge::firstOrFail();
    expect($refuge->body)->toBe(CLEAN);
    $this->get(lroute('refuges.show', $refuge))->assertOk()->assertSee('<strong>κείμενο</strong>', false)->assertDontSee('alert(1)', false);

    $this->post(route('admin.organizations.store'), [
        'title' => 'Φορέας', 'dashboard_status' => 'published', 'body' => XSS, 'mission' => '<p>Αποστολή <em>μας</em></p><script>x</script>',
        'volunteer_text' => '<p onclick="x">Έλα μαζί μας</p>',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $org = Organization::firstOrFail();
    expect($org->body)->toBe(CLEAN)
        ->and($org->mission)->toBe('<p>Αποστολή <em>μας</em></p>')
        ->and($org->volunteer_text)->toBe('<p>Έλα μαζί μας</p>');
    $org->forceFill(['show_about' => true])->save();
    $this->get(lroute('ecosystem.show', $org))->assertOk()->assertSee('<strong>κείμενο</strong>', false)->assertDontSee('alert(1)', false);
});

it('sanitizes legal page bodies but keeps other page bodies as raw source', function () {
    $terms = Page::create(['title' => 'Όροι', 'slug' => 'terms', 'locale' => 'el', 'status' => 'published']);
    $this->put(route('admin.pages.update', $terms->id), ['title' => 'Όροι', 'slug' => 'terms', 'locale' => 'el', 'status' => 'published', 'body' => '<h2>Όροι χρήσης</h2>'.XSS])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($terms->fresh()->body)->toBe('<h2>Όροι χρήσης</h2>'.CLEAN);
    $this->get(route('admin.pages.edit', $terms->id))->assertOk()->assertSee('x-data="richText"', false);
    $this->get(lroute('terms'))->assertOk()->assertSee('<h2>Όροι χρήσης</h2>', false)->assertDontSee('alert(1)', false);

    $raw = '<div class="elementor"><section data-x="1">Builder</section></div>';
    $home3 = Page::create(['title' => 'Home 3', 'slug' => 'home3', 'locale' => 'el', 'status' => 'draft']);
    $this->put(route('admin.pages.update', $home3->id), ['title' => 'Home 3', 'slug' => 'home3', 'locale' => 'el', 'status' => 'draft', 'body' => $raw])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($home3->fresh()->body)->toBe($raw);
});

it('leaves the plain-text route description untouched', function () {
    $route = Route::create(['title' => 'Μονοπάτι', 'slug' => 'monopati', 'status' => 'draft']);
    $this->put(route('admin.routes.update', $route->id), [
        'title' => 'Μονοπάτι', 'slug' => 'monopati', 'status' => 'draft', 'source' => 'community', 'trail_status' => 'open',
        'trail_condition' => 'good', 'trail_marking' => 'good', 'format' => 'single', 'description' => "Πρώτη γραμμή\nΔεύτερη < 3 km",
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($route->fresh()->description)->toBe("Πρώτη γραμμή\nΔεύτερη < 3 km");
});
