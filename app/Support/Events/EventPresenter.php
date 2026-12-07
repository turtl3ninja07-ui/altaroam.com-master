<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Support\Community\Img;
use App\Support\Seo\Llms;
use App\Support\Seo\SeoPage;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/** Formatting, iCalendar export and schema.org Event JSON-LD for events. */
class EventPresenter
{
    public const TIMEZONE = 'Europe/Athens';

    public static function local(CarbonInterface $date): CarbonInterface
    {
        return $date->copy()->setTimezone(self::TIMEZONE)->locale(app()->getLocale());
    }

    /** "Σάββατο 12 Δεκεμβρίου 2026 · 09:00–15:00" */
    public static function when(Event $event): string
    {
        $start = self::local($event->starts_at);
        $text = $start->isoFormat('dddd D MMMM YYYY · HH:mm');
        if ($event->ends_at) {
            $end = self::local($event->ends_at);
            $text .= $end->isSameDay($start) ? '–'.$end->format('H:i') : ' – '.$end->isoFormat('D MMMM YYYY HH:mm');
        }

        return $text;
    }

    public static function endsAt(Event $event): CarbonInterface
    {
        return $event->ends_at ?? $event->starts_at->copy()->addHours(3);
    }

    public static function location(Event $event): ?string
    {
        return $event->tr('meeting_point') ?: $event->route?->tr('title');
    }

    /** RFC 5545 calendar file with one VEVENT (times in UTC). */
    public static function ics(Event $event): string
    {
        $fmt = fn (CarbonInterface $d) => $d->copy()->utc()->format('Ymd\THis\Z');
        $url = lroute('events.show', $event);
        $description = trim(Str::limit(Llms::plain((string) ($event->tr('excerpt') ?: $event->tr('body'))), 600)."\n\n".$url);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//AltaRoam//Events//'.Str::upper(app()->getLocale()),
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:event-'.$event->id.'@'.(parse_url(url('/'), PHP_URL_HOST) ?: 'altaroam.com'),
            'DTSTAMP:'.$fmt(now()),
            'DTSTART:'.$fmt($event->starts_at),
            'DTEND:'.$fmt(self::endsAt($event)),
            'SUMMARY:'.self::escape($event->tr('title')),
            'DESCRIPTION:'.self::escape($description),
            'URL:'.$url,
            'STATUS:'.($event->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
        ];
        if ($location = self::location($event)) {
            $lines[] = 'LOCATION:'.self::escape($location);
        }
        if ($event->latitude !== null && $event->longitude !== null) {
            $lines[] = sprintf('GEO:%.6F;%.6F', $event->latitude, $event->longitude);
        }
        if ($event->organization) {
            $lines[] = 'ORGANIZER;CN='.self::escape($event->organization->tr('title')).':mailto:'.($event->contact_email ?: 'noreply@'.(parse_url(url('/'), PHP_URL_HOST) ?: 'altaroam.com'));
        }
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines))."\r\n";
    }

    /** Google Calendar "add event" link. */
    public static function googleCalendarUrl(Event $event): string
    {
        $fmt = fn (CarbonInterface $d) => $d->copy()->utc()->format('Ymd\THis\Z');

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $event->tr('title'),
            'dates' => $fmt($event->starts_at).'/'.$fmt(self::endsAt($event)),
            'details' => lroute('events.show', $event),
            'location' => self::location($event) ?? '',
        ]);
    }

    /** schema.org Event node, as a ready <script type="application/ld+json"> block. */
    public static function jsonLd(Event $event): string
    {
        $url = lroute('events.show', $event);
        $location = self::location($event);
        $node = array_filter([
            '@'.'context' => 'https://schema.org',
            '@type' => 'Event',
            '@id' => $url.'#event',
            'name' => $event->tr('title'),
            'description' => Str::limit(Llms::plain((string) ($event->tr('excerpt') ?: $event->tr('body'))), 300) ?: null,
            'url' => $url,
            'startDate' => self::local($event->starts_at)->toIso8601String(),
            'endDate' => self::local(self::endsAt($event))->toIso8601String(),
            'eventStatus' => 'https://schema.org/'.($event->status === 'cancelled' ? 'EventCancelled' : 'EventScheduled'),
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'inLanguage' => app()->getLocale(),
            'image' => Img::media($event->thumbnail) ?: null,
            'location' => array_filter([
                '@type' => 'Place',
                'name' => $location ?: 'Greece',
                'address' => array_filter([
                    '@type' => 'PostalAddress',
                    'addressRegion' => $event->region?->tr('name'),
                    'addressCountry' => 'GR',
                ]),
                'geo' => $event->latitude !== null && $event->longitude !== null
                    ? ['@type' => 'GeoCoordinates', 'latitude' => $event->latitude, 'longitude' => $event->longitude]
                    : null,
            ]),
            'organizer' => $event->organization
                ? ['@type' => 'Organization', 'name' => $event->organization->tr('title'), 'url' => lroute('ecosystem.show', $event->organization)]
                : ['@type' => 'Organization', 'name' => 'AltaRoam', 'url' => lroute('home')],
            'maximumAttendeeCapacity' => $event->capacity ?: null,
            'remainingAttendeeCapacity' => $event->capacity ? $event->spotsLeft() : null,
            'isAccessibleForFree' => true,
            'offers' => [
                '@type' => 'Offer',
                'price' => 0,
                'priceCurrency' => 'EUR',
                'url' => $url,
                'availability' => 'https://schema.org/'.($event->isFull() ? 'SoldOut' : 'InStock'),
                'validFrom' => self::local($event->created_at ?? now())->toIso8601String(),
            ],
        ], fn ($v) => $v !== null && $v !== []);

        return SeoPage::encode($node);
    }

    private static function escape(?string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], (string) $text);
    }

    /** Lines longer than 75 octets are folded (continuation lines start with a space). */
    private static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = [];
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > ($out ? 74 : 75)) {
                $out[] = $current;
                $current = '';
            }
            $current .= $char;
        }
        $out[] = $current;

        return implode("\r\n ", $out);
    }
}
