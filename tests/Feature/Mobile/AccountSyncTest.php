<?php

require_once __DIR__.'/MobileTestHelpers.php';

beforeEach(function () {
    $this->user = mobileUser();
    $this->token = mobileToken($this->user);
    $this->route = mobileRoute();
    $this->other = mobileRoute();
    $this->draftRoute = mobileRoute(['status' => 'draft']);
});

it('round-trips favorites, keeping only published routes', function () {
    $this->getJson(MOBILE_BASE.'/favorites', mobileHeaders($this->token))->assertOk()->assertExactJson(['ids' => []]);

    $this->postJson(MOBILE_BASE.'/favorites', ['ids' => [$this->other->id, (string) $this->route->id, $this->draftRoute->id, 0, 999999, $this->other->id]], mobileHeaders($this->token))
        ->assertOk()->assertExactJson(['ids' => [$this->other->id, $this->route->id]]);

    $get = $this->getJson(MOBILE_BASE.'/favorites', mobileHeaders($this->token));
    expect($get->json('ids'))->toBe([$this->other->id, $this->route->id]);

    $this->postJson(MOBILE_BASE.'/favorites', ['ids' => []], mobileHeaders($this->token))->assertExactJson(['ids' => []]);
    mobileError($this->getJson(MOBILE_BASE.'/favorites', mobileHeaders()), 401, 'altaroam_auth_required');
});

it('round-trips completed routes with POST and DELETE JSON bodies', function () {
    $post = $this->postJson(MOBILE_BASE.'/me/completed', ['route_id' => $this->route->id, 'completed_at' => '2026-11-20', 'duration' => '4:30', 'note' => "Καλή\nμέρα"], mobileHeaders($this->token));
    $post->assertOk();
    expect($post->json('items'))->toHaveCount(1)
        ->and(array_keys($post->json('items.0')))->toBe(['routeId', 'completedAt', 'duration', 'note', 'savedAt'])
        ->and($post->json('items.0.routeId'))->toBe($this->route->id)
        ->and($post->json('items.0.note'))->toBe("Καλή\nμέρα");

    $this->postJson(MOBILE_BASE.'/me/completed', ['route_id' => $this->other->id], mobileHeaders($this->token))->assertOk()->assertJsonCount(2, 'items');
    // updating keeps the original position
    $this->postJson(MOBILE_BASE.'/me/completed', ['route_id' => $this->route->id, 'duration' => '5:00'], mobileHeaders($this->token))
        ->assertJsonPath('items.0.routeId', $this->route->id)->assertJsonPath('items.0.duration', '5:00');

    $delete = $this->deleteJson(MOBILE_BASE.'/me/completed', ['route_id' => $this->route->id], mobileHeaders($this->token));
    $delete->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.routeId', $this->other->id);

    mobileError($this->deleteJson(MOBILE_BASE.'/me/completed', ['route_id' => $this->draftRoute->id], mobileHeaders($this->token)), 404, 'altaroam_route_not_found');
});

it('round-trips notes as an object keyed by route id, [] when empty', function () {
    $this->getJson(MOBILE_BASE.'/me/state', mobileHeaders($this->token))->assertOk();
    expect($this->getJson(MOBILE_BASE.'/me/state', mobileHeaders($this->token))->getContent())->toContain('"notes":[]');

    $post = $this->postJson(MOBILE_BASE.'/me/notes', ['route_id' => $this->route->id, 'note' => 'Πάρε νερό'], mobileHeaders($this->token));
    $post->assertOk()->assertJsonPath('notes.'.$this->route->id.'.note', 'Πάρε νερό');
    expect($post->getContent())->toContain('"notes":{"'.$this->route->id.'":{"note":');
    expect(array_keys($post->json('notes.'.$this->route->id)))->toBe(['note', 'updatedAt']);

    mobileError($this->postJson(MOBILE_BASE.'/me/notes', ['route_id' => $this->route->id, 'note' => str_repeat('α', 3001)], mobileHeaders($this->token)), 400, 'altaroam_note_too_long');

    $delete = $this->deleteJson(MOBILE_BASE.'/me/notes', ['route_id' => $this->route->id], mobileHeaders($this->token));
    expect($delete->getContent())->toBe('{"notes":[]}');
});

it('stores the route draft with PUT and clears it with DELETE', function () {
    $draft = ['version' => 2, 'updatedAt' => '2020-01-01T00:00:00Z', 'step' => 9, 'data' => [
        'title' => 'Νέα <b>διαδρομή</b>', 'Location' => 'Πήλιο', 'nested' => ['x' => 1], 'distance' => 12.5, 'gpx' => null,
    ]];

    $put = $this->putJson(MOBILE_BASE.'/me/draft', $draft, mobileHeaders($this->token));
    $put->assertOk();
    expect(array_keys($put->json('draft')))->toBe(['version', 'step', 'data', 'updatedAt'])
        ->and($put->json('draft.step'))->toBe(6)
        ->and($put->json('draft.data'))->toBe(['title' => 'Νέα διαδρομή', 'location' => 'Πήλιο', 'distance' => '12.5'])
        ->and($put->json('draft.updatedAt'))->not->toBe('2020-01-01T00:00:00Z');

    $state = $this->getJson(MOBILE_BASE.'/me/state', mobileHeaders($this->token));
    expect(array_keys($state->json()))->toBe(['completed', 'notes', 'draft', 'server_time'])
        ->and($state->json('draft'))->toBe($put->json('draft'));

    mobileError($this->putJson(MOBILE_BASE.'/me/draft', ['data' => 'nope'], mobileHeaders($this->token)), 400, 'altaroam_draft_invalid');

    $this->deleteJson(MOBILE_BASE.'/me/draft', [], mobileHeaders($this->token))->assertOk()->assertExactJson(['draft' => null]);
    $this->getJson(MOBILE_BASE.'/me/state', mobileHeaders($this->token))->assertJsonPath('draft', null);
});
