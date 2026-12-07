<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Support\MediaUploader;
use App\Models\Media;
use App\Models\Organization;
use App\Models\OrganizationCategory;
use App\Models\OrganizationType;
use App\Models\User;
use App\Observers\Notifications\MembershipObserver;
use App\Support\Dashboard\OrganizationForm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** EcoSystem profiles (legacy alt_ecosystem): all fields, JSON blocks, members, types, demo links. */
class OrganizationResource extends ContentResource
{
    public static string $model = Organization::class;

    public static string $slug = 'organizations';

    public static string $label = 'EcoSystem φορείς';

    public static string $singular = 'Φορέας';

    protected string $publicRoute = 'ecosystem.show';

    protected string $publicParam = 'organization';

    public ?string $asideView = 'admin.organizations.aside';

    public const VISIBILITY = ['published' => 'Δημοσιευμένο', 'draft' => 'Πρόχειρο', 'hidden' => 'Κρυμμένο από το EcoSystem', 'demo' => 'Demo — μόνο με link'];

    public const MEMBER_ROLES = ['member' => 'Member', 'volunteer' => 'Volunteer', 'moderator' => 'Moderator', 'editor' => 'Organization Editor', 'admin' => 'Organization Admin', 'owner' => 'Organization Owner'];

    public const MEMBER_STATUSES = ['approved' => 'Εγκεκριμένο', 'pending' => 'Σε αναμονή', 'rejected' => 'Απορρίφθηκε'];

    public const MODES = ['auto' => 'Auto (αν υπάρχει περιεχόμενο)', 'show' => 'Πάντα', 'hide' => 'Ποτέ'];

    public function query(): Builder
    {
        return Organization::query()->with('translations', 'types', 'categories')->withCount('members');
    }

    public function searchable(): array
    {
        return ['title', 'slug', 'location', 'email'];
    }

    public function defaultSort(): array
    {
        return ['title', 'asc'];
    }

    public function filters(): array
    {
        return [
            'dashboard_status' => ['label' => 'Κατάσταση', 'options' => self::VISIBILITY],
            'type' => ['label' => 'Τύπος', 'options' => OrganizationType::orderBy('name')->pluck('name', 'id')->all(), 'apply' => fn (Builder $q, $v) => $q->whereHas('types', fn ($t) => $t->whereKey($v))],
            'category' => ['label' => 'Κατηγορία', 'options' => OrganizationCategory::orderBy('name')->pluck('name', 'id')->all(), 'apply' => fn (Builder $q, $v) => $q->whereHas('categories', fn ($t) => $t->whereKey($v))],
            'home_featured' => ['label' => 'Αρχική', 'options' => ['1' => 'Στην αρχική', '0' => 'Όχι']],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Φορέας', 'sortable' => true, 'link' => true],
            ['key' => 'types', 'label' => 'Τύπος', 'value' => fn ($m) => $m->types->pluck('name')->implode(', ')],
            ['key' => 'categories', 'label' => 'Κατηγορία', 'value' => fn ($m) => $m->categories->pluck('name')->implode(', ')],
            ['key' => 'members_count', 'label' => 'Μέλη', 'sortable' => true],
            ['key' => 'home_order', 'label' => 'Αρχική', 'sortable' => true, 'value' => fn ($m) => $m->home_featured ? '★ '.$m->home_order : '—'],
            ['key' => 'dashboard_status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->dashboard_status)],
        ];
    }

    public function fields(?Model $model): array
    {
        $images = fn (string $key, string $label) => Field::make("{$key}_media_id", $label, 'media')->half();

        return [
            'Ταυτότητα' => [
                Field::make('title', 'Όνομα φορέα')->required()->translatable(),
                $this->slugField(),
                Field::make('dashboard_status', 'Κατάσταση προφίλ', 'select')->options(self::VISIBILITY)->required()->half()
                    ->help('Hidden: εκτός καταλόγου αλλά προσβάσιμο με URL. Demo: 404 χωρίς το demo link.'),
                Field::make('types', 'Τύπος', 'checkboxes')->relation('types')->options(OrganizationType::orderBy('name')->pluck('name', 'id')->all())->half(),
                Field::make('categories', 'Κατηγορία', 'checkboxes')->relation('categories')->options(OrganizationCategory::orderBy('name')->pluck('name', 'id')->all())->half(),
                Field::make('subtitle', 'Subtitle / σύντομος ρόλος')->translatable()->rules(['max:500']),
                Field::make('location', 'Τοποθεσία')->translatable()->third(),
                Field::make('since', 'Since')->rules(['max:20'])->third(),
                Field::make('partner_level', 'Partner level', 'select')->options(array_combine(OrganizationForm::PARTNER_LEVELS, OrganizationForm::PARTNER_LEVELS))->third(),
                Field::make('focus_keywords', 'Focus keywords', 'tags')->help('Λίστα με κόμμα, εμφανίζονται ως chips.'),
                Field::make('main_cta_label', 'Κύριο CTA: κείμενο')->translatable()->half()->placeholder('Visit Website'),
                Field::make('main_cta_url', 'Κύριο CTA: URL')->half()->rules(['max:500'])->help('Κενό = website.'),
                Field::make('owner_user_id', 'Ιδιοκτήτης (χρήστης)', 'select')->options(User::orderBy('display_name')->pluck('display_name', 'id')->all())->half(),
            ],
            'Media' => [
                $images('logo', 'Logo'),
                $images('hero', 'Hero'),
                $images('watermark', 'Hero watermark'),
                $images('cover', 'Cover'),
                $images('cta_watermark', 'Footer CTA watermark'),
                Field::make('gallery', 'Gallery', 'view')->view('admin.partials.gallery-field', ['urls' => $this->galleryUrls($model)]),
            ],
            'Περιεχόμενο' => [
                Field::make('body', 'About', 'html')->translatable(),
                Field::make('mission', 'Αποστολή', 'html')->translatable()->rows(5),
                Field::make('vision', 'Όραμα', 'html')->translatable()->rows(5),
            ],
            'Social & επικοινωνία' => array_merge(
                array_map(fn ($n) => Field::make("{$n}_url", ucfirst($n), 'url')->half(), OrganizationForm::SOCIAL),
                [Field::make('email', 'Email', 'email')->half()],
            ),
            'Στατιστικά (χειροκίνητα)' => array_map(fn ($c) => Field::make("{$c}_count", ucfirst($c), 'number')->rules(['min:0'])->third(), OrganizationForm::COUNTERS),
            'Extra sections (JSON blocks)' => [
                Field::make('blocks', 'Blocks', 'view')->view('admin.organizations.blocks', [
                    'projectTypes' => OrganizationForm::PROJECT_TYPES, 'projectStatuses' => OrganizationForm::PROJECT_STATUSES, 'icons' => OrganizationForm::ICONS,
                ]),
            ],
            'Footer CTA' => [
                Field::make('volunteer_title', 'Τίτλος')->translatable()->placeholder('Μαζί για τη φύση και την άγρια ζωή'),
                Field::make('volunteer_text', 'Κείμενο', 'html')->editor(false)->translatable()->rows(4)->help('Εμφανίζεται ως απλό κείμενο (χωρίς μορφοποίηση).'),
                Field::make('volunteer_button', 'Κουμπί')->translatable()->half(),
                Field::make('volunteer_url', 'URL')->half()->rules(['max:500']),
            ],
            'Ορατότητα ενοτήτων' => array_merge(
                array_map(fn ($s) => Field::make("show_{$s}", 'Εμφάνιση: '.str_replace('_', ' ', $s), 'checkbox')->third(), OrganizationForm::SECTIONS),
                [
                    Field::make('connected_mode', 'Connected content', 'select')->options(self::MODES)->third(),
                    Field::make('living_profile_mode', 'Living profile', 'select')->options(self::MODES)->third(),
                    Field::make('home_featured', 'Στο partner strip της αρχικής', 'checkbox')->third(),
                    Field::make('home_order', 'Σειρά στην αρχική (0–999)', 'number')->rules(['min:0', 'max:999'])->third(),
                ],
            ),
            'Μέλη' => [
                Field::make('members', 'Μέλη', 'view')->view('admin.organizations.members', [
                    'roles' => self::MEMBER_ROLES, 'statuses' => self::MEMBER_STATUSES,
                    'users' => User::orderBy('display_name')->get(['id', 'display_name', 'email']),
                ]),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return [
            'slug' => ['nullable', 'string', 'max:200', Rule::unique('organizations', 'slug')->ignore($model?->getKey())],
            'gallery' => ['nullable', 'array', 'max:100'],
            'gallery.*' => ['string', 'max:500'],
            'gallery__uploads' => ['nullable', 'array', 'max:30'],
            'gallery__uploads.*' => MediaUploader::IMAGE_RULES,
            'blocks' => ['nullable', 'array'],
            'blocks.*' => ['nullable', 'string', 'max:200000'],
            'member_rows' => ['nullable', 'array'],
            'member_rows.*.user_id' => ['required', 'integer', 'exists:users,id'],
            'member_rows.*.role' => ['required', Rule::in(array_keys(self::MEMBER_ROLES))],
            'member_rows.*.status' => ['required', Rule::in(array_keys(self::MEMBER_STATUSES))],
        ];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        /** @var Organization $model */
        parent::fill($model, $data, $request);
        $model->status = $model->dashboard_status === 'draft' ? 'draft' : 'published';
        $model->demo_mode = $model->dashboard_status === 'demo';
        if ($model->demo_mode && blank($model->demo_token)) {
            $model->demo_token = Str::random(32);
        }
        $model->profile_slug = $model->slug;
        $model->home_order = (int) ($data['home_order'] ?? 0);
        $model->connected_mode ??= 'auto';

        if ($request->has('gallery_present')) {
            $gallery = array_values(array_filter((array) $request->input('gallery', [])));
            foreach ((array) $request->file('gallery__uploads', []) as $file) {
                $gallery[] = upload_url(MediaUploader::store($file, $request->user()?->id)->path);
            }
            $model->gallery = $gallery;
        }
        foreach (OrganizationForm::BLOCKS as $block => $keys) {
            if ($request->has("blocks.{$block}")) {
                $model->{$block} = OrganizationForm::block($block, $request->input("blocks.{$block}"), (array) $model->{$block});
            }
        }
    }

    public function afterSave(Model $model, Request $request): void
    {
        if ($request->has('members_present')) {
            $rows = collect((array) $request->input('member_rows', []))->keyBy('user_id');
            $existing = $model->members()->get()->keyBy('id');
            $sync = [];
            foreach ($rows as $userId => $row) {
                $sync[(int) $userId] = [
                    'role' => $row['role'], 'status' => $row['status'],
                    // keep the original join date (legacy reset it on every save)
                    'joined_at' => $existing->get($userId)?->pivot->joined_at ?? now(),
                ];
            }
            $model->members()->sync($sync);

            // Pivot sync fires no model events: notify decided join requests here
            foreach ($sync as $userId => $row) {
                $before = $existing->get($userId)?->pivot->status;
                if ($before === 'pending' && in_array($row['status'], ['approved', 'rejected'], true)) {
                    MembershipObserver::decided($model->id, $userId, $row['status'], $row['role']);
                }
            }
        }
        parent::afterSave($model, $request);
    }

    public function actions(): array
    {
        return [
            'demo_token' => [
                'label' => 'Νέο demo link',
                'apply' => function (Organization $o) {
                    $o->forceFill(['demo_token' => Str::random(32)])->save();

                    return 'Δημιουργήθηκε νέο demo link.';
                },
            ],
            'revoke_demo' => [
                'label' => 'Ανάκληση demo link', 'confirm' => 'Το τρέχον demo link θα σταματήσει να λειτουργεί. Αν το προφίλ είναι Demo, γίνεται Πρόχειρο.',
                'when' => fn (Organization $o) => filled($o->demo_token),
                'apply' => function (Organization $o) {
                    $o->forceFill(['demo_token' => null, 'demo_mode' => false] + ($o->dashboard_status === 'demo' ? ['dashboard_status' => 'draft', 'status' => 'draft'] : []))->save();

                    return 'Το demo link ανακλήθηκε.';
                },
            ],
        ];
    }

    public function details(Model $model): array
    {
        return [
            'ID' => $model->id,
            'Μέλη' => $model->members_count ?? $model->members()->count(),
            'AI import' => isset($model->ai_import['created_at']) ? $model->ai_import['created_at'] : null,
            'Ενημέρωση' => $model->updated_at?->format('d/m/Y H:i'),
        ];
    }

    private function galleryUrls(?Model $model): array
    {
        return collect(is_array($model?->gallery) ? $model->gallery : [])
            ->map(fn ($g) => is_numeric($g) ? (($m = Media::find($g)) ? upload_url($m->path) : null) : $g)
            ->filter()->values()->all();
    }
}
