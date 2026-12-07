<?php

use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Services\TrailIntelligence\Prompt;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();
    config(['services.ai.provider' => null, 'services.openai.key' => null, 'services.gemini.key' => null, 'services.gemini.model' => 'gemini-2.5-flash', 'services.openai.model' => 'gpt-5-mini']);
});

it('picks the provider from config and keys', function () {
    $ai = new AiClient;
    expect($ai->provider())->toBeNull()->and($ai->isConfigured())->toBeFalse()->and($ai->label())->toBe('API key missing')->and($ai->model())->toBeNull();

    config(['services.openai.key' => 'sk']);
    expect($ai->provider())->toBe('openai')->and($ai->label())->toBe('OpenAI · gpt-5-mini');

    config(['services.gemini.key' => 'g']);
    expect($ai->provider())->toBe('gemini')->and($ai->label())->toBe('Gemini · gemini-2.5-flash');

    config(['services.ai.provider' => 'openai']);
    expect($ai->provider())->toBe('openai');

    config(['services.ai.provider' => 'gemini', 'services.gemini.key' => null]);
    expect($ai->provider())->toBeNull();
});

it('maps OpenAI 429 to the Greek quota message', function () {
    config(['services.openai.key' => 'sk']);
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'quota']], 429)]);

    (new AiClient)->json('x', ['a' => 1], Prompt::schema(), Prompt::SCHEMA_NAME);
})->throws(AiException::class, 'Ο λογαριασμός OpenAI API δεν έχει διαθέσιμο quota ή ενεργή χρέωση.');

it('retries Gemini 5xx, falls back to the next model and strips code fences', function () {
    config(['services.gemini.key' => 'g', 'services.gemini.model' => 'gemini-9-flash']);
    Http::fake([
        '*/models/gemini-9-flash:generateContent' => Http::response(['error' => ['message' => 'overloaded']], 503),
        '*/models/gemini-2.5-flash:generateContent' => Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => "Ορίστε:\n{\"title\":\"Τ\"}"]]]]]]),
        '*/v1beta/models?*' => Http::response(['models' => []]),
    ]);

    $ai = new AiClient;
    $data = $ai->json(Prompt::instructions(), ['e' => 1], Prompt::schema(), Prompt::SCHEMA_NAME, ['gemini_system_suffix' => Prompt::geminiSuffix()]);

    expect($data)->toBe(['title' => 'Τ'])->and($ai->lastModel())->toBe('gemini-2.5-flash');
    Http::assertSentCount(5); // models list + 3 attempts on gemini-9-flash + 1 on gemini-2.5-flash
    Sleep::assertSleptTimes(2);
    Http::assertSent(fn (Request $req) => str_contains($req->url(), 'gemini-2.5-flash')
        && str_ends_with($req['systemInstruction']['parts'][0]['text'], Prompt::geminiSuffix())
        && $req['contents'][0]['role'] === 'user'
        && $req['generationConfig'] === ['responseMimeType' => 'application/json', 'maxOutputTokens' => 8192]);
});

it('stops on Gemini quota errors', function () {
    config(['services.gemini.key' => 'g']);
    Http::fake([
        '*/v1beta/models?*' => Http::response(['models' => [['name' => 'models/gemini-x-flash', 'supportedGenerationMethods' => ['generateContent']]]]),
        '*:generateContent' => Http::response(['error' => ['message' => 'Resource exhausted']], 429),
    ]);

    (new AiClient)->json('x', [], [], 'n');
})->throws(AiException::class, 'Το Gemini επέστρεψε όριο χρήσης');

it('throws when no key is configured', function () {
    (new AiClient)->json('x', [], [], 'n');
})->throws(AiException::class);
