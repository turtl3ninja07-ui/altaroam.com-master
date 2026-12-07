<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\LocalPartner;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\Route;
use App\Models\RouteRegion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;

/**
 * Local partners (guides, outfitters, guesthouses, taverns, transport): listing,
 * where they appear (routes / refuges / regions), sponsored placement with
 * validity dates, and the outbound click counter.
 */
class LocalPartnerResource extends Resource
{
    public static string $model = LocalPartner::class;

    public static string $slug = 'partners';

    public static string $label = 'Τοπικοί συνεργάτες';

    public static string $singular = 'Συνεργάτης';

    public const CATEGORIES = [
        'guide' => 'Οδηγός βουνού', 'outfitter' => 'Εξοπλισμός', 'guesthouse' => 'Κατάλυμα',
        'tavern' => 'Ταβέρνα / φαγητό', 'transport' => 'Μεταφορές', 'other' => 'Άλλο',
    ];

    public function query(): Builder
    {
        return LocalPartner::query()->with('translations')
            ->withSum('clicks as clicks_total', 'clicks')
            ->withSum(['clicks as clicks_30d' => fn ($q) => $q->where('day', '>=', now()->subDays(30)->toDateString())], 'clicks');
    }

    public function searchable(): array
    {
        return ['name', 'location', 'email', 'website'];
    }

    public function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Κατάσταση', 'options' => static::statusOptions()],
            'category' => ['label' => 'Κατηγορία', 'options' => self::CATEGORIES],
            'sponsored' => ['label' => 'Χορηγία', 'options' => ['1' => 'Χορηγούμενοι', '0' => 'Χωρίς χορηγία']],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Όνομα', 'sortable' => true, 'link' => true],
            ['key' => 'category', 'label' => 'Κατηγορία', 'sortable' => true, 'value' => fn ($m) => self::CATEGORIES[$m->category] ?? $m->category],
            ['key' => 'sponsored', 'label' => 'Προβολή', 'value' => fn ($m) => $this->placement($m)],
            ['key' => 'clicks_total', 'label' => 'Κλικ (30 ημ. / σύνολο)', 'sortable' => true, 'value' => fn ($m) => (int) $m->clicks_30d.' / '.(int) $m->clicks_total],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->status)],
        ];
    }

    public function publicUrl(Model $model): ?string
    {
        return $model->status === 'published' ? route('partners.index', ['category' => $model->category]) : null;
    }

    public function fields(?Model $model): array
    {
        return [
            'Βασικά' => [
                Field::make('name', 'Όνομα')->required(),
                Field::make('slug', 'Slug')->half()->help('Κενό = αυτόματο από το όνομα.'),
                Field::make('status', 'Κατάσταση', 'select')->options(static::statusOptions())->required()->half(),
                Field::make('category', 'Κατηγορία', 'select')->options(self::CATEGORIES)->required()->half(),
                Field::make('sort', 'Σειρά', 'number')->half()->help('Μικρότερο = πρώτα (μετά τους χορηγούμενους και τους προβεβλημένους).'),
                Field::make('tagline', 'Σύντομη περιγραφή')->translatable()->rules(['max:255']),
                Field::make('description', 'Περιγραφή', 'textarea')->translatable()->rows(5),
                Field::make('logo_media_id', 'Λογότυπο', 'media'),
            ],
            'Επικοινωνία & τοποθεσία' => [
                Field::make('contact_name', 'Υπεύθυνος')->half(),
                Field::make('email', 'Email', 'email')->half(),
                Field::make('phone', 'Τηλέφωνο')->half()->rules(['max:50']),
                Field::make('website', 'Website', 'url')->half(),
                Field::make('location', 'Τοποθεσία')->translatable(),
                Field::make('latitude', 'Γεωγρ. πλάτος', 'decimal')->half()->rules(['between:-90,90']),
                Field::make('longitude', 'Γεωγρ. μήκος', 'decimal')->half()->rules(['between:-180,180']),
            ],
            'Προβολή & χορηγία' => [
                Field::make('featured', 'Προβεβλημένος (πριν από τους απλούς)', 'checkbox')->half(),
                Field::make('sponsored', 'Χορηγούμενη καταχώριση («Χορηγούμενο»)', 'checkbox')->half(),
                Field::make('sponsored_from', 'Χορηγία από', 'date')->half(),
                Field::make('sponsored_until', 'Χορηγία έως', 'date')->half()->help('Μετά από αυτή την ημερομηνία εμφανίζεται ως απλή καταχώριση.'),
                Field::make('admin_notes', 'Εσωτερικές σημειώσεις (συμφωνία, τιμή…)', 'textarea')->rows(3),
            ],
            'Πού εμφανίζεται' => [
                Field::make('route_ids', 'Διαδρομές', 'checkboxes')->relation('routes')
                    ->options(Route::query()->where('status', 'published')->orderBy('title')->pluck('title', 'id')->all()),
                Field::make('refuge_ids', 'Καταφύγια', 'checkboxes')->relation('refuges')
                    ->options(Refuge::query()->where('status', 'published')->orderBy('title')->pluck('title', 'id')->all()),
                Field::make('route_region_ids', 'Περιοχές διαδρομών', 'checkboxes')->relation('routeRegions')
                    ->options(RouteRegion::orderBy('name')->pluck('name', 'id')->all())->half(),
                Field::make('refuge_region_ids', 'Περιοχές καταφυγίων', 'checkboxes')->relation('refugeRegions')
                    ->options(RefugeRegion::orderBy('name')->pluck('name', 'id')->all())->half(),
            ],
            'Κλικ' => [
                Field::make('clicks', 'Εξερχόμενα κλικ', 'view')->view('admin.partners.clicks'),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return [
            'slug' => ['nullable', 'string', 'max:200', 'alpha_dash', Rule::unique('local_partners', 'slug')->ignore($model?->getKey())],
            'sponsored_until' => ['nullable', 'date', 'after_or_equal:sponsored_from'],
        ];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        $model->sort ??= 0;
    }

    private function placement(LocalPartner $partner): HtmlString
    {
        $parts = [];
        if ($partner->sponsored) {
            $parts[] = $partner->isSponsored()
                ? '<span class="a-badge bg-amber-100 text-amber-800">Χορηγούμενο</span>'
                : '<span class="a-badge bg-zinc-100 text-zinc-600">Χορηγία εκτός ημερομηνιών</span>';
        }
        if ($partner->featured) {
            $parts[] = '<span class="a-badge bg-sky-100 text-sky-800">Προβεβλημένος</span>';
        }

        return new HtmlString($parts ? implode(' ', $parts) : '—');
    }
}
