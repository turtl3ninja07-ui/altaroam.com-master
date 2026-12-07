<?php

namespace App\Support\Seo;

use App\Models\Action;
use App\Models\Guide;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\Route;
use App\Support\RoutePresenter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * llms.txt / llms-full.txt (https://llmstxt.org). Headings and labels are in
 * English (lang/en/seo.php) for the widest reach; content is the Greek
 * original with the English translation alongside where one exists.
 */
class Llms
{
    public static function summary(): string
    {
        return SeoCache::remember('llms:summary', function () {
            $out = self::header();

            $sections = [
                'routes' => [PublicContent::routes()->with(['translations', 'regions.translations'])->get(), 'routes.show', fn (Route $r) => self::routeLine($r)],
                'refuges' => [PublicContent::refuges()->with(['translations', 'region'])->get(), 'refuges.show', fn (Refuge $r) => self::refugeLine($r)],
                'guides' => [PublicContent::guides()->with('translations')->get(), 'guides.show', fn (Guide $g) => self::oneLine($g, ['seo_description', 'subtitle', 'excerpt'])],
                'actions' => [PublicContent::actions()->with('translations')->get(), 'actions.show', fn (Action $a) => self::actionLine($a)],
                'ecosystem' => [PublicContent::organizations()->with('translations')->get(), 'ecosystem.show', fn (Organization $o) => self::oneLine($o, ['subtitle', 'mission', 'location'])],
            ];

            foreach ($sections as $key => [$items, $routeName, $describe]) {
                $items = PublicContent::indexable($items);
                if ($items->isEmpty()) {
                    continue;
                }
                $out[] = '## '.self::t("sections.{$key}");
                $out[] = '';
                foreach ($items as $item) {
                    $out[] = '- ['.self::title($item).']('.lroute($routeName, $item, 'el').'): '.$describe($item);
                }
                $out[] = '';
            }

            // Discovery: region landing pages and seasonal collections
            foreach (['regions' => Discovery::regions(), 'collections' => Discovery::collections()] as $key => $entries) {
                if ($entries === []) {
                    continue;
                }
                $out[] = '## '.self::t("sections.{$key}");
                $out[] = '';
                foreach ($entries as $entry) {
                    $out[] = '- ['.$entry['name'].']('.$entry['urls']['el'].'): '.$entry['text'].' English: '.$entry['urls']['en'];
                }
                $out[] = '';
            }

            $out[] = '## '.self::t('sections.pages');
            $out[] = '';
            foreach (['home', 'routes.index', 'refuges.index', 'guides.index', 'actions.index', 'ecosystem.index', 'about', 'contact', 'developers'] as $name) {
                $label = self::t('pages.'.str_replace('.index', '', $name));
                $out[] = "- [{$label}](".lroute($name, [], 'el').'): '.self::t('pages_text.'.str_replace('.index', '', $name)).' English: '.lroute($name, [], 'en');
            }
            foreach (['regions' => 'regions.index', 'collections' => 'collections.index', 'nearby' => 'nearby', 'planner' => 'trips.plan'] as $key => $name) {
                $out[] = '- ['.self::t("pages.{$key}").']('.lroute($name, [], 'el').'): '.self::t("pages_text.{$key}").' English: '.lroute($name, [], 'en');
            }
            $out[] = '';
            $out[] = '## Optional';
            $out[] = '';
            $out[] = '- [llms-full.txt]('.url('llms-full.txt').'): '.self::t('full_link');
            $out[] = '- [Sitemap]('.url('sitemap.xml').'): '.self::t('sitemap_link');
            $out[] = '- [Open data API]('.url('api/v1').'): '.self::t('api_link');
            $out[] = '- ['.self::t('pages.privacy').']('.lroute('privacy', [], 'el').')';
            $out[] = '- ['.self::t('pages.terms').']('.lroute('terms', [], 'el').')';

            return implode("\n", $out)."\n";
        });
    }

    public static function full(): string
    {
        return SeoCache::remember('llms:full', function () {
            $out = self::header();

            $routes = PublicContent::indexable(PublicContent::routes()->with(['translations', 'regions.translations', 'activities'])->get());
            if ($routes->isNotEmpty()) {
                $out[] = '## '.self::t('sections.routes');
                $out[] = '';
                foreach ($routes as $route) {
                    array_push($out, ...self::routeBlock($route));
                }
            }

            $refuges = PublicContent::indexable(PublicContent::refuges()->with(['translations', 'region'])->get());
            if ($refuges->isNotEmpty()) {
                $out[] = '## '.self::t('sections.refuges');
                $out[] = '';
                foreach ($refuges as $refuge) {
                    array_push($out, ...self::refugeBlock($refuge));
                }
            }

            $regions = Discovery::regions();
            if ($regions !== []) {
                $out[] = '## '.self::t('sections.regions');
                $out[] = '';
                foreach ($regions as $entry) {
                    array_push($out, '### '.$entry['name'], '', 'URL: '.$entry['urls']['el'].' (English: '.$entry['urls']['en'].')', '', $entry['text'], '');
                    foreach (['intro', 'best_season', 'getting_there'] as $field) {
                        array_push($out, ...self::textSection($entry['model'], $field));
                    }
                }
            }

            $guides = PublicContent::indexable(PublicContent::guides()->with(['translations', 'sections.translations', 'author'])->get());
            if ($guides->isNotEmpty()) {
                $out[] = '## '.self::t('sections.guides');
                $out[] = '';
                foreach ($guides as $guide) {
                    array_push($out, ...self::guideBlock($guide));
                }
            }

            $actions = PublicContent::indexable(PublicContent::actions()->with('translations')->get());
            if ($actions->isNotEmpty()) {
                $out[] = '## '.self::t('sections.actions');
                $out[] = '';
                foreach ($actions as $action) {
                    array_push($out, ...self::actionBlock($action));
                }
            }

            $orgs = PublicContent::indexable(PublicContent::organizations()->with(['translations', 'types'])->get());
            if ($orgs->isNotEmpty()) {
                $out[] = '## '.self::t('sections.ecosystem');
                $out[] = '';
                foreach ($orgs as $org) {
                    array_push($out, ...self::organizationBlock($org));
                }
            }

            return rtrim(implode("\n", $out))."\n";
        });
    }

    private static function header(): array
    {
        return [
            '# AltaRoam',
            '',
            '> '.self::t('summary'),
            '',
            self::t('details', ['url' => url('/'), 'en' => url('/en/')]),
            '',
        ];
    }

    // ---- llms.txt one-liners ------------------------------------------------

    private static function routeLine(Route $route): string
    {
        $parts = array_filter([
            $route->regions->map(fn ($r) => $r->tr('name', 'el'))->implode(', '),
            $route->distance_km ? rtrim(rtrim(number_format($route->distance_km, 1, '.', ''), '0'), '.').' km' : null,
            $route->ascent_m ? "+{$route->ascent_m} m" : null,
            $route->difficulty ? self::t("difficulty.{$route->difficulty}") : null,
        ]);
        $summary = self::oneLine($route, ['seo_description', 'overview', 'excerpt', 'description']);

        return implode(' · ', $parts).($summary !== '' ? ($parts ? '. ' : '').$summary : '');
    }

    private static function refugeLine(Refuge $refuge): string
    {
        return implode(' · ', array_filter([
            $refuge->mountain ? self::t('labels.mountain').': '.self::plain($refuge->mountain) : null,
            $refuge->region?->name ?? $refuge->region_name,
            $refuge->elevation_m ? "{$refuge->elevation_m} m" : null,
            filled($refuge->beds_raw) ? self::t('labels.beds').': '.self::plain($refuge->beds_raw) : null,
        ]));
    }

    private static function actionLine(Action $action): string
    {
        $parts = array_filter([
            $action->starts_on?->toDateString(),
            self::plain($action->location),
        ]);

        return implode(' · ', $parts).(($s = self::oneLine($action, ['seo_description', 'subtitle', 'excerpt'])) !== '' ? '. '.$s : '');
    }

    private static function oneLine(Model $model, array $fields): string
    {
        foreach ($fields as $field) {
            $text = self::plain($model->tr($field, 'el'));
            if ($text !== '') {
                return Str::limit($text, 180);
            }
        }

        return '';
    }

    // ---- llms-full.txt blocks -----------------------------------------------

    private static function routeBlock(Route $route): array
    {
        $out = ['### '.self::title($route), '', 'URL: '.lroute('routes.show', $route, 'el').' (English: '.lroute('routes.show', $route, 'en').')', ''];
        $stats = array_filter([
            'region' => $route->regions->map(fn ($r) => $r->tr('name', 'el'))->implode(', '),
            'distance' => $route->distance_km ? rtrim(rtrim(number_format($route->distance_km, 2, '.', ''), '0'), '.').' km' : self::plain($route->distance_raw),
            'duration' => self::plain($route->duration_raw),
            'elevation_gain' => $route->ascent_m ? "{$route->ascent_m} m" : self::plain($route->elevation_raw),
            'descent' => $route->descent_m ? "{$route->descent_m} m" : null,
            'max_altitude' => $route->max_altitude_m ? "{$route->max_altitude_m} m" : null,
            'difficulty' => $route->difficulty ? self::t("difficulty.{$route->difficulty}") : self::plain($route->difficulty_raw),
            'route_type' => self::bilingual($route, 'route_type'),
            'season' => self::bilingual($route, 'season'),
            'location' => self::bilingual($route, 'location'),
            'start_point' => self::bilingual($route, 'start_point'),
            'end_point' => self::bilingual($route, 'end_point'),
            'activities' => $route->activities->pluck('name')->implode(', '),
            'format' => $route->format === 'multi_day' ? self::t('labels.multi_day', ['days' => $route->total_days ?: '?']) : null,
            'trail_status' => $route->trail_status !== 'unknown' ? $route->trail_status : null,
            'last_verified' => $route->last_verified_at?->toDateString(),
            'start_coordinates' => $route->start_lat && $route->start_lng ? "{$route->start_lat}, {$route->start_lng}" : null,
        ], 'filled');
        foreach ($stats as $key => $value) {
            $out[] = '- '.self::t("labels.{$key}").': '.$value;
        }
        $out[] = '';

        foreach (['overview', 'description', 'highlights', 'tips', 'gear', 'attention', 'extra_info'] as $field) {
            array_push($out, ...self::textSection($route, $field));
        }

        return $out;
    }

    private static function refugeBlock(Refuge $refuge): array
    {
        $out = ['### '.self::title($refuge), '', 'URL: '.lroute('refuges.show', $refuge, 'el').' (English: '.lroute('refuges.show', $refuge, 'en').')', ''];
        $stats = array_filter([
            'mountain' => self::bilingual($refuge, 'mountain'),
            'region' => $refuge->region?->name ?? $refuge->region_name,
            'location' => self::bilingual($refuge, 'location'),
            'altitude' => $refuge->elevation_m ? "{$refuge->elevation_m} m" : self::plain($refuge->elevation_raw),
            'beds' => self::plain($refuge->beds_raw),
            'status' => self::bilingual($refuge, 'notes'),
            'contact' => self::plain($refuge->contact_info),
            'coordinates' => $refuge->latitude && $refuge->longitude ? "{$refuge->latitude}, {$refuge->longitude}" : null,
        ], 'filled');
        foreach ($stats as $key => $value) {
            $out[] = '- '.self::t("labels.{$key}").': '.$value;
        }
        $out[] = '';
        array_push($out, ...self::textSection($refuge, 'body'));

        return $out;
    }

    private static function guideBlock(Guide $guide): array
    {
        $out = ['### '.self::title($guide), '', 'URL: '.lroute('guides.show', $guide, 'el').' (English: '.lroute('guides.show', $guide, 'en').')', ''];
        $meta = array_filter([
            'author' => $guide->author?->display_name ?: $guide->author?->username,
            'published' => ($guide->published_at ?? $guide->created_at)?->toDateString(),
            'category' => $guide->category,
        ], 'filled');
        foreach ($meta as $key => $value) {
            $out[] = '- '.self::t("labels.{$key}").': '.$value;
        }
        $out[] = '';
        foreach (['subtitle', 'excerpt', 'body'] as $field) {
            array_push($out, ...self::textSection($guide, $field));
        }
        foreach ($guide->sections as $section) {
            $title = self::plain($section->tr('title', 'el'));
            $en = self::plain($section->translationFor('en', 'title'));
            $out[] = '#### '.($title ?: self::t('labels.section')).($en && $en !== $title ? " ({$en})" : '');
            $out[] = '';
            foreach (['content', 'box_content'] as $field) {
                if (($text = self::plain($section->tr($field, 'el'))) !== '') {
                    $out[] = $text;
                    $out[] = '';
                }
                if (($text = self::plain($section->translationFor('en', $field))) !== '') {
                    $out[] = 'English: '.$text;
                    $out[] = '';
                }
            }
        }

        return $out;
    }

    private static function actionBlock(Action $action): array
    {
        $out = ['### '.self::title($action), '', 'URL: '.lroute('actions.show', $action, 'el').' (English: '.lroute('actions.show', $action, 'en').')', ''];
        $meta = array_filter([
            'type' => $action->type ? self::t('action_types.'.$action->type) : null,
            'date' => $action->starts_on?->toDateString() ?? self::bilingual($action, 'date_label'),
            'location' => self::bilingual($action, 'location'),
            'participants' => self::bilingual($action, 'participants'),
            'duration' => self::bilingual($action, 'duration'),
            'level' => self::bilingual($action, 'level'),
            'partner' => self::plain($action->partner_name),
        ], 'filled');
        foreach ($meta as $key => $value) {
            $out[] = '- '.self::t("labels.{$key}").': '.$value;
        }
        $out[] = '';
        foreach (['subtitle', 'excerpt', 'intro', 'learnings', 'takeaway'] as $field) {
            array_push($out, ...self::textSection($action, $field));
        }

        return $out;
    }

    private static function organizationBlock(Organization $org): array
    {
        $out = ['### '.self::title($org), '', 'URL: '.lroute('ecosystem.show', $org, 'el').' (English: '.lroute('ecosystem.show', $org, 'en').')', ''];
        $meta = array_filter([
            'type' => $org->types->pluck('name')->implode(', '),
            'location' => self::bilingual($org, 'location'),
            'since' => $org->since,
            'website' => $org->website_url,
        ], 'filled');
        foreach ($meta as $key => $value) {
            $out[] = '- '.self::t("labels.{$key}").': '.$value;
        }
        $out[] = '';
        foreach (['subtitle', 'mission', 'vision', 'body'] as $field) {
            array_push($out, ...self::textSection($org, $field));
        }

        return $out;
    }

    // ---- helpers ------------------------------------------------------------

    /** "Greek (English)" title. */
    private static function title(Model $model): string
    {
        $el = RoutePresenter::title(self::plain($model->tr('title', 'el')));
        $en = self::plain($model->translationFor('en', 'title'));

        return str_replace(['[', ']'], ['(', ')'], $el.($en && $en !== $el ? " ({$en})" : ''));
    }

    private static function bilingual(Model $model, string $field): ?string
    {
        $el = self::plain($model->tr($field, 'el'));
        $en = self::plain($model->translationFor('en', $field));
        if ($el === '' && $en === '') {
            return null;
        }

        return $el !== '' ? $el.($en !== '' && $en !== $el ? " / {$en}" : '') : $en;
    }

    private static function textSection(Model $model, string $field): array
    {
        $el = self::plain($model->tr($field, 'el'), keepParagraphs: true);
        $en = self::plain($model->translationFor('en', $field), keepParagraphs: true);
        if ($el === '' && $en === '') {
            return [];
        }
        $out = ['#### '.self::t("fields.{$field}"), ''];
        if ($el !== '') {
            $out[] = $el;
            $out[] = '';
        }
        if ($en !== '' && $en !== $el) {
            $out[] = 'English: '.$en;
            $out[] = '';
        }

        return $out;
    }

    /** HTML → plain text; paragraphs kept as blank lines when asked. */
    public static function plain(mixed $html, bool $keepParagraphs = false): string
    {
        $text = (string) $html;
        if ($text === '') {
            return '';
        }
        $text = preg_replace('#<(script|style)\b.*?</\1>#is', '', $text);
        $text = preg_replace('#<li\b[^>]*>#i', "\n- ", $text);
        $text = preg_replace('#<br\s*/?>|</(p|div|h[1-6]|li|ul|ol|tr|blockquote)>#i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);

        if (! $keepParagraphs) {
            return trim(preg_replace('/\s+/u', ' ', $text));
        }
        $lines = array_map(fn ($l) => trim(preg_replace('/[ \t]+/u', ' ', $l)), preg_split('/\R/u', $text));

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    private static function t(string $key, array $replace = []): string
    {
        return __("seo.llms.{$key}", $replace, 'en');
    }
}
