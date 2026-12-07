<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Route;
use App\Models\RouteRegion;
use App\Support\Events\EventPresenter;
use App\Support\Events\Registrations;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Events calendar (/events): admin-created or by EcoSystem organisations from their dashboard. */
class EventResource extends ContentResource
{
    public static string $model = Event::class;

    public static string $slug = 'events';

    public static string $label = 'Εκδηλώσεις';

    public static string $singular = 'Εκδήλωση';

    protected string $publicRoute = 'events.show';

    protected string $publicParam = 'event';

    public const TYPES = ['group_hike' => 'Ομαδική πεζοπορία', 'cleanup' => 'Καθαρισμός', 'workshop' => 'Εργαστήριο', 'other' => 'Άλλο'];

    public const STATUSES = ['draft' => 'Πρόχειρο', 'published' => 'Δημοσιευμένο', 'cancelled' => 'Ακυρώθηκε'];

    public function query(): Builder
    {
        return Event::query()->with(['organization', 'translations'])
            ->withSum(['registrations as confirmed_spots' => fn ($q) => $q->where('status', 'confirmed')], 'spots')
            ->withCount(['registrations as waitlist_count' => fn ($q) => $q->where('status', 'waitlist')]);
    }

    public function searchable(): array
    {
        return ['title', 'slug', 'meeting_point', 'id'];
    }

    public function defaultSort(): array
    {
        return ['starts_at', 'desc'];
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Κατάσταση', 'options' => self::STATUSES],
            'type' => ['label' => 'Τύπος', 'options' => self::TYPES],
            'when' => ['label' => 'Πότε', 'options' => ['upcoming' => 'Επερχόμενες', 'past' => 'Παρελθούσες'],
                'apply' => fn (Builder $q, $v) => $v === 'past' ? $q->where('starts_at', '<', now()) : $q->where('starts_at', '>=', now())],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'starts_at', 'label' => 'Έναρξη', 'sortable' => true, 'value' => fn ($m) => EventPresenter::local($m->starts_at)->format('d/m/Y H:i')],
            ['key' => 'type', 'label' => 'Τύπος', 'value' => fn ($m) => self::TYPES[$m->type] ?? $m->type],
            ['key' => 'organization.title', 'label' => 'Φορέας'],
            ['key' => 'confirmed_spots', 'label' => 'Εγγραφές', 'value' => fn ($m) => (int) $m->confirmed_spots.'/'.($m->capacity ?: '∞').($m->waitlist_count ? ' (+'.$m->waitlist_count.' αναμονή)' : '')],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge(match ($m->status) {
                'cancelled' => 'rejected', default => $m->status
            })],
        ];
    }

    public function fields(?Model $model): array
    {
        return [
            'Βασικά' => [
                Field::make('title', 'Τίτλος')->required()->translatable(),
                $this->slugField(),
                Field::make('status', 'Κατάσταση', 'select')->options(self::STATUSES)->required()->half()
                    ->help('«Ακυρώθηκε» ειδοποιεί με email όσους έχουν εγγραφεί.'),
                Field::make('type', 'Τύπος', 'select')->options(self::TYPES)->required()->half(),
                Field::make('organization_id', 'Φορέας (EcoSystem)', 'select')->options(Organization::orderBy('title')->pluck('title', 'id')->all())->half()
                    ->help('Κενό = διοργάνωση AltaRoam. Οι διαχειριστές του φορέα τη διαχειρίζονται από το dashboard.'),
                Field::make('when', 'Ημερομηνία & ώρα (ώρα Ελλάδας)', 'view')->view('admin.events.datetime'),
                Field::make('capacity', 'Θέσεις', 'number')->third()->rules(['min:1', 'max:2000'])->help('Κενό = χωρίς όριο. Όταν γεμίσει, οι νέες εγγραφές μπαίνουν σε λίστα αναμονής.'),
                Field::make('contact_email', 'Email επικοινωνίας', 'email')->third(),
            ],
            'Τοποθεσία' => [
                Field::make('route_id', 'Διαδρομή', 'select')->options(Route::where('status', 'published')->orderBy('title')->pluck('title', 'id')->all())->half(),
                Field::make('route_region_id', 'Περιοχή', 'select')->options(RouteRegion::orderBy('name')->pluck('name', 'id')->all())->half()
                    ->help('Κενό = η περιοχή της διαδρομής.'),
                Field::make('meeting_point', 'Σημείο συνάντησης')->translatable(),
                Field::make('latitude', 'Γεωγρ. πλάτος', 'decimal')->half()->rules(['between:-90,90']),
                Field::make('longitude', 'Γεωγρ. μήκος', 'decimal')->half()->rules(['between:-180,180']),
            ],
            'Περιεχόμενο' => [
                Field::make('excerpt', 'Σύντομη περιγραφή', 'textarea')->translatable()->rows(2)->rules(['max:500']),
                Field::make('body', 'Περιγραφή', 'html')->translatable(),
                Field::make('thumbnail_media_id', 'Εικόνα', 'media'),
            ],
            'SEO' => $this->seoFields(),
            'Εγγραφές' => [
                Field::make('registrations', 'Εγγραφές', 'view')->view('admin.events.registrations'),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return parent::extraRules($request, $model) + [
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
        ];
    }

    public function attributes(?Model $model): array
    {
        return parent::attributes($model) + ['starts_at' => 'Έναρξη', 'ends_at' => 'Λήξη'];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        $tz = EventPresenter::TIMEZONE;
        $model->starts_at = Carbon::createFromFormat('Y-m-d\TH:i', $data['starts_at'], $tz)->utc();
        $model->ends_at = filled($data['ends_at'] ?? null) ? Carbon::createFromFormat('Y-m-d\TH:i', $data['ends_at'], $tz)->utc() : null;
        if (! $model->route_region_id && $model->route_id) {
            $model->route_region_id = \DB::table('route_route_region')->where('route_id', $model->route_id)->value('route_region_id');
        }
        if (! $model->exists) {
            $model->user_id ??= $request->user()?->id;
        }
    }

    public function afterSave(Model $model, Request $request): void
    {
        /** @var Event $model */
        $previous = $model->getPrevious(); // before parent::afterSave() touches the model
        parent::afterSave($model, $request);
        if (($previous['status'] ?? null) !== 'cancelled' && array_key_exists('status', $previous) && $model->status === 'cancelled') {
            Registrations::eventCancelled($model);
        } elseif (array_key_exists('capacity', $previous) && ($model->capacity === null || (int) $model->capacity > (int) $previous['capacity'])) {
            Registrations::promote($model);
        }
    }

    public function details(Model $model): array
    {
        return parent::details($model) + ['Δημιουργός' => $model->creator?->display_name];
    }
}
