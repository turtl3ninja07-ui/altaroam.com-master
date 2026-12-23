<?php

namespace App\Console\Commands;

use App\Http\Middleware\SiteGate;
use App\Models\Media;
use App\Models\Redirect;
use App\Models\RouteGpxFile;
use App\Support\Seo\PublicContent;
use App\Support\Seo\Robots;
use App\Support\Seo\Sitemap;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Go-live checklist. Exit code 1 when any check fails (warnings don't fail).
 *
 *   php artisan altaroam:preflight [--json] [--sample=50] [--skip-pages] [--skip-ssl]
 */
class Preflight extends Command
{
    /** Cache key written by SeoServiceProvider after every processed queue job. */
    public const QUEUE_HEARTBEAT = 'altaroam:queue:last_processed';

    protected $signature = 'altaroam:preflight
        {--json : Machine-readable output}
        {--sample=0 : Check only N random public pages (0 = all)}
        {--skip-pages : Do not request the public pages}
        {--skip-ssl : Do not check the TLS certificate}';

    protected $description = 'Pre-launch pass/fail checklist (environment, mail, queue, uploads, snapshots, SEO files, pages, SSL)';

    /** @var list<array{status:string,check:string,detail:string}> */
    private array $results = [];

    public function handle(): int
    {
        app()->setLocale('en');

        $this->environment();
        $this->mailAndContact();
        $this->queue();
        $this->storage();
        $this->snapshots();
        $this->seoFiles();
        $this->redirects();
        $this->gpx();
        if (! $this->option('skip-pages')) {
            $this->pages();
        }
        if (! $this->option('skip-ssl')) {
            $this->ssl();
        }
        $this->pwa();

        $counts = collect($this->results)->countBy('status');
        $summary = ['pass' => $counts['pass'] ?? 0, 'warn' => $counts['warn'] ?? 0, 'fail' => $counts['fail'] ?? 0];

        if ($this->option('json')) {
            $this->line(json_encode(['ok' => $summary['fail'] === 0, 'summary' => $summary, 'checks' => $this->results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->info(__('seo.preflight.title'));
            $this->table(['', 'Check', 'Detail'], collect($this->results)->map(fn ($r) => [
                match ($r['status']) {
                    'pass' => '<fg=green>'.__('seo.preflight.pass').'</>',
                    'warn' => '<fg=yellow>'.__('seo.preflight.warn').'</>',
                    default => '<fg=red>'.__('seo.preflight.fail').'</>',
                },
                $r['check'],
                $r['detail'],
            ])->all());
            $this->line(__('seo.preflight.summary', $summary));
        }

        return $summary['fail'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    // ---- checks -------------------------------------------------------------

    private function environment(): void
    {
        $env = (string) config('app.env');
        $this->result($env === 'production', 'APP_ENV', "APP_ENV={$env}");
        $this->result(! config('app.debug'), 'APP_DEBUG', 'APP_DEBUG='.(config('app.debug') ? 'true' : 'false'));

        $url = (string) config('app.url');
        $this->result(str_starts_with($url, 'https://'), 'APP_URL https', $url);
        $mobile = (string) config('mobile.site_url');
        $same = parse_url($url, PHP_URL_HOST) === parse_url($mobile, PHP_URL_HOST);
        $this->add($same ? 'pass' : 'warn', 'APP_URL = MOBILE_SITE_URL host', $same ? $mobile : "APP_URL host differs from MOBILE_SITE_URL ({$mobile})");

        $this->result(! SiteGate::enabled(), 'Site gate off', SiteGate::enabled() ? 'SITE_GATE_PASSWORD is set — the site is password protected and not indexable' : 'SITE_GATE_PASSWORD empty');
    }

    private function mailAndContact(): void
    {
        $mailer = (string) config('mail.default');
        $this->result(! in_array($mailer, ['log', 'array', ''], true), 'Mail mailer', "MAIL_MAILER={$mailer}");
        $this->result(filled(config('altaroam.contact_email')), 'CONTACT_EMAIL', config('altaroam.contact_email') ?: 'not set — contact form notifications go nowhere');
    }

    private function queue(): void
    {
        $connection = (string) config('queue.default');
        if ($connection === 'sync') {
            $this->add('warn', 'Queue', 'QUEUE_CONNECTION=sync — jobs run inside web requests');

            return;
        }
        $this->add('pass', 'Queue connection', "QUEUE_CONNECTION={$connection}");

        if ($connection === 'database' && Schema::hasTable(config('queue.connections.database.table', 'jobs'))) {
            $table = config('queue.connections.database.table', 'jobs');
            $oldest = DB::table($table)->whereNull('reserved_at')->min('available_at');
            if ($oldest && $oldest < now()->subMinutes(15)->timestamp) {
                $this->add('fail', 'Queue worker', 'Jobs waiting since '.date('Y-m-d H:i', (int) $oldest).' — is `queue:work` running?');
            }
        }

        $last = Cache::get(self::QUEUE_HEARTBEAT);
        $recent = $last && $last > now()->subDays(7)->timestamp;
        $this->add($recent ? 'pass' : 'warn', 'Queue processed job', $last ? 'Last job processed '.date('Y-m-d H:i', (int) $last) : 'No processed job recorded yet');

        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->where('failed_at', '>', now()->subDay())->count();
            $this->add($failed ? 'warn' : 'pass', 'Failed jobs (24h)', (string) $failed);
        }
    }

    private function storage(): void
    {
        $link = public_path('storage');
        $this->result(is_link($link) || is_dir($link), 'Storage link', is_link($link) ? $link.' → '.readlink($link) : (is_dir($link) ? "{$link} (directory)" : 'missing — run `php artisan storage:link`'));

        $total = Media::count();
        if ($total === 0) {
            $this->add('fail', 'Uploads', 'No media rows');

            return;
        }
        $disk = Storage::disk('uploads');
        $sample = Media::query()->inRandomOrder()->limit(25)->pluck('path')->filter();
        $missing = $sample->reject(fn ($p) => preg_match('#^https?://#', $p) || $disk->exists($p))->values();
        $status = $missing->isEmpty() ? 'pass' : ($missing->count() > $sample->count() / 5 ? 'fail' : 'warn');
        $this->add($status, 'Uploads present', ($sample->count() - $missing->count())."/{$sample->count()} sampled media files exist ({$total} media rows)".($missing->isNotEmpty() ? '; missing e.g. '.$missing->take(3)->implode(', ') : ''));
    }

    private function snapshots(): void
    {
        $disk = Storage::disk('uploads');
        $dir = trim((string) config('mobile.snapshot_dir', 'altaroam-mobile'), '/');
        $files = ['routes.json', 'routes.js', 'content.json', 'content.js'];
        $missing = array_values(array_filter($files, fn ($f) => ! $disk->exists("{$dir}/{$f}")));
        if ($missing) {
            $this->add('fail', 'Mobile snapshots', 'Missing: '.implode(', ', $missing).' — run `php artisan altaroam:mobile-snapshot`');

            return;
        }
        $oldest = min(array_map(fn ($f) => $disk->lastModified("{$dir}/{$f}"), $files));
        $latestContent = collect([
            PublicContent::routes()->reorder()->max('updated_at'),
            PublicContent::guides()->reorder()->max('updated_at'),
            PublicContent::actions()->reorder()->max('updated_at'),
        ])->filter()->map(fn ($d) => strtotime((string) $d))->max();
        $fresh = ! $latestContent || $oldest >= $latestContent - 60;
        $this->add($fresh ? 'pass' : 'warn', 'Mobile snapshots fresh', 'Generated '.date('Y-m-d H:i', $oldest).($fresh ? '' : ', content changed '.date('Y-m-d H:i', (int) $latestContent)));
    }

    private function seoFiles(): void
    {
        $robots = $this->request('/robots.txt');
        $robotsOk = $robots[0] === 200 && (Robots::blocked() ? str_contains($robots[1], 'Disallow: /') : str_contains($robots[1], 'Sitemap:'));
        $this->result($robotsOk, 'robots.txt', Robots::blocked() ? "HTTP {$robots[0]}, Disallow: / (staging)" : "HTTP {$robots[0]}");
        if (Robots::blocked()) {
            $this->add('warn', 'Indexing', 'Non-production or gated: robots.txt disallows everything and X-Robots-Tag: noindex is sent');
        }

        $index = $this->request('/sitemap.xml');
        $valid = $index[0] === 200 && $this->validXml($index[1]);
        $this->result($valid, 'sitemap.xml', "HTTP {$index[0]}".($valid ? '' : ', invalid XML'));
        foreach (Sitemap::TYPES as $type) {
            if (Sitemap::entries($type) === []) {
                continue;
            }
            $child = $this->request("/sitemaps/{$type}.xml");
            if ($child[0] !== 200 || ! $this->validXml($child[1])) {
                $this->add('fail', "sitemaps/{$type}.xml", "HTTP {$child[0]}");
            }
        }

        foreach (['/llms.txt', '/llms-full.txt'] as $path) {
            $res = $this->request($path);
            $this->result($res[0] === 200 && str_starts_with($res[1], '# AltaRoam'), ltrim($path, '/'), "HTTP {$res[0]}, ".strlen($res[1]).' bytes');
        }
    }

    private function redirects(): void
    {
        $count = Schema::hasTable('redirects') ? Redirect::count() : 0;
        $this->add($count > 0 ? 'pass' : 'warn', 'Redirects', "{$count} rows in redirects");
    }

    private function gpx(): void
    {
        $rows = RouteGpxFile::query()->get(['id', 'route_id', 'disk', 'path']);
        $missing = $rows->reject(fn (RouteGpxFile $r) => $r->exists());
        $this->result($missing->isEmpty(), 'GPX files', $missing->isEmpty()
            ? "{$rows->count()}/{$rows->count()} files exist"
            : $missing->count()." of {$rows->count()} missing (route ids ".$missing->pluck('route_id')->take(10)->implode(', ').')');
    }

    private function pages(): void
    {
        $urls = collect(Sitemap::urls('el'))->merge(Sitemap::urls('en'))->unique()->values();
        if (($sample = (int) $this->option('sample')) > 0) {
            $urls = $urls->shuffle()->take($sample)->values();
        }
        $failed = [];
        foreach ($urls as $url) {
            [$status] = $this->request($url);
            if ($status !== 200) {
                $failed[] = "{$status} ".(parse_url($url, PHP_URL_PATH) ?: '/');
            }
        }
        $this->result($failed === [], 'Public pages 200', $failed === []
            ? "{$urls->count()} pages OK"
            : count($failed)." of {$urls->count()} failed: ".implode('; ', array_slice($failed, 0, 8)));
    }

    private function ssl(): void
    {
        $url = (string) config('app.url');
        $host = parse_url($url, PHP_URL_HOST);
        if (! str_starts_with($url, 'https://') || ! $host) {
            $this->add('fail', 'SSL certificate', 'APP_URL is not https');

            return;
        }
        try {
            $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
            $client = @stream_socket_client("ssl://{$host}:443", $errno, $error, 10, STREAM_CLIENT_CONNECT, $context);
            if (! $client) {
                $this->add('fail', 'SSL certificate', "Cannot connect to {$host}:443 ({$error})");

                return;
            }
            $cert = openssl_x509_parse(stream_context_get_params($client)['options']['ssl']['peer_certificate']);
            fclose($client);
            $days = (int) floor(($cert['validTo_time_t'] - time()) / 86400);
            $this->result($days > 14, 'SSL certificate', "{$host} expires ".date('Y-m-d', $cert['validTo_time_t'])." ({$days} days)");
        } catch (Throwable $e) {
            $this->add('fail', 'SSL certificate', $e->getMessage());
        }
    }

    private function pwa(): void
    {
        // The old PWA is retired: its files would hide the /app redirect and its closing service worker (routes/legacy.php)
        $gone = ! is_dir(public_path('app'));
        $this->result($gone, 'Old PWA removed from public/app', $gone ? '/app redirects to the homepage' : public_path('app').' still exists: move it away');
    }

    // ---- helpers ------------------------------------------------------------

    /**
     * Internal request through the HTTP kernel; the site gate is lifted for the
     * duration (its state is reported separately).
     *
     * @return array{0:int,1:string}
     */
    private function request(string $url): array
    {
        $gate = config('altaroam.gate.password');
        config(['altaroam.gate.password' => null]);
        $original = app('request');
        try {
            $kernel = app(Kernel::class);
            $request = Request::create(str_starts_with($url, 'http') ? $url : url($url), 'GET');
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);

            return [$response->getStatusCode(), (string) $response->getContent()];
        } catch (Throwable $e) {
            return [500, $e->getMessage()];
        } finally {
            config(['altaroam.gate.password' => $gate]);
            app()->instance('request', $original);
        }
    }

    private function validXml(string $xml): bool
    {
        $doc = new \DOMDocument;

        return @$doc->loadXML($xml) !== false;
    }

    private function result(bool $ok, string $check, string $detail): void
    {
        $this->add($ok ? 'pass' : 'fail', $check, $detail);
    }

    private function add(string $status, string $check, string $detail): void
    {
        $this->results[] = compact('status', 'check', 'detail');
    }
}
