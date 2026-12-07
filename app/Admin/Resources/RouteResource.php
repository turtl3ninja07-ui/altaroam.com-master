<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Support\Gallery;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Models\RouteStage;
use App\Models\User;
use App\Support\Dashboard\RouteForm;
use App\Support\Dashboard\Uploads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Routes: all fields incl. Trail Passport/authority (A.6, G.5), multi-day stages
 * with verification (H), partners, timeline, certifications, gallery, GPX.
 *
 * Status workflow (A.8): draft → pending → published; approve / reject (back to
 * draft with a reason, author notified) / unpublish.
 */
class RouteResource extends ContentResource
{
    public static string $model = Route::class;

    public static string $slug = 'routes';

    public static string $label = 'Διαδρομές';

    public static string $singular = 'Διαδρομή';

    protected string $publicRoute = 'routes.show';

    protected string $publicParam = 'trail';

    public ?string $asideView = 'admin.routes.aside';

    public const STATUSES = ['draft' => 'Πρόχειρο', 'pending' => 'Προς έλεγχο', 'published' => 'Δημοσιευμένο'];

    public const SOURCES = [
        'community' => '👤 Community Route — Καταχώριση από μέλος της κοινότητας.',
        'official' => '🤝 Official Partner — Επίσημα συνδεδεμένη με φορέα ή δίκτυο.',
        'certified' => '🏅 Certified Route — Με τεκμηριωμένη επίσημη πιστοποίηση.',
    ];

    public const DIFFICULTIES = ['easy' => 'Εύκολο', 'moderate' => 'Μέτριο', 'hard' => 'Δύσκολο'];

    public const TRAIL_STATUS = ['unknown' => 'Άγνωστο', 'development' => 'Σε ανάπτυξη', 'open' => 'Ανοιχτό', 'partially_open' => 'Μερικώς ανοιχτό', 'closed' => 'Κλειστό', 'seasonal' => 'Εποχικό'];

    public const TRAIL_CONDITION = ['unknown' => 'Άγνωστη', 'excellent' => 'Εξαιρετική', 'good' => 'Καλή', 'fair' => 'Μέτρια', 'difficult' => 'Δύσκολη', 'dangerous' => 'Επικίνδυνη'];

    public const TRAIL_MARKING = ['unknown' => 'Άγνωστη', 'excellent' => 'Εξαιρετική', 'good' => 'Καλή', 'missing' => 'Ελλιπής', 'maintenance' => 'Σε συντήρηση', 'none' => 'Καμία'];

    public const DATA_QUALITY = [
        'official_gpx' => 'Επίσημο GPX', 'official_description' => 'Επίσημη περιγραφή', 'official_photos' => 'Επίσημες φωτογραφίες',
        'field_verified' => 'Επιτόπιος έλεγχος', 'managed_trail' => 'Διαχειριζόμενο μονοπάτι', 'official_source' => 'Επίσημη πηγή',
        'certified' => 'Πιστοποιημένο', 'community_confirmed' => 'Επιβεβαίωση κοινότητας',
    ];

    public const CERTIFICATION_TYPES = ['green_flag' => 'Green Flag Trail', 'lqt' => 'Leading Quality Trails – Best of Europe', 'national' => 'Εθνικό / επίσημο δίκτυο', 'other' => 'Άλλο'];

    public const VERIFICATION = ['verified' => 'Verified', 'partially_verified' => 'Partially Verified', 'unverified' => 'Unverified', 'community' => 'Community'];

    public static function statusOptions(): array
    {
        return self::STATUSES;
    }

    public function query(): Builder
    {
        return Route::query()->with('author', 'regions', 'translations');
    }

    public function searchable(): array
    {
        return ['title', 'slug', 'location', 'id'];
    }

    public function defaultSort(): array
    {
        return ['updated_at', 'desc'];
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Κατάσταση', 'options' => self::STATUSES],
            'region' => [
                'label' => 'Περιοχή',
                'options' => RouteRegion::orderBy('name')->pluck('name', 'id')->all(),
                'apply' => fn (Builder $q, $v) => $q->whereHas('regions', fn ($r) => $r->whereKey($v)),
            ],
            'source' => ['label' => 'Πηγή', 'options' => ['community' => 'Community', 'official' => 'Official', 'certified' => 'Certified']],
            'difficulty' => ['label' => 'Δυσκολία', 'options' => self::DIFFICULTIES],
            'format' => ['label' => 'Μορφή', 'options' => ['single' => 'Μονοήμερη', 'multi_day' => 'Πολυήμερη']],
            // Drafts created by altaroam:osm-trails (meta.import.source = osm)
            'origin' => [
                'label' => 'Προέλευση',
                'options' => ['osm' => 'OSM πρόχειρα'],
                'apply' => fn (Builder $q, $v) => $v === 'osm' ? $q->where('meta->import->source', 'osm') : $q,
            ],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'author.display_name', 'label' => 'Συντάκτης'],
            ['key' => 'regions', 'label' => 'Περιοχή', 'value' => fn ($m) => $m->regions->pluck('name')->implode(', ')],
            ['key' => 'source', 'label' => 'Πηγή', 'sortable' => true, 'value' => fn ($m) => ($m->meta['import']['source'] ?? null) === 'osm'
                ? new HtmlString(e($m->source).' <span class="a-badge bg-sky-100 text-sky-800" title="OpenStreetMap relation '.(int) ($m->meta['import']['osm_relation'] ?? 0).'">OSM</span>')
                : $m->source],
            ['key' => 'distance_km', 'label' => 'km', 'sortable' => true],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->status)],
            ['key' => 'updated_at', 'label' => 'Ενημέρωση', 'sortable' => true],
        ];
    }

    public function fields(?Model $model): array
    {
        $orgs = Organization::orderBy('title')->pluck('title', 'id')->all();

        return [
            'Βασικά' => [
                Field::make('title', 'Τίτλος διαδρομής')->required()->translatable(),
                $this->slugField(),
                $this->statusField(),
                Field::make('user_id', 'Συντάκτης', 'select')->options(User::orderBy('display_name')->pluck('display_name', 'id')->all())->half(),
                Field::make('primary_activity', 'Κύρια δραστηριότητα', 'select')->options(Activity::orderBy('id')->pluck('name', 'slug')->all())->half(),
                Field::make('activities', 'Δραστηριότητες', 'checkboxes')->relation('activities')->options(Activity::orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())->half(),
                Field::make('regions', 'Περιοχές', 'checkboxes')->relation('regions')->options(RouteRegion::orderBy('name')->pluck('name', 'id')->all())->half(),
                Field::make('thumbnail_media_id', 'Κεντρική εικόνα', 'media'),
                Field::make('excerpt', 'Excerpt', 'textarea')->translatable()->rows(2),
            ],
            'Στατιστικά' => [
                Field::make('distance_raw', 'Απόσταση (κείμενο)')->translatable()->third()->placeholder('π.χ. 8.5 km'),
                Field::make('distance_km', 'Απόσταση (km)', 'decimal')->third(),
                Field::make('duration_raw', 'Διάρκεια (κείμενο)')->translatable()->third()->placeholder('π.χ. 3 ώρες'),
                Field::make('duration_minutes', 'Διάρκεια (λεπτά)', 'number')->third(),
                Field::make('elevation_raw', 'Υψομετρικά (κείμενο)')->translatable()->third()->placeholder('π.χ. +650m'),
                Field::make('ascent_m', 'Ανάβαση (μ)', 'number')->third(),
                Field::make('descent_m', 'Κατάβαση (μ)', 'number')->third(),
                Field::make('max_altitude_m', 'Μέγ. υψόμετρο (μ)', 'number')->third(),
                Field::make('difficulty', 'Δυσκολία', 'select')->options(self::DIFFICULTIES)->third(),
                Field::make('season', 'Εποχή')->translatable()->half()->placeholder('π.χ. Άνοιξη - Φθινόπωρο'),
                Field::make('route_type', 'Τύπος διαδρομής')->translatable()->half()->placeholder('Κυκλική / Γραμμική'),
                Field::make('suitable_for', 'Κατάλληλο για')->translatable()->half(),
            ],
            'Περιεχόμενο' => [
                Field::make('overview', 'Σύντομη περιγραφή', 'textarea')->translatable()->rows(3),
                Field::make('description', 'Πλήρης περιγραφή', 'textarea')->translatable()->rows(8),
                Field::make('highlights', 'Highlights (ένα ανά γραμμή)', 'textarea')->translatable(),
                Field::make('tips', 'Tips / Οδηγίες', 'textarea')->translatable(),
                Field::make('gear', 'Εξοπλισμός', 'textarea')->translatable(),
                Field::make('attention', 'Προσοχή', 'textarea')->translatable(),
                Field::make('extra_info', 'Επιπλέον πληροφορίες', 'textarea')->translatable(),
                Field::make('social_posts', 'Social links (ένα ανά γραμμή)', 'lines')->virtual()->value(fn ($m) => implode("\n", (array) ($m?->social_links['posts'] ?? [])))->help('Instagram / TikTok / YouTube / Facebook.'),
                Field::make('social_videos', 'Video links (ένα ανά γραμμή)', 'lines')->virtual()->value(fn ($m) => implode("\n", (array) ($m?->social_links['videos'] ?? []))),
            ],
            'Τοποθεσία & πρόσβαση' => [
                Field::make('location', 'Περιοχή / Τοποθεσία')->translatable(),
                Field::make('start_point', 'Αφετηρία')->translatable()->half()->placeholder('lat, lon'),
                Field::make('end_point', 'Τερματισμός')->translatable()->half()->placeholder('lat, lon'),
                Field::make('start_lat', 'Αφετηρία lat', 'decimal')->rules(['between:-90,90'])->third(),
                Field::make('start_lng', 'Αφετηρία lng', 'decimal')->rules(['between:-180,180'])->third(),
                Field::make('parking_name', 'Parking')->translatable()->third(),
                Field::make('parking_lat', 'Parking lat', 'decimal')->rules(['between:-90,90'])->third(),
                Field::make('parking_lng', 'Parking lng', 'decimal')->rules(['between:-180,180'])->third(),
                Field::make('last_car_point', 'Τελευταίο σημείο με αυτοκίνητο')->translatable()->third(),
                Field::make('access_type', 'Τύπος πρόσβασης')->translatable()->half(),
                Field::make('access_road', 'Δρόμος πρόσβασης')->translatable()->half(),
            ],
            'Χάρτης & GPX' => [
                Field::make('wikiloc_embed_raw', 'Wikiloc URL / embed', 'textarea')->rows(2)->placeholder('https://www.wikiloc.com/hiking-trails/xxxxx-205933942'),
                Field::make('wikiloc_id', 'Wikiloc ID', 'number')->third(),
                Field::make('gpx', 'GPX', 'view')->view('admin.routes.gpx'),
            ],
            'Gallery' => [
                Field::make('gallery', 'Εικόνες', 'view')->view('admin.partials.gallery-field', ['urls' => $model?->gallery->pluck('url')->all() ?? []]),
            ],
            'Trail Passport / Official Trail Experience' => [
                Field::make('source', 'Επίπεδο διαδρομής', 'radio')->options(self::SOURCES)->required(),
                Field::make('trail_status', '01 Κατάσταση μονοπατιού', 'select')->options(self::TRAIL_STATUS)->required()->third(),
                Field::make('trail_condition', 'Κατάσταση εδάφους', 'select')->options(self::TRAIL_CONDITION)->required()->third(),
                Field::make('trail_marking', 'Σήμανση', 'select')->options(self::TRAIL_MARKING)->required()->third(),
                Field::make('last_inspection_at', 'Τελευταία επιθεώρηση', 'date')->third(),
                Field::make('last_maintenance_at', 'Τελευταία συντήρηση', 'date')->third(),
                Field::make('next_inspection_at', 'Επόμενη επιθεώρηση', 'date')->third(),
                Field::make('trail_warning', 'Προειδοποίηση', 'textarea')->translatable()->rows(2),
                Field::make('data_quality', '02 Ποιότητα δεδομένων', 'checkboxes')->options(self::DATA_QUALITY),
                Field::make('official_source_url', 'Επίσημη πηγή (URL)', 'url')->half(),
                Field::make('last_verified_at', 'Τελευταίος έλεγχος AltaRoam', 'date')->half(),
                Field::make('managed_by_organization_id', '03 Διαχείριση από φορέα', 'select')->options($orgs)->half(),
                Field::make('partners', 'Trail partners', 'view')->view('admin.routes.partners', ['orgs' => $orgs]),
                Field::make('timeline', '04 Trail timeline', 'view')->view('admin.routes.timeline', ['orgs' => $orgs]),
                Field::make('certification_type', '05 Πιστοποίηση', 'select')->options(self::CERTIFICATION_TYPES)->half(),
                Field::make('certification_body', 'Φορέας πιστοποίησης')->half(),
                Field::make('certifications', 'Πιστοποιήσεις', 'view')->view('admin.routes.certifications'),
            ],
            'Πολυήμερη διαδρομή & επαλήθευση' => [
                Field::make('format', 'Μορφή', 'select')->options(['single' => 'Μονοήμερη', 'multi_day' => 'Πολυήμερη'])->required()->third(),
                Field::make('total_days', 'Σύνολο ημερών', 'number')->rules(['min:0', 'max:99'])->third(),
                Field::make('long_distance_type', 'Long distance type')->third()->placeholder('European Long Distance Path'),
                Field::make('verification_status', 'Επαλήθευση διαδρομής', 'select')->options(self::VERIFICATION)->half(),
                Field::make('verification_note', 'Σημείωση επαλήθευσης', 'textarea')->rows(2),
                Field::make('stages', 'Ημέρες / στάδια', 'view')->view('admin.routes.stages', [
                    'routeOptions' => Route::when($model, fn ($q) => $q->whereKeyNot($model->id))->orderBy('title')->pluck('title', 'id')->all(),
                ]),
            ],
            'SEO' => $this->seoFields(),
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        $url = ['nullable', 'string', 'max:500'];

        return parent::extraRules($request, $model) + Gallery::RULES + [
            'gpx_file' => ['nullable', 'file', 'max:15360'],
            'gpx_apply_stats' => ['nullable', 'boolean'],
            'partner_ids' => ['nullable', 'array'],
            'partner_ids.*' => ['integer', 'exists:organizations,id'],
            'timeline_rows' => ['nullable', 'array', 'max:100'],
            'timeline_rows.*.date' => ['nullable', 'date'],
            'timeline_rows.*.title' => ['nullable', 'string', 'max:255'],
            'timeline_rows.*.description' => ['nullable', 'string'],
            'timeline_rows.*.organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'cert_rows' => ['nullable', 'array', 'max:50'],
            'cert_rows.*.title' => ['nullable', 'string', 'max:255'],
            'cert_rows.*.issuer' => ['nullable', 'string', 'max:255'],
            'cert_rows.*.date' => ['nullable', 'date'],
            'cert_rows.*.url' => $url,
            'stage_rows' => ['nullable', 'array', 'max:200'],
            'stage_rows.*.id' => ['nullable', 'integer'],
            'stage_rows.*.day' => ['nullable', 'integer', 'min:0', 'max:999'],
            'stage_rows.*.title' => ['nullable', 'string', 'max:255'],
            'stage_rows.*.difficulty' => ['nullable', 'in:easy,moderate,difficult'],
            'stage_rows.*.start' => ['nullable', 'string', 'max:255'],
            'stage_rows.*.finish' => ['nullable', 'string', 'max:255'],
            'stage_rows.*.distance_km' => ['nullable', 'numeric', 'min:0'],
            'stage_rows.*.ascent_m' => ['nullable', 'integer'],
            'stage_rows.*.description' => ['nullable', 'string'],
            'stage_rows.*.gpx_url' => $url,
            'stage_rows.*.source_url' => $url,
            'stage_rows.*.linked_route_id' => ['nullable', 'integer', 'exists:routes,id'],
            'stage_rows.*.verification_status' => ['nullable', 'in:verified,partially_verified,unverified'],
            'stage_rows.*.verification_reason' => ['nullable', 'string'],
            'stage_rows.*.last_verified_at' => ['nullable', 'date'],
            'stage_rows.*.managed_by' => ['nullable', 'string', 'max:255'],
            'stage_rows.*.evidence_url' => $url,
            'stage_rows.*.attention' => ['nullable', 'string'],
            'stage_rows.*.map_bounds' => ['nullable', 'string', 'max:120', 'regex:/^[\d.,\-\s]*$/'],
            'stage_rows.*.en.title' => ['nullable', 'string', 'max:255'],
            'stage_rows.*.en.description' => ['nullable', 'string'],
            'stage_rows.*.en.attention' => ['nullable', 'string'],
        ];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        $model->data_quality = $model->data_quality ?: null;
        if ($request->has('social_posts') || $request->has('social_videos')) {
            $links = is_array($model->social_links) ? $model->social_links : [];
            $links['posts'] = $this->lines($request->input('social_posts'));
            $links['videos'] = $this->lines($request->input('social_videos'));
            $model->social_links = $links;
        }
        if ($model->source === 'community') {
            $model->certification_type = null;
        }
        $model->difficulty_raw = $model->difficulty ? (self::DIFFICULTIES[$model->difficulty] ?? $model->difficulty_raw) : $model->difficulty_raw;
    }

    public function afterSave(Model $model, Request $request): void
    {
        /** @var Route $model */
        Gallery::sync($model->gallery(), $request, 'gallery', true);

        if ($request->has('partners_present')) {
            $model->partners()->sync(collect((array) $request->input('partner_ids', []))->values()->mapWithKeys(fn ($id, $i) => [(int) $id => ['position' => $i]])->all());
        }
        if ($request->has('timeline_present')) {
            $model->timeline()->delete();
            foreach (array_values(array_filter((array) $request->input('timeline_rows', []), fn ($r) => filled($r['title'] ?? null) || filled($r['date'] ?? null) || filled($r['description'] ?? null))) as $i => $row) {
                $model->timeline()->create(['date' => $row['date'] ?? null, 'title' => $row['title'] ?? null, 'description' => $row['description'] ?? null, 'organization_id' => $row['organization_id'] ?? null, 'position' => $i]);
            }
        }
        if ($request->has('certs_present')) {
            $model->certifications()->delete();
            foreach (array_values(array_filter((array) $request->input('cert_rows', []), fn ($r) => filled($r['title'] ?? null) || filled($r['issuer'] ?? null) || filled($r['url'] ?? null))) as $i => $row) {
                $model->certifications()->create(['title' => $row['title'] ?? null, 'issuer' => $row['issuer'] ?? null, 'date' => $row['date'] ?? null, 'url' => $row['url'] ?? null, 'position' => $i]);
            }
        }
        if ($request->has('stages_present')) {
            $this->syncStages($model, (array) $request->input('stage_rows', []));
        }
        if ($request->hasFile('gpx_file')) {
            $stats = Uploads::storeGpx($request->file('gpx_file'), $model);
            if ($stats === null) {
                throw ValidationException::withMessages(['gpx_file' => 'Το αρχείο δεν είναι έγκυρο GPX.']);
            }
            if ($request->boolean('gpx_apply_stats')) {
                RouteForm::applyGpxStats($model, $stats);
            }
        }

        parent::afterSave($model, $request);
    }

    private function syncStages(Route $route, array $rows): void
    {
        $rows = array_values(array_filter($rows, fn ($r) => filled($r['title'] ?? null) || filled($r['start'] ?? null) || filled($r['day'] ?? null)));
        $keep = [];
        foreach ($rows as $i => $row) {
            $stage = $route->stages()->whereKey($row['id'] ?? 0)->first() ?? new RouteStage(['route_id' => $route->id]);
            $stage->fill([
                'position' => $i,
                'day' => $row['day'] ?? null,
                'title' => $row['title'] ?? null,
                'difficulty' => $row['difficulty'] ?? null,
                'start' => $row['start'] ?? null,
                'finish' => $row['finish'] ?? null,
                'distance_km' => filled($row['distance_km'] ?? null) ? (float) $row['distance_km'] : null,
                'ascent_m' => filled($row['ascent_m'] ?? null) ? (int) $row['ascent_m'] : null,
                'description' => $row['description'] ?? null,
                'gpx_url' => $row['gpx_url'] ?? null,
                'source_url' => $row['source_url'] ?? null,
                'linked_route_id' => $row['linked_route_id'] ?? null,
                'verification_status' => $row['verification_status'] ?? null,
                'verification_reason' => $row['verification_reason'] ?? null,
                'last_verified_at' => $row['last_verified_at'] ?? null,
                'managed_by' => $row['managed_by'] ?? null,
                'evidence_url' => $row['evidence_url'] ?? null,
                'attention' => $row['attention'] ?? null,
                'map_bounds' => filled($row['map_bounds'] ?? null) ? trim($row['map_bounds']) : null,
            ])->save();
            foreach (['title', 'description', 'attention'] as $field) {
                $stage->setTranslation('en', $field, $row['en'][$field] ?? null);
            }
            $keep[] = $stage->id;
        }
        $route->stages()->whereNotIn('id', $keep ?: [0])->get()->each(function (RouteStage $stage) {
            $stage->translations()->delete();
            $stage->delete();
        });
        $route->unsetRelation('stages');
    }

    public function actions(): array
    {
        return [
            'approve' => [
                'label' => '✓ Έγκριση & δημοσίευση', 'style' => 'a-btn-primary', 'inline' => true,
                'when' => fn (Route $r) => $r->status === 'pending',
                'apply' => fn (Route $r, Request $request) => $this->moderate($r, $request, 'approved'),
            ],
            'reject' => [
                'label' => 'Απόρριψη', 'hidden' => true,
                'when' => fn (Route $r) => $r->status === 'pending',
                'apply' => function (Route $r, Request $request) {
                    $request->validate(['reason' => ['required', 'string', 'max:2000']], [], ['reason' => 'Αιτιολογία']);

                    return $this->moderate($r, $request, 'rejected');
                },
            ],
            'publish' => [
                'label' => 'Δημοσίευση',
                'when' => fn (Route $r) => $r->status === 'draft',
                'apply' => fn (Route $r, Request $request) => $this->moderate($r, $request, 'published'),
            ],
            'unpublish' => [
                'label' => 'Απόσυρση (πρόχειρο)', 'confirm' => 'Η διαδρομή θα αποσυρθεί από το site.',
                'when' => fn (Route $r) => $r->status === 'published',
                'apply' => fn (Route $r, Request $request) => $this->moderate($r, $request, 'unpublished'),
            ],
            'demo_token' => [
                'label' => 'Νέο demo link',
                'apply' => function (Route $r) {
                    $r->forceFill(['demo_token' => Str::random(32)])->save();

                    return 'Δημιουργήθηκε νέο demo link.';
                },
            ],
            'revoke_demo' => [
                'label' => 'Ανάκληση demo link', 'confirm' => 'Το τρέχον demo link θα σταματήσει να λειτουργεί.',
                'when' => fn (Route $r) => filled($r->demo_token),
                'apply' => function (Route $r) {
                    $r->forceFill(['demo_token' => null, 'demo_mode' => false])->save();

                    return 'Το demo link ανακλήθηκε.';
                },
            ],
        ];
    }

    private function moderate(Route $route, Request $request, string $decision): string
    {
        $reason = trim((string) $request->input('reason'));
        $route->status = match ($decision) {
            'approved', 'published' => 'published',
            default => 'draft',
        };
        if ($route->status === 'published' && ! $route->published_at) {
            $route->published_at = now();
        }
        $meta = is_array($route->meta) ? $route->meta : [];
        $meta['moderation_log'] = array_slice(array_merge($meta['moderation_log'] ?? [], [[
            'decision' => $decision, 'reason' => $reason ?: null, 'by' => $request->user()->id, 'at' => now()->toIso8601String(),
        ]]), -20);
        $meta['moderation'] = $decision === 'rejected' ? ['status' => 'rejected', 'reason' => $reason, 'at' => now()->toIso8601String()] : null;
        $route->meta = array_filter($meta, fn ($v) => $v !== null);
        $route->save();

        // The author email (RouteModerated, queued, opt-out aware) is sent by
        // App\Observers\Notifications\RouteModerationObserver on the status change.

        return match ($decision) {
            'approved' => 'Η διαδρομή εγκρίθηκε και δημοσιεύτηκε.',
            'published' => 'Η διαδρομή δημοσιεύτηκε.',
            'rejected' => 'Η διαδρομή απορρίφθηκε και επέστρεψε στον συντάκτη ως πρόχειρο.',
            default => 'Η διαδρομή αποσύρθηκε.',
        };
    }

    public function details(Model $model): array
    {
        return parent::details($model) + array_filter([
            'Συντάκτης' => $model->author?->display_name,
            'Autosave draft' => $model->is_autosave_draft ? 'Ναι' : null,
            'Απόρριψη' => $model->meta['moderation']['reason'] ?? null,
        ]);
    }

    private function lines(?string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $value))));
    }
}
