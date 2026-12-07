<?php

namespace App\Support\Seo;

use App\Models\Event;
use App\Models\LocalPartner;
use App\Models\Page;
use App\Support\Community\Img;
use App\Support\RoutePresenter;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use XMLWriter;

/**
 * sitemap.xml (index) + one child sitemap per content type. Every URL is
 * listed once per locale with xhtml:link alternates (el, en, x-default = el)
 * and image:image entries for hero images.
 */
class Sitemap
{
    public const TYPES = ['pages', 'routes', 'refuges', 'guides', 'actions', 'ecosystem', 'authors', 'regions', 'collections', 'events'];

    private const LOCALES = ['el', 'en'];

    public static function index(): string
    {
        return SeoCache::remember('sitemap:index', function () {
            $xml = self::writer();
            $xml->startElement('sitemapindex');
            $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
            foreach (self::TYPES as $type) {
                $entries = self::entries($type);
                if ($entries === []) {
                    continue;
                }
                $xml->startElement('sitemap');
                $xml->writeElement('loc', url("sitemaps/{$type}.xml"));
                if ($last = collect($entries)->pluck('lastmod')->filter()->max()) {
                    $xml->writeElement('lastmod', $last->toAtomString());
                }
                $xml->endElement();
            }
            $xml->endElement();

            return $xml->outputMemory();
        });
    }

    public static function type(string $type): ?string
    {
        if (! in_array($type, self::TYPES, true)) {
            return null;
        }

        return SeoCache::remember("sitemap:{$type}", function () use ($type) {
            $xml = self::writer();
            $xml->startElement('urlset');
            $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
            $xml->writeAttribute('xmlns:xhtml', 'http://www.w3.org/1999/xhtml');
            $xml->writeAttribute('xmlns:image', 'http://www.google.com/schemas/sitemap-image/1.1');

            foreach (self::entries($type) as $entry) {
                foreach (self::LOCALES as $locale) {
                    $xml->startElement('url');
                    $xml->writeElement('loc', $entry['urls'][$locale]);
                    if ($entry['lastmod']) {
                        $xml->writeElement('lastmod', $entry['lastmod']->toAtomString());
                    }
                    foreach ([...self::LOCALES, 'x-default'] as $lang) {
                        $xml->startElement('xhtml:link');
                        $xml->writeAttribute('rel', 'alternate');
                        $xml->writeAttribute('hreflang', $lang);
                        $xml->writeAttribute('href', $entry['urls'][$lang === 'x-default' ? 'el' : $lang]);
                        $xml->endElement();
                    }
                    foreach ($entry['images'] as $image) {
                        $xml->startElement('image:image');
                        $xml->writeElement('image:loc', $image);
                        $xml->endElement();
                    }
                    $xml->endElement();
                }
            }
            $xml->endElement();

            return $xml->outputMemory();
        });
    }

    /** Every public URL (Greek), for the preflight check. */
    public static function urls(string $locale = 'el'): array
    {
        return collect(self::TYPES)
            ->flatMap(fn ($type) => collect(self::entries($type))->pluck("urls.{$locale}"))
            ->all();
    }

    /**
     * @return list<array{urls: array<string,string>, lastmod: ?CarbonInterface, images: list<string>}>
     */
    public static function entries(string $type): array
    {
        return match ($type) {
            'pages' => self::pages(),
            'routes' => self::models(PublicContent::routes()->with('thumbnail')->get(), 'routes.show',
                fn ($m) => [RoutePresenter::imageUrl($m->thumbnail)]),
            'refuges' => self::models(PublicContent::refuges()->get(), 'refuges.show', fn ($m) => []),
            'guides' => self::models(PublicContent::guides()->with('thumbnail')->get(), 'guides.show',
                fn ($m) => [Img::media($m->thumbnail)]),
            'actions' => self::models(PublicContent::actions()->with('thumbnail')->get(), 'actions.show',
                fn ($m) => [Img::media($m->thumbnail)]),
            'ecosystem' => self::models(PublicContent::organizations()->with(['hero', 'logo'])->get(), 'ecosystem.show',
                fn ($m) => [Img::media($m->hero), Img::media($m->logo)]),
            'authors' => self::models(PublicContent::authors()->get(), 'passport',
                fn ($m) => [], fn ($m) => self::date($m->routes_updated_at) ?? $m->updated_at),
            'regions' => array_map(fn ($e) => collect($e)->except(['name', 'text', 'model'])->all(), Discovery::regions()),
            'collections' => array_map(fn ($e) => collect($e)->except(['name', 'text'])->all(), Discovery::collections()),
            'events' => self::models(Event::query()->public()->with('thumbnail')->orderByDesc('starts_at')->get(), 'events.show',
                fn ($m) => [Img::media($m->thumbnail)]),
            default => [],
        };
    }

    private static function models($items, string $routeName, callable $images, ?callable $lastmod = null): array
    {
        return PublicContent::indexable($items)->map(fn ($model) => [
            'urls' => self::localized($routeName, $model),
            'lastmod' => $lastmod ? $lastmod($model) : ($model->updated_at ?? $model->published_at),
            'images' => array_values(array_unique(array_filter($images($model)))),
        ])->all();
    }

    private static function pages(): array
    {
        $pageDate = fn (string $slug) => Page::where('slug', $slug)->where('status', 'published')->max('updated_at');
        $latest = fn ($query) => $query->reorder()->max('updated_at');

        $sections = [
            'home' => collect([
                $latest(PublicContent::routes()), $latest(PublicContent::guides()), $latest(PublicContent::actions()),
            ])->filter()->max(),
            'routes.index' => $latest(PublicContent::routes()),
            'refuges.index' => $latest(PublicContent::refuges()),
            'guides.index' => $latest(PublicContent::guides()),
            'actions.index' => $latest(PublicContent::actions()),
            'ecosystem.index' => $latest(PublicContent::organizations()),
            'events.index' => Event::query()->public()->max('updated_at'),
            'partners.index' => LocalPartner::query()->published()->max('updated_at'),
            'about' => $pageDate('about'),
            'contact' => $pageDate('contact'),
            'privacy' => $pageDate('privacy-policy-2'),
            'terms' => $pageDate('terms'),
            'developers' => null,
            'regions.index' => $latest(PublicContent::routes()),
            'collections.index' => $latest(PublicContent::routes()),
            'nearby' => null,
            'trips.plan' => null,
        ];

        return collect($sections)->map(fn ($date, $name) => [
            'urls' => self::localized($name),
            'lastmod' => self::date($date),
            'images' => [],
        ])->values()->all();
    }

    private static function localized(string $name, mixed $params = []): array
    {
        return collect(self::LOCALES)->mapWithKeys(fn ($l) => [$l => lroute($name, $params, $l)])->all();
    }

    private static function date(mixed $value): ?CarbonInterface
    {
        return $value ? Carbon::parse($value) : null;
    }

    private static function writer(): XMLWriter
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->startDocument('1.0', 'UTF-8');

        return $xml;
    }
}
