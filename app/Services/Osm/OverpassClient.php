<?php

namespace App\Services\Osm;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Polite Overpass API client (data © OpenStreetMap contributors, ODbL).
 *
 * - one request at a time, with a minimum pause between requests
 * - retries with exponential backoff on 429 / 502 / 503 / 504 and connection errors
 *   (honours Retry-After), then moves on to the fallback endpoints
 * - responses cached per query (config services.overpass.cache_ttl / cache_store)
 */
class OverpassClient
{
    private const RETRYABLE = [429, 502, 503, 504];

    /** Timestamp of the last request in this process (shared by all instances). */
    private static float $lastRequestAt = 0.0;

    private array $config;

    /** @var list<string> */
    private array $log = [];

    public function __construct(?array $config = null)
    {
        $this->config = ($config ?? (array) config('services.overpass')) + [
            'url' => 'https://overpass-api.de/api/interpreter',
            'fallback_urls' => [],
            'user_agent' => 'AltaRoam/1.0',
            'timeout' => 180,
            'server_timeout' => 150,
            'retries' => 4,
            'backoff' => 10,
            'min_interval' => 2,
            'cache_ttl' => 604800,
            'cache_store' => null,
        ];
    }

    /** @return list<string> */
    public function endpoints(): array
    {
        return array_values(array_unique(array_filter(array_merge([(string) $this->config['url']], (array) $this->config['fallback_urls']))));
    }

    public function userAgent(): string
    {
        return (string) $this->config['user_agent'];
    }

    /** Wraps a query body in the JSON output / timeout settings unless it already has its own. */
    public function build(string $query): string
    {
        $query = trim($query);
        if (str_starts_with($query, '[')) {
            return $query;
        }

        return '[out:json][timeout:'.(int) $this->config['server_timeout'].'];'.$query;
    }

    /**
     * Runs an Overpass QL query and returns the decoded JSON (with an `elements` list).
     *
     * @throws OverpassException
     */
    public function query(string $query, ?int $ttl = null, bool $fresh = false): array
    {
        $query = $this->build($query);
        $ttl ??= (int) $this->config['cache_ttl'];
        $key = 'osm:overpass:'.sha1($query);
        $cache = Cache::store($this->config['cache_store'] ?: null);

        if (! $fresh && $ttl > 0 && is_array($cached = $cache->get($key)) && isset($cached['elements'])) {
            $this->note('cache hit '.substr($key, 13, 10));

            return $cached;
        }

        $errors = [];
        foreach ($this->endpoints() as $endpoint) {
            try {
                $json = $this->send($endpoint, $query);
            } catch (OverpassException $e) {
                $errors[] = $e->getMessage();

                continue;
            }
            if ($ttl > 0) {
                $cache->put($key, $json, $ttl);
            }

            return $json;
        }

        throw new OverpassException('Overpass API unavailable: '.implode(' | ', $errors));
    }

    /** Elements of a query, convenience wrapper. */
    public function elements(string $query, ?int $ttl = null, bool $fresh = false): array
    {
        return (array) ($this->query($query, $ttl, $fresh)['elements'] ?? []);
    }

    /** @return list<string> human-readable notes about requests (retries, cache hits) */
    public function log(): array
    {
        return $this->log;
    }

    /** @throws OverpassException */
    private function send(string $endpoint, string $query): array
    {
        $host = (string) parse_url($endpoint, PHP_URL_HOST);
        $attempts = max(1, (int) $this->config['retries'] + 1);
        $last = 'no response';

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $this->throttle();
            $retryAfter = null;
            try {
                /** @var Response $response */
                $response = Http::asForm()
                    ->withHeaders(['User-Agent' => $this->userAgent(), 'Accept' => 'application/json'])
                    ->timeout((int) $this->config['timeout'])
                    ->connectTimeout(20)
                    ->post($endpoint, ['data' => $query]);
            } catch (ConnectionException $e) {
                $last = "{$host}: ".$e->getMessage();
                $response = null;
            } finally {
                self::$lastRequestAt = microtime(true);
            }

            if ($response) {
                if ($response->successful()) {
                    $json = $response->json();
                    if (is_array($json) && isset($json['elements']) && is_array($json['elements'])) {
                        // Overpass reports server-side timeouts / memory errors in "remark" with HTTP 200
                        $remark = (string) ($json['remark'] ?? '');
                        if ($remark !== '' && preg_match('/runtime error|timed out|out of memory/i', $remark)) {
                            $last = "{$host}: {$remark}";
                        } else {
                            $this->note("{$host}: ".count($json['elements']).' elements');

                            return $json;
                        }
                    } else {
                        throw new OverpassException("{$host}: invalid JSON response");
                    }
                } elseif (! in_array($response->status(), self::RETRYABLE, true)) {
                    throw new OverpassException("{$host}: HTTP {$response->status()} ".mb_substr(trim(strip_tags($response->body())), 0, 200));
                } else {
                    $last = "{$host}: HTTP {$response->status()}";
                    $header = $response->header('Retry-After');
                    $retryAfter = is_numeric($header) ? (int) $header : null;
                }
            }

            if ($attempt < $attempts) {
                $wait = min(300, $retryAfter ?? (int) $this->config['backoff'] * 2 ** ($attempt - 1));
                $this->note("{$last} — retry {$attempt}/".($attempts - 1)." in {$wait}s");
                Log::info("Overpass: {$last}, retrying in {$wait}s");
                Sleep::for($wait)->seconds();
            }
        }

        throw new OverpassException($last);
    }

    /** Keeps a minimum interval between consecutive requests (polite sequential use). */
    private function throttle(): void
    {
        $interval = (float) $this->config['min_interval'];
        $elapsed = microtime(true) - self::$lastRequestAt;
        if (self::$lastRequestAt > 0 && $elapsed < $interval) {
            Sleep::for((int) ceil(($interval - $elapsed) * 1000))->milliseconds();
        }
    }

    private function note(string $line): void
    {
        $this->log[] = $line;
    }
}
