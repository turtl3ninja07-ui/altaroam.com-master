<?php

namespace App\Support\Partners;

use App\Mail\Notices\NoticeMail;
use App\Mail\Notices\PartnerInquiryReceived;
use App\Models\LocalPartner;
use App\Models\PartnerInquiry;
use App\Models\RouteRegion;
use Illuminate\Database\Eloquent\Builder;

/**
 * Local partners directory and "Become a partner" inquiries, shared by the web
 * /partners pages and the app API.
 */
class Partners
{
    /** Published partners, optionally of one category and serving one route region (directly or through its routes). */
    public static function directory(string $category = '', ?RouteRegion $region = null, string $regionSlug = ''): Builder
    {
        return LocalPartner::query()->published()
            ->with(['translations', 'logo', 'routeRegions.translations', 'refugeRegions.translations'])
            ->when($category !== '', fn (Builder $q) => $q->where('category', $category))
            ->when($regionSlug !== '', fn (Builder $q) => $q->where(function (Builder $q) use ($region) {
                $id = $region?->id ?? 0;
                // Serves the region directly, or one of its routes
                $q->whereHas('routeRegions', fn ($r) => $r->whereKey($id))
                    ->orWhereHas('routes', fn ($r) => $r->whereHas('regions', fn ($rr) => $rr->whereKey($id)));
            }));
    }

    /** "Become a partner" form rules. */
    public static function inquiryRules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'],
            'contact_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'url:http,https', 'max:500'],
            'category' => ['nullable', 'in:'.implode(',', LocalPartner::CATEGORIES)],
            'area' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:5000'],
            'consent' => ['accepted'],
        ];
    }

    /** Localised field names for the validation messages. */
    public static function inquiryAttributes(): array
    {
        return [
            'business_name' => __('partners.become.business_name'),
            'contact_name' => __('partners.become.contact_name'),
            'email' => __('partners.become.email'),
            'phone' => __('partners.become.phone'),
            'website' => __('partners.become.website'),
            'category' => __('partners.become.category'),
            'area' => __('partners.become.area'),
            'message' => __('partners.become.message'),
            'consent' => __('partners.become.consent_short'),
        ];
    }

    /** Stores a validated inquiry and emails the team. */
    public static function inquire(array $data, ?string $ip): PartnerInquiry
    {
        $inquiry = PartnerInquiry::create(collect($data)->except('consent')->map(fn ($v) => is_string($v) ? trim(strip_tags($v)) : $v)->all() + [
            'locale' => app()->getLocale(),
            'status' => 'new',
            'ip' => $ip,
        ]);

        NoticeMail::deliver(config('altaroam.contact_email'), new PartnerInquiryReceived($inquiry), 'el');

        return $inquiry;
    }

    /** Crawlers and link previews don't count as clicks. */
    public static function isBot(?string $userAgent): bool
    {
        return (bool) preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit/i', (string) $userAgent);
    }
}
