<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Shared AI provider client (OpenAI Responses API / Gemini generateContent)
 * for the EcoSystem Builder and the Trail Intelligence route writer.
 * Keys come from config/services.php (.env) only.
 */
class AiClient
{
    public const OPENAI_URL = 'https://api.openai.com/v1/responses';

    public const GEMINI_BASE = 'https://generativelanguage.googleapis.com/v1beta/models';

    /** Route-builder fallbacks after the preferred model (legacy Gemini_Provider). */
    public const GEMINI_FALLBACKS = ['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-flash-latest'];

    /** EcoSystem-builder chain after the preferred model (legacy ar_eco_ai). */
    public const GEMINI_ECOSYSTEM_CHAIN = ['gemini-3.6-flash', 'gemini-3.5-flash', 'gemini-3.1-flash-lite', 'gemini-3-flash-preview'];

    public const TIMEOUT = 150;

    private ?string $lastModel = null;

    public function provider(): ?string
    {
        $configured = strtolower(trim((string) config('services.ai.provider')));
        if (in_array($configured, ['gemini', 'openai'], true)) {
            return $this->key($configured) !== '' ? $configured : null;
        }
        foreach (['gemini', 'openai'] as $provider) {
            if ($this->key($provider) !== '') {
                return $provider;
            }
        }

        return null;
    }

    public function isConfigured(): bool
    {
        return $this->provider() !== null;
    }

    public function model(): ?string
    {
        $provider = $this->provider();
        if ($provider === null) {
            return null;
        }
        $default = $provider === 'openai' ? 'gpt-5-mini' : 'gemini-2.5-flash';

        return trim((string) config("services.{$provider}.model")) ?: $default;
    }

    public function label(): string
    {
        $provider = $this->provider();
        if ($provider === null) {
            return 'API key missing';
        }

        return ($provider === 'openai' ? 'OpenAI' : 'Gemini').' · '.$this->model();
    }

    /** The model that produced the last successful response. */
    public function lastModel(): ?string
    {
        return $this->lastModel;
    }

    /**
     * Ask the active provider for a JSON object.
     *
     * Options:
     *  - gemini_models: explicit Gemini candidate list. Switches to the EcoSystem
     *    flow: single user prompt "instructions + JSON schema + {label}: evidence",
     *    next model only on HTTP 400/404, anything else aborts.
     *  - gemini_input_label: label of the evidence block in that prompt (default "Website evidence").
     *  - gemini_system_suffix: text appended to the system instruction (route flow).
     *
     * Without gemini_models the route-builder flow is used: systemInstruction + user part,
     * candidates = preferred, GEMINI_FALLBACKS, discovered models (max 8),
     * 3 attempts per model with 0.7 s / 1.5 s backoff on transient errors.
     *
     * @return array<string, mixed>
     *
     * @throws AiException
     */
    public function json(string $instructions, mixed $input, array $schema, string $schemaName, array $options = []): array
    {
        $provider = $this->provider();
        if ($provider === null) {
            throw new AiException('Δεν έχει οριστεί API key για τον ενεργό πάροχο (OPENAI_API_KEY ή GEMINI_API_KEY στο .env).');
        }
        $input = is_string($input) ? $input : self::encode($input);

        return $provider === 'openai'
            ? $this->openai($instructions, $input, $schema, $schemaName)
            : (isset($options['gemini_models'])
                ? $this->geminiInline($instructions, $input, $schema, (array) $options['gemini_models'], (string) ($options['gemini_input_label'] ?? 'Website evidence'))
                : $this->geminiSystem($instructions."\n".(string) ($options['gemini_system_suffix'] ?? ''), $input));
    }

    /**
     * EcoSystem candidate chain: any gemini-2.5-* preference is coerced to gemini-3.6-flash.
     *
     * @return array<int, string>
     */
    public function ecosystemGeminiModels(): array
    {
        $preferred = trim((string) config('services.gemini.model'));
        if (preg_match('/^gemini-2\.5-/i', $preferred)) {
            $preferred = 'gemini-3.6-flash';
        }

        return array_values(array_unique(array_filter([$preferred, ...self::GEMINI_ECOSYSTEM_CHAIN])));
    }

    private function key(string $provider): string
    {
        return trim((string) config("services.{$provider}.key"));
    }

    // ---------------------------------------------------------------- OpenAI

    private function openai(string $instructions, string $input, array $schema, string $schemaName): array
    {
        $model = (string) $this->model();
        $payload = [
            'model' => $model,
            'store' => false,
            'instructions' => $instructions,
            'input' => $input,
            'text' => ['format' => ['type' => 'json_schema', 'name' => $schemaName, 'strict' => true, 'schema' => $schema]],
        ];

        try {
            $res = Http::withToken($this->key('openai'))->acceptJson()->timeout(self::TIMEOUT)->post(self::OPENAI_URL, $payload);
        } catch (ConnectionException $e) {
            throw new AiException('OpenAI: '.$e->getMessage(), 0, $e);
        }

        $json = (array) $res->json();
        if (! $res->successful()) {
            if ($res->status() === 429) {
                throw new AiException('Ο λογαριασμός OpenAI API δεν έχει διαθέσιμο quota ή ενεργή χρέωση.', 429);
            }
            throw new AiException((string) ($json['error']['message'] ?? ('OpenAI HTTP '.$res->status())), $res->status());
        }

        $text = '';
        foreach ((array) ($json['output'] ?? []) as $item) {
            foreach ((array) ($item['content'] ?? []) as $content) {
                if (($content['type'] ?? '') === 'output_text') {
                    $text .= (string) ($content['text'] ?? '');
                }
            }
        }
        $data = json_decode(trim($text), true);
        if (! is_array($data)) {
            throw new AiException('Το OpenAI δεν επέστρεψε έγκυρο δομημένο αποτέλεσμα.');
        }
        $this->lastModel = $model;

        return $data;
    }

    // ------------------------------------------------- Gemini (EcoSystem flow)

    private function geminiInline(string $instructions, string $input, array $schema, array $models, string $label): array
    {
        $prompt = $instructions."\nJSON schema:\n".self::encode($schema)."\n{$label}:\n".$input;
        $payload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['responseMimeType' => 'application/json', 'maxOutputTokens' => 8192],
        ];

        $lastError = 'Gemini error';
        foreach (array_values(array_unique(array_filter($models))) as $model) {
            try {
                $res = $this->geminiPost($model, $payload);
            } catch (ConnectionException $e) {
                $lastError = $e->getMessage();

                continue;
            }
            $json = (array) $res->json();
            $code = $res->status();
            if ($res->successful()) {
                $text = (string) ($json['candidates'][0]['content']['parts'][0]['text'] ?? '');
                if ($text !== '') {
                    $data = self::decodeJsonObject($text);
                    if ($data === null) {
                        throw new AiException('Το AI δεν επέστρεψε έγκυρο δομημένο αποτέλεσμα.');
                    }
                    $this->lastModel = $model;

                    return $data;
                }
            }
            $lastError = (string) ($json['error']['message'] ?? ('Gemini HTTP '.$code));
            if (! in_array($code, [400, 404], true) && ! $res->successful()) {
                throw new AiException($lastError, $code);
            }
        }

        throw new AiException($lastError);
    }

    // ------------------------------------------------ Gemini (route flow)

    private function geminiSystem(string $systemInstruction, string $input): array
    {
        $payload = [
            'systemInstruction' => ['parts' => [['text' => rtrim($systemInstruction)]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $input]]]],
            'generationConfig' => ['responseMimeType' => 'application/json', 'maxOutputTokens' => 8192],
        ];

        $errors = [];
        foreach ($this->routeCandidateModels() as $model) {
            try {
                $data = $this->geminiWithRetry($model, $payload);
                $this->lastModel = $model;

                return $data;
            } catch (GeminiError $e) {
                $errors[] = $model.': '.$e->getMessage();
                if (! $e->canTryNextModel()) {
                    throw new AiException($e->getMessage(), $e->getCode(), $e);
                }
            }
        }

        throw new AiException('Δεν βρέθηκε διαθέσιμο συμβατό Gemini model για αυτό το API key. '.implode(' | ', array_slice($errors, 0, 3)));
    }

    private function geminiWithRetry(string $model, array $payload): array
    {
        $attempts = 3;
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->geminiRequest($model, $payload);
            } catch (GeminiError $e) {
                if (! $e->transient || $attempt >= $attempts) {
                    throw $e;
                }
                Sleep::usleep(($attempt === 1 ? 700 : 1500) * 1000);
            }
        }
    }

    private function geminiRequest(string $model, array $payload): array
    {
        try {
            $res = $this->geminiPost($model, $payload);
        } catch (ConnectionException $e) {
            throw new GeminiError('Gemini: '.$e->getMessage(), 0, transient: true);
        }

        $json = $res->json();
        if (! $res->successful()) {
            throw $this->geminiApiError($res->status(), is_array($json) ? $json : [], $model);
        }
        if (! is_array($json)) {
            throw new GeminiError('Το Gemini επέστρεψε μη έγκυρη απόκριση JSON.');
        }

        $candidate = $json['candidates'][0] ?? null;
        if (! is_array($candidate)) {
            $block = (string) ($json['promptFeedback']['blockReason'] ?? '');
            throw new GeminiError($block !== ''
                ? 'Το Gemini απέρριψε το αίτημα: '.strip_tags($block).'.'
                : 'Το Gemini δεν επέστρεψε υποψήφια απάντηση.');
        }
        $finish = (string) ($candidate['finishReason'] ?? '');
        if ($finish !== '' && ! in_array($finish, ['STOP', 'MAX_TOKENS'], true)) {
            throw new GeminiError('Η δημιουργία σταμάτησε από το Gemini: '.strip_tags($finish).'.');
        }

        $text = '';
        foreach ((array) ($candidate['content']['parts'] ?? []) as $part) {
            if (isset($part['text']) && is_string($part['text'])) {
                $text .= $part['text'];
            }
        }
        $data = self::decodeJsonObject($text);
        if ($data === null) {
            throw new GeminiError('Το Gemini απάντησε, αλλά δεν επέστρεψε έγκυρο JSON draft. Δοκίμασε ξανά.');
        }

        return $data;
    }

    private function geminiApiError(int $code, array $json, string $model): GeminiError
    {
        $raw = (string) ($json['error']['message'] ?? ('Gemini HTTP '.$code));
        $lower = strtolower($raw);

        if ($code === 400 && (str_contains($lower, 'api key') || str_contains($lower, 'key not valid'))) {
            return new GeminiError('Το Gemini API key δεν είναι έγκυρο. Έλεγξε το GEMINI_API_KEY.', $code);
        }
        if ($code === 403) {
            return new GeminiError('Το Gemini API δεν επιτρέπει την κλήση. Έλεγξε το API key, το Google Cloud project και τους περιορισμούς του key.', $code);
        }
        if ($code === 429) {
            return new GeminiError('Το Gemini επέστρεψε όριο χρήσης (quota/rate limit). Περίμενε λίγο ή έλεγξε τα όρια του project στο Google AI Studio.', $code);
        }
        if ($code >= 500) {
            return new GeminiError('Το Gemini είναι προσωρινά μη διαθέσιμο (HTTP '.$code.'). Δοκίμασε ξανά σε λίγο.', $code, transient: true);
        }

        return new GeminiError('Gemini ['.$model.']: '.strip_tags($raw), $code);
    }

    /**
     * @return array<int, string>
     */
    private function routeCandidateModels(): array
    {
        $candidates = [];
        $preferred = self::normalizeModel((string) $this->model());
        if ($preferred !== '') {
            $candidates[] = $preferred;
        }
        foreach ([...self::GEMINI_FALLBACKS, ...$this->discoverGeminiModels()] as $model) {
            if (! in_array($model, $candidates, true)) {
                $candidates[] = $model;
            }
        }

        return array_slice($candidates, 0, 8);
    }

    /**
     * Text generateContent models available to the key, flash/lite/stable first. Cached 6 h.
     *
     * @return array<int, string>
     */
    private function discoverGeminiModels(): array
    {
        $key = $this->key('gemini');
        $cacheKey = 'arairb_gemini_models_'.substr(hash('sha256', $key), 0, 16);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $res = Http::withHeaders(['x-goog-api-key' => $key])->acceptJson()->timeout(30)
                ->get(self::GEMINI_BASE, ['pageSize' => 1000]);
        } catch (ConnectionException) {
            return [];
        }
        if ($res->status() !== 200 || ! is_array($res->json())) {
            return [];
        }

        $models = [];
        foreach ((array) $res->json('models', []) as $item) {
            $actions = (array) ($item['supportedGenerationMethods'] ?? $item['supportedActions'] ?? []);
            if (! in_array('generateContent', $actions, true)) {
                continue;
            }
            $name = self::normalizeModel((string) ($item['name'] ?? ''));
            if ($name === '' || stripos($name, 'gemini') === false) {
                continue;
            }
            if (preg_match('/(?:image|imagen|veo|audio|live|tts|embedding|robotics)/i', $name)) {
                continue;
            }
            $models[] = $name;
        }

        $score = static function (string $m): int {
            $s = 0;
            if (stripos($m, 'flash') !== false) {
                $s += 50;
            }
            if (stripos($m, 'lite') !== false) {
                $s += 10;
            }
            if (stripos($m, 'preview') === false && stripos($m, 'exp') === false) {
                $s += 20;
            }
            if (stripos($m, 'latest') !== false) {
                $s += 5;
            }

            return $s;
        };
        usort($models, fn (string $a, string $b): int => $score($b) <=> $score($a));
        $models = array_values(array_unique($models));
        Cache::put($cacheKey, $models, now()->addHours(6));

        return $models;
    }

    private function geminiPost(string $model, array $payload): Response
    {
        return Http::withHeaders(['x-goog-api-key' => $this->key('gemini')])
            ->acceptJson()
            ->timeout(self::TIMEOUT)
            ->withBody(self::encode($payload), 'application/json; charset=utf-8')
            ->post(self::GEMINI_BASE.'/'.rawurlencode($model).':generateContent');
    }

    // ---------------------------------------------------------------- helpers

    public static function encode(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Strips markdown code fences, then falls back to extracting the outermost {…}.
     *
     * @return array<string, mixed>|null
     */
    public static function decodeJsonObject(string $text): ?array
    {
        $text = trim($text);
        $text = (string) preg_replace('/^```(?:json)?\s*/i', '', $text);
        $text = trim((string) preg_replace('/\s*```$/', '', $text));

        $data = json_decode($text, true);
        if (is_array($data)) {
            return $data;
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $data = json_decode(substr($text, $start, $end - $start + 1), true);
            if (is_array($data)) {
                return $data;
            }
        }

        return null;
    }

    private static function normalizeModel(string $model): string
    {
        $model = trim($model);
        if (str_starts_with($model, 'models/')) {
            $model = substr($model, 7);
        }

        return trim(strip_tags($model));
    }
}
