<?php

namespace App\Support\Discovery;

use App\Models\Route;
use App\Models\RouteRegion;
use App\Support\RoutePresenter;
use App\Support\Seo\Llms;
use App\Support\Seo\SeoPage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Extra JSON-LD blocks for the discovery pages, pushed to the layout's
 * "jsonld" stack next to the SeoPage graph (WebPage + BreadcrumbList).
 * Built in PHP because "@context" is a Blade directive.
 */
final class JsonLd
{
    /** Region page: TouristDestination + ItemList of its routes + FAQPage. */
    public static function region(RouteRegion $region, Collection $routes, array $faq, ?string $image = null): string
    {
        $url = url()->current();
        $name = (string) $region->tr('name');
        $graph = [
            array_filter([
                '@type' => 'TouristDestination',
                '@id' => $url.'#destination',
                'name' => $name,
                'url' => $url,
                'description' => self::text($region->tr('seo_description') ?: $region->tr('intro') ?: $region->tr('description')),
                'image' => $image,
                'touristType' => 'Hikers',
                'containedInPlace' => ['@type' => 'Country', 'name' => 'Greece'],
                'includesAttraction' => $routes->take(20)->map(fn (Route $r) => ['@type' => 'TouristAttraction', '@id' => lroute('routes.show', $r).'#trail', 'name' => RoutePresenter::title($r->tr('title'))])->values()->all() ?: null,
            ]),
            self::itemList($url, $routes),
        ];
        if ($faq) {
            $graph[] = self::faqPage($url, $faq);
        }

        return SeoPage::encode(['@'.'context' => 'https://schema.org', '@graph' => array_values(array_filter($graph))]);
    }

    /** Collection page: ItemList of its routes. */
    public static function collection(Collection $routes): string
    {
        return SeoPage::encode(['@'.'context' => 'https://schema.org'] + (self::itemList(url()->current(), $routes) ?? ['@type' => 'ItemList', 'itemListElement' => []]));
    }

    public static function faqPage(string $url, array $faq): array
    {
        return [
            '@type' => 'FAQPage',
            '@id' => $url.'#faq',
            'mainEntity' => array_map(fn ($item) => [
                '@type' => 'Question',
                'name' => $item['q'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
            ], $faq),
        ];
    }

    private static function itemList(string $url, Collection $routes): ?array
    {
        if ($routes->isEmpty()) {
            return null;
        }

        return [
            '@type' => 'ItemList',
            '@id' => $url.'#routes',
            'numberOfItems' => $routes->count(),
            'itemListElement' => $routes->values()->map(fn (Route $r, int $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'url' => lroute('routes.show', $r),
                'name' => RoutePresenter::title($r->tr('title')),
            ])->all(),
        ];
    }

    private static function text(mixed $html): ?string
    {
        $text = Llms::plain($html);

        return $text === '' ? null : Str::limit($text, 300);
    }
}
