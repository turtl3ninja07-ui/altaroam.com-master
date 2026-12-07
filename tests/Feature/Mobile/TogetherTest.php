<?php

require_once __DIR__.'/MobileTestHelpers.php';

use App\Models\EmergencyCard;
use App\Models\OutingMember;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->route = mobileRoute(['title' => "Ο Γκόλας - Τσούκα's"]);
    $this->creator = mobileUser(['display_name' => 'Creator']);
    $this->hiker = mobileUser(['display_name' => 'Hiker']);
    $this->creatorToken = mobileToken($this->creator);
    $this->hikerToken = mobileToken($this->hiker);
});

function createOuting($test, array $overrides = []): array
{
    return $test->postJson(MOBILE_BASE.'/routes/'.$test->route->id.'/outings', $overrides + [
        'route_id' => $test->route->id,
        'date' => now()->addDays(3)->format('Y-m-d'),
        'time' => '08:30',
        'meeting_point' => 'Πλατεία',
        'slots' => 1,
        'pace' => 'normal',
        'note' => 'Φέρτε νερό',
    ], mobileHeaders($test->creatorToken))->assertStatus(201)->json();
}

it('runs the outing flow: create, interest, accept, messages, leave', function () {
    $outing = createOuting($this);
    expect(array_keys($outing))->toBe(['id', 'route_id', 'route_title', 'creator', 'date', 'time', 'meeting_point', 'slots', 'available_slots',
        'pace', 'note', 'status', 'planned_return', 'is_creator', 'membership', 'interest_status', 'pending_count', 'created_at', 'updated_at', 'participants'])
        ->and($outing['route_title'])->toBe('Ο Γκόλας &#8211; Τσούκα&#8217;s')
        ->and($outing['time'])->toBe('08:30')
        ->and($outing['status'])->toBe('open')
        ->and($outing['is_creator'])->toBeTrue()
        ->and($outing['membership'])->toBe('creator')
        ->and($outing['pending_count'])->toBe(0)
        ->and($outing['planned_return'])->toBeNull()
        ->and($outing['created_at'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/')
        ->and(array_keys($outing['creator']))->toBe(['id', 'name', 'avatar', 'account_age_days', 'completed_routes', 'verified'])
        ->and($outing['participants'])->toHaveCount(1);

    $id = $outing['id'];
    // public listing (anonymous), without participants
    $list = $this->getJson(MOBILE_BASE.'/routes/'.$this->route->id.'/outings?_ar=1', mobileHeaders())->assertOk();
    expect($list->json('count'))->toBe(1)->and($list->json('items.0'))->not->toHaveKey('participants')
        ->and($list->json('items.0.pending_count'))->toBeNull();

    mobileError($this->postJson(MOBILE_BASE."/outings/{$id}/interest", [], mobileHeaders($this->creatorToken)), 403, 'altaroam_interest_forbidden');
    $this->postJson(MOBILE_BASE."/outings/{$id}/interest", [], mobileHeaders($this->hikerToken))
        ->assertOk()->assertExactJson(['status' => 'pending', 'message' => 'Το ενδιαφέρον στάλθηκε στον δημιουργό.']);

    mobileError($this->getJson(MOBILE_BASE."/outings/{$id}/interests", mobileHeaders($this->hikerToken)), 403, 'altaroam_outing_owner');
    $interests = $this->getJson(MOBILE_BASE."/outings/{$id}/interests", mobileHeaders($this->creatorToken))->assertOk()->json('items');
    expect($interests)->toHaveCount(1)->and(array_keys($interests[0]))->toBe(['id', 'status', 'created_at', 'user'])
        ->and($interests[0]['user']['id'])->toBe($this->hiker->id);

    mobileError($this->getJson(MOBILE_BASE."/outings/{$id}/messages", mobileHeaders($this->hikerToken)), 403, 'altaroam_chat_private');

    $decided = $this->postJson(MOBILE_BASE."/outings/{$id}/interests/{$interests[0]['id']}", ['decision' => 'accepted'], mobileHeaders($this->creatorToken))->assertOk();
    expect($decided->json('decision'))->toBe('accepted')
        ->and($decided->json('outing.status'))->toBe('full')
        ->and($decided->json('outing.available_slots'))->toBe(0)
        ->and($decided->json('outing.participants'))->toHaveCount(2);
    mobileError($this->postJson(MOBILE_BASE."/outings/{$id}/interests/{$interests[0]['id']}", ['decision' => 'accepted'], mobileHeaders($this->creatorToken)), 409, 'altaroam_interest_invalid');

    // a full outing accepts no more requests
    mobileError($this->postJson(MOBILE_BASE."/outings/{$id}/interest", [], mobileHeaders($this->hikerToken)), 409, 'altaroam_outing_closed');

    $messages = $this->postJson(MOBILE_BASE."/outings/{$id}/messages", ['body' => 'Γεια σε όλους'], mobileHeaders($this->hikerToken))->assertOk();
    expect($messages->json('transport'))->toBe('secure-polling')
        ->and($messages->json('items.0.body'))->toBe('Γεια σε όλους')
        ->and($messages->json('items.0.author.id'))->toBe($this->hiker->id);
    $this->getJson(MOBILE_BASE."/outings/{$id}/messages", mobileHeaders($this->creatorToken))->assertOk()->assertJsonCount(1, 'items');
    mobileError($this->postJson(MOBILE_BASE."/outings/{$id}/messages", ['body' => ''], mobileHeaders($this->hikerToken)), 400, 'altaroam_message_invalid');

    $mine = $this->getJson(MOBILE_BASE.'/me/outings', mobileHeaders($this->hikerToken))->assertOk();
    expect($mine->json('items.0.membership'))->toBe('participant')->and($mine->json('items.0.interest_status'))->toBe('accepted');

    $left = $this->postJson(MOBILE_BASE."/outings/{$id}/action", ['action' => 'leave'], mobileHeaders($this->hikerToken))->assertOk();
    expect($left->json('status'))->toBe('open')->and($left->json('interest_status'))->toBe('withdrawn')->and($left->json('membership'))->toBeNull();
    mobileError($this->postJson(MOBILE_BASE."/outings/{$id}/action", ['action' => 'leave'], mobileHeaders($this->creatorToken)), 409, 'altaroam_creator_leave');
    mobileError($this->postJson(MOBILE_BASE."/outings/{$id}/action", ['action' => 'start'], mobileHeaders($this->hikerToken)), 403, 'altaroam_outing_owner');
    $this->postJson(MOBILE_BASE."/outings/{$id}/action", ['action' => 'cancel'], mobileHeaders($this->creatorToken))->assertOk()->assertJsonPath('status', 'cancelled');
    mobileError($this->postJson(MOBILE_BASE."/outings/{$id}/action", ['action' => 'fly'], mobileHeaders($this->creatorToken)), 400, 'altaroam_outing_action');
});

it('validates outings and hides outings of blocked users', function () {
    mobileError($this->postJson(MOBILE_BASE.'/routes/'.$this->route->id.'/outings', ['route_id' => $this->route->id, 'date' => '2020-01-01', 'time' => '08:00', 'meeting_point' => 'x', 'slots' => 1, 'pace' => 'normal'], mobileHeaders($this->creatorToken)), 400, 'altaroam_outing_invalid');
    mobileError($this->postJson(MOBILE_BASE.'/routes/'.$this->route->id.'/outings', ['route_id' => $this->route->id, 'date' => now()->addDay()->format('Y-m-d'), 'time' => '08:00', 'meeting_point' => str_repeat('α', 121), 'slots' => 1, 'pace' => 'normal'], mobileHeaders($this->creatorToken)), 400, 'altaroam_outing_length');
    // the route comes from the body
    mobileError($this->postJson(MOBILE_BASE.'/routes/'.$this->route->id.'/outings', ['date' => now()->addDay()->format('Y-m-d')], mobileHeaders($this->creatorToken)), 404, 'altaroam_route_not_found');

    createOuting($this);
    $this->postJson(MOBILE_BASE.'/safety/user', ['action' => 'block', 'user_id' => $this->creator->id], mobileHeaders($this->hikerToken))->assertOk()->assertExactJson(['ok' => true]);
    expect($this->getJson(MOBILE_BASE.'/routes/'.$this->route->id.'/outings', mobileHeaders($this->hikerToken))->json('count'))->toBe(0)
        ->and($this->getJson(MOBILE_BASE.'/routes/'.$this->route->id.'/outings', mobileHeaders())->json('count'))->toBe(1);

    mobileError($this->postJson(MOBILE_BASE.'/safety/user', ['action' => 'report', 'user_id' => $this->creator->id], mobileHeaders($this->hikerToken)), 400, 'altaroam_report_reason');
    $this->postJson(MOBILE_BASE.'/safety/user', ['action' => 'report', 'user_id' => $this->creator->id, 'reason' => 'spam'], mobileHeaders($this->hikerToken))->assertOk();
    expect(DB::table('user_reports')->where('reported_id', $this->creator->id)->value('status'))->toBe('open');
    mobileError($this->postJson(MOBILE_BASE.'/safety/user', ['action' => 'block', 'user_id' => $this->hiker->id], mobileHeaders($this->hikerToken)), 400, 'altaroam_user_invalid');
});

it('creates an emergency card and serves it publicly by token until it expires', function () {
    $outing = createOuting($this);
    OutingMember::insert(['outing_id' => $outing['id'], 'user_id' => $this->hiker->id, 'role' => 'participant', 'joined_at' => now()]);

    $response = $this->postJson(MOBILE_BASE.'/emergency-cards', [
        'route_id' => $this->route->id, 'status' => 'in_progress', 'latitude' => 39.1, 'longitude' => 22.5, 'altitude' => 1200,
        'outing_id' => $outing['id'], 'planned_start' => '2026-12-01 08:00', 'planned_return' => '2026-12-01 16:00:00', 'note' => 'Ομάδα 2 ατόμων',
    ], mobileHeaders($this->creatorToken))->assertStatus(201);

    $token = $response->json('token');
    expect($token)->toMatch('/^[A-Za-z0-9]{48}$/')
        ->and($response->json('expires_at'))->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/')
        ->and(EmergencyCard::where('share_token', $token)->exists())->toBeTrue();

    $card = $this->getJson(MOBILE_BASE.'/emergency-cards/'.$token)->assertOk()->json();
    expect(array_keys($card))->toBe(['route', 'user', 'status', 'planned_start', 'planned_return', 'checkin_deadline', 'coordinates', 'note', 'outing', 'created_at', 'expires_at'])
        ->and($card['route'])->toBe(['id' => $this->route->id, 'name' => 'Ο Γκόλας &#8211; Τσούκα&#8217;s'])
        ->and($card['user'])->toBe(['name' => 'Creator'])
        ->and($card['status'])->toBe('in_progress')
        ->and($card['planned_start'])->toBe('2026-12-01T08:00:00')
        ->and($card['checkin_deadline'])->toBeNull()
        ->and($card['coordinates'])->toBe(['latitude' => 39.1, 'longitude' => 22.5, 'altitude' => 1200])
        ->and($card['outing'])->toBe(['date' => $outing['date'], 'time' => '08:30', 'meeting_point' => 'Πλατεία', 'participant_count' => 2])
        ->and($card)->toEqual($response->json('card'));

    mobileError($this->getJson(MOBILE_BASE.'/emergency-cards/'.str_repeat('x', 48)), 404, 'altaroam_card_expired');
    $this->travel(8)->days();
    mobileError($this->getJson(MOBILE_BASE.'/emergency-cards/'.$token), 404, 'altaroam_card_expired');
});
