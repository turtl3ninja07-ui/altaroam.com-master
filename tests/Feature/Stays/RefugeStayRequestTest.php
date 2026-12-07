<?php

use App\Mail\Notices\StayRequested;
use App\Mail\Notices\StayRequestReceived;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Refuge;
use App\Models\RefugeAvailability;
use App\Models\RefugeRequest;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    config(['altaroam.contact_email' => 'team@altaroam.test']);

    $this->refuge = Refuge::create([
        'title' => 'Καταφύγιο Τζέκη', 'slug' => 'katafygio-tzeki', 'status' => 'published',
        'contact_email' => 'tzeki@example.com',
    ]);
});

function stayPayload(array $overrides = []): array
{
    return array_merge([
        'arrival_date' => now()->addDays(10)->toDateString(),
        'nights' => 2,
        'people' => 3,
        'name' => 'Μαρία Π.',
        'email' => 'maria@example.com',
        'phone' => '+30 690 000 0000',
        'message' => 'Φτάνουμε απόγευμα.',
        'consent' => '1',
    ], $overrides);
}

it('shows the stay request form with the disclaimer on the refuge page', function () {
    $this->get('/katafygia/katafygio-tzeki')
        ->assertOk()
        ->assertSee('id="stay-request"', false)
        ->assertSee('Αίτημα διαμονής')
        ->assertSee('Αίτημα, όχι κράτηση.')
        ->assertSee(route('refuges.stay-request', 'katafygio-tzeki'), false);

    $this->get('/en/refuges/katafygio-tzeki')
        ->assertOk()
        ->assertSee('Request a stay')
        ->assertSee('A request, not a booking.')
        ->assertSee(route('en.refuges.stay-request', 'katafygio-tzeki'), false);
});

it('hides the form when the refuge does not accept requests', function () {
    $this->refuge->update(['accepts_requests' => false]);

    $this->get('/katafygia/katafygio-tzeki')->assertOk()->assertDontSee('id="stay-request"', false);
    $this->post('/katafygia/katafygio-tzeki/stay-request', stayPayload())->assertNotFound();
});

it('stores a request and emails the refuge and the requester', function () {
    $this->post('/katafygia/katafygio-tzeki/stay-request', stayPayload())
        ->assertRedirect(route('refuges.show', 'katafygio-tzeki').'#stay-request')
        ->assertSessionHas('stay', 'sent');

    $stay = RefugeRequest::sole();
    expect($stay->refuge_id)->toBe($this->refuge->id)
        ->and($stay->nights)->toBe(2)
        ->and($stay->people)->toBe(3)
        ->and($stay->status)->toBe('new')
        ->and($stay->notified_email)->toBe('tzeki@example.com')
        ->and($stay->locale)->toBe('el');

    Mail::assertQueued(StayRequested::class, fn ($m) => $m->hasTo('tzeki@example.com') && $m->hasReplyTo('maria@example.com'));
    Mail::assertQueued(StayRequestReceived::class, fn ($m) => $m->hasTo('maria@example.com') && $m->locale === 'el');
});

it('routes the request to the manager user, then to CONTACT_EMAIL', function () {
    $manager = User::factory()->create(['email' => 'manager@example.com', 'locale' => 'en']);
    $this->refuge->update(['contact_email' => null, 'manager_user_id' => $manager->id]);

    $this->post('/katafygia/katafygio-tzeki/stay-request', stayPayload())->assertSessionHas('stay', 'sent');
    Mail::assertQueued(StayRequested::class, fn ($m) => $m->hasTo('manager@example.com') && $m->locale === 'en');

    $this->refuge->update(['manager_user_id' => null]);
    $this->post('/katafygia/katafygio-tzeki/stay-request', stayPayload(['email' => 'nikos@example.com']));
    Mail::assertQueued(StayRequested::class, fn ($m) => $m->hasTo('team@altaroam.test'));
    expect(RefugeRequest::latest('id')->first()->notified_email)->toBe('team@altaroam.test');
});

it('validates dates, consent and keeps errors in the stay bag', function () {
    $this->post('/katafygia/katafygio-tzeki/stay-request', stayPayload([
        'arrival_date' => now()->subDay()->toDateString(), 'nights' => 0, 'consent' => null,
    ]))->assertSessionHasErrorsIn('stay', ['arrival_date', 'nights', 'consent']);

    expect(RefugeRequest::count())->toBe(0);
    Mail::assertNothingQueued();
});

it('silently drops honeypot submissions', function () {
    $this->post('/katafygia/katafygio-tzeki/stay-request', stayPayload(['website' => 'http://spam.test']))
        ->assertSessionHas('stay', 'sent');

    expect(RefugeRequest::count())->toBe(0);
    Mail::assertNothingQueued();
});

it('throttles stay requests', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/katafygia/katafygio-tzeki/stay-request', stayPayload(['email' => "p{$i}@example.com"]))->assertRedirect();
    }
    $this->post('/katafygia/katafygio-tzeki/stay-request', stayPayload(['email' => 'p6@example.com']))->assertStatus(429);
});

it('renders English validation for /en submissions', function () {
    $this->post('/en/refuges/katafygio-tzeki/stay-request', stayPayload(['email' => 'not-an-email']))
        ->assertRedirect(route('en.refuges.show', 'katafygio-tzeki').'#stay-request')
        ->assertSessionHasErrorsIn('stay', ['email']);
});

it('shows the availability calendar ranges on the refuge page', function () {
    RefugeAvailability::create(['refuge_id' => $this->refuge->id, 'starts_on' => now()->addDays(3)->toDateString(), 'ends_on' => now()->addDays(6)->toDateString(), 'status' => 'full', 'note' => 'Σχολική εκδρομή']);

    $this->get('/katafygia/katafygio-tzeki')
        ->assertOk()
        ->assertSee('ar-stay-calendar', false)
        ->assertSee('Πλήρες')
        ->assertSee('Σχολική εκδρομή');
});

it('lets the assigned manager see requests, mark them answered and edit the calendar', function () {
    $manager = User::factory()->create();
    $this->refuge->update(['manager_user_id' => $manager->id]);
    $stay = RefugeRequest::create(stayPayload() + ['refuge_id' => $this->refuge->id, 'locale' => 'el', 'status' => 'new']);

    $this->actingAs($manager)->get('/dashboard/refuges')->assertOk()->assertSee('Καταφύγιο Τζέκη')->assertSee('1 νέο αίτημα');
    $this->actingAs($manager)->get("/dashboard/refuges/{$this->refuge->id}")->assertOk()->assertSee('Μαρία Π.')->assertSee('maria@example.com');

    $this->actingAs($manager)->patch("/dashboard/refuges/{$this->refuge->id}/requests/{$stay->id}", ['status' => 'answered'])->assertRedirect();
    expect($stay->fresh())->status->toBe('answered')->answered_by->toBe($manager->id);

    $this->actingAs($manager)->post("/dashboard/refuges/{$this->refuge->id}/availability", [
        'starts_on' => now()->addDays(1)->toDateString(), 'ends_on' => now()->addDays(4)->toDateString(), 'status' => 'closed', 'note' => 'Συντήρηση',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $range = RefugeAvailability::sole();
    expect($range->status)->toBe('closed');

    $this->actingAs($manager)->delete("/dashboard/refuges/{$this->refuge->id}/availability/{$range->id}")->assertRedirect();
    expect(RefugeAvailability::count())->toBe(0);
});

it('gives managers of the assigned organisation access, and nobody else', function () {
    $org = Organization::create(['title' => 'ΣΕΟ', 'slug' => 'seo', 'status' => 'published']);
    $this->refuge->update(['manager_organization_id' => $org->id]);
    $orgAdmin = User::factory()->create();
    OrganizationMember::create(['organization_id' => $org->id, 'user_id' => $orgAdmin->id, 'role' => 'admin', 'status' => 'approved', 'joined_at' => now()]);
    $stranger = User::factory()->create();

    $this->actingAs($orgAdmin)->get("/dashboard/refuges/{$this->refuge->id}")->assertOk();
    $this->actingAs($stranger)->get("/dashboard/refuges/{$this->refuge->id}")->assertForbidden();
    $this->actingAs($stranger)->get('/dashboard/refuges')->assertOk()->assertDontSee('Καταφύγιο Τζέκη');
    $this->actingAs($stranger)->post("/dashboard/refuges/{$this->refuge->id}/availability", ['starts_on' => now()->toDateString(), 'ends_on' => now()->toDateString(), 'status' => 'open'])->assertForbidden();
});

it('lists and moderates stay requests in admin and edits refuge routing fields', function () {
    $admin = User::factory()->role('admin')->create();
    $stay = RefugeRequest::create(stayPayload() + ['refuge_id' => $this->refuge->id, 'locale' => 'el', 'status' => 'new']);

    $this->actingAs($admin)->get('/admin/refuge-requests')->assertOk()->assertSee('Μαρία Π.')->assertSee('Καταφύγιο Τζέκη');
    $this->actingAs($admin)->get("/admin/refuge-requests/{$stay->id}")->assertOk()->assertSee('Φτάνουμε απόγευμα.');
    $this->actingAs($admin)->post("/admin/refuge-requests/{$stay->id}/action/answered")->assertRedirect();
    expect($stay->fresh()->status)->toBe('answered');

    $this->actingAs($admin)->get("/admin/refuges/{$this->refuge->id}")->assertOk()->assertSee('Email αιτημάτων')->assertSee('Υπεύθυνος χρήστης');
    $manager = User::factory()->create();
    $this->actingAs($admin)->put("/admin/refuges/{$this->refuge->id}", [
        'title' => 'Καταφύγιο Τζέκη', 'slug' => 'katafygio-tzeki', 'status' => 'published',
        'contact_email' => 'new@example.com', 'manager_user_id' => $manager->id, 'accepts_requests' => '1',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->refuge->fresh())->contact_email->toBe('new@example.com')->manager_user_id->toBe($manager->id);
});
