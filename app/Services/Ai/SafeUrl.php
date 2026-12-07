<?php

namespace App\Services\Ai;

use Closure;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * SSRF guard for every server-side fetch of a user-supplied URL
 * (EcoSystem crawl, route Source URL). Legacy: ar_eco_ai safe_url().
 */
final class SafeUrl
{
    /** @var (Closure(string): array<int, string>)|null */
    private static ?Closure $resolver = null;

    /**
     * Override DNS resolution (tests). The closure receives a host name and
     * returns the list of IP addresses it resolves to. Pass null to reset.
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * @throws AiException when the URL is not a public http(s) URL
     */
    public static function assert(string $url): void
    {
        self::check($url);
    }

    /**
     * Validates the URL and returns [host, port, resolved IPs].
     *
     * @return array{host: string, port: int, ips: array<int, string>}
     */
    private static function check(string $url): array
    {
        $url = trim($url);
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new AiException('Βάλε ένα έγκυρο URL με https://.');
        }
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new AiException('Επιτρέπονται μόνο HTTP/HTTPS URLs.');
        }
        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        $host = rtrim($host, '.');
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || preg_match('/\.(local|internal)$/', $host)) {
            throw new AiException('Το URL δεν επιτρέπεται.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new AiException('Το URL δεν επιτρέπεται.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);
        if ($ips === []) {
            throw new AiException('Δεν ήταν δυνατή η επίλυση του domain.');
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false || self::inExtraBlockedRange($ip)) {
                throw new AiException('Το URL οδηγεί σε ιδιωτικό δίκτυο.');
            }
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));

        return ['host' => $host, 'port' => $port, 'ips' => array_values($ips)];
    }

    /** Ranges PHP's NO_PRIV/NO_RES flags miss: carrier-grade NAT, benchmarking, NAT64/6to4/Teredo (embed IPv4). */
    private static function inExtraBlockedRange(string $ip): bool
    {
        foreach (['100.64.0.0/10', '198.18.0.0/15', '192.0.0.0/24', '64:ff9b::/96', '64:ff9b:1::/48', '2002::/16', '2001::/32'] as $cidr) {
            [$subnet, $bits] = explode('/', $cidr);
            $a = @inet_pton($ip);
            $b = @inet_pton($subnet);
            if ($a === false || $b === false || strlen($a) !== strlen($b)) {
                continue;
            }
            $bytes = intdiv((int) $bits, 8);
            $rest = (int) $bits % 8;
            if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
                continue;
            }
            if ($rest === 0 || (ord($a[$bytes]) >> (8 - $rest)) === (ord($b[$bytes]) >> (8 - $rest))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private static function resolve(string $host): array
    {
        if (self::$resolver) {
            return array_values(array_filter((array) (self::$resolver)($host)));
        }

        $ips = @gethostbynamel($host) ?: [];
        if (function_exists('dns_get_record')) {
            try {
                foreach ((array) @dns_get_record($host, DNS_AAAA) as $record) {
                    if (! empty($record['ipv6'])) {
                        $ips[] = $record['ipv6'];
                    }
                }
            } catch (Throwable) {
                // IPv6 lookup is best effort.
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * GET a public URL with a size limit and manual redirect handling: every
     * redirect hop is re-validated against the SSRF rules.
     *
     * @param  array{timeout?: int, max_redirects?: int, max_bytes?: int, user_agent?: string, accept?: string}  $options
     * @return array{url: string, status: int, content_type: string, body: string}
     *
     * @throws AiException
     */
    public static function fetch(string $url, array $options = []): array
    {
        $timeout = (int) ($options['timeout'] ?? 15);
        $maxRedirects = (int) ($options['max_redirects'] ?? 3);
        $maxBytes = (int) ($options['max_bytes'] ?? 1_000_000);
        $headers = array_filter([
            'User-Agent' => $options['user_agent'] ?? 'AltaRoam/1.0; '.rtrim((string) config('app.url'), '/').'/',
            'Accept' => $options['accept'] ?? 'text/html,application/xhtml+xml',
        ]);

        $current = trim($url);
        for ($hop = 0; ; $hop++) {
            $target = self::check($current);
            // Bodies above the hard limit abort the transfer; below it they are truncated to max_bytes.
            $hardLimit = max($maxBytes * 4, 5_000_000);
            $httpOptions = [
                'allow_redirects' => false,
                'on_headers' => function ($psr) use ($hardLimit): void {
                    if ((int) $psr->getHeaderLine('Content-Length') > $hardLimit) {
                        throw new AiException('Η σελίδα είναι υπερβολικά μεγάλη.');
                    }
                },
                'progress' => function ($total, $downloaded) use ($hardLimit): void {
                    if ($downloaded > $hardLimit) {
                        throw new AiException('Η σελίδα είναι υπερβολικά μεγάλη.');
                    }
                },
            ];
            // Pin the connection to the validated address (prevents DNS rebinding).
            $pin = $target['ips'][0];
            if (filter_var($target['host'], FILTER_VALIDATE_IP) === false && defined('CURLOPT_RESOLVE') && function_exists('curl_init')) {
                $httpOptions['curl'] = [CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.(str_contains($pin, ':') ? '['.$pin.']' : $pin)]];
            }

            try {
                $response = Http::withHeaders($headers)->timeout($timeout)->withOptions($httpOptions)->get($current);
            } catch (ConnectionException|TransferException $e) {
                // Surface our own size-limit abort if it is somewhere in the chain.
                for ($cause = $e; $cause; $cause = $cause->getPrevious()) {
                    if ($cause instanceof AiException) {
                        throw $cause;
                    }
                }
                throw new AiException('Αποτυχία σύνδεσης: '.$e->getMessage(), 0, $e);
            }

            $status = $response->status();
            if (in_array($status, [301, 302, 303, 307, 308], true) && $response->header('Location') !== '') {
                if ($hop >= $maxRedirects) {
                    throw new AiException('Πάρα πολλές ανακατευθύνσεις.');
                }
                $current = self::absolute($response->header('Location'), $current);
                if ($current === '') {
                    throw new AiException('Μη έγκυρη ανακατεύθυνση.');
                }

                continue;
            }

            $body = substr($response->body(), 0, $maxBytes);

            return [
                'url' => $current,
                'status' => $status,
                'content_type' => strtolower($response->header('Content-Type')),
                'body' => $body,
            ];
        }
    }

    /**
     * Resolves a (possibly relative) href against a base URL. Returns '' for
     * mailto:, tel:, javascript: and fragment-only links.
     */
    public static function absolute(string $href, string $base): string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($href === '' || preg_match('/^(mailto:|tel:|javascript:|#)/i', $href)) {
            return '';
        }
        if (str_starts_with($href, '//')) {
            return (parse_url($base, PHP_URL_SCHEME) ?: 'https').':'.$href;
        }
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return '';
        }
        $p = parse_url($base);
        if (! $p || empty($p['host'])) {
            return '';
        }
        $root = ($p['scheme'] ?? 'https').'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
        if ($href[0] === '/') {
            return $root.$href;
        }
        if ($href[0] === '?') {
            return $root.($p['path'] ?? '/').$href;
        }
        $path = isset($p['path']) ? preg_replace('#/[^/]*$#', '/', $p['path']) : '/';

        return $root.$path.$href;
    }
}
