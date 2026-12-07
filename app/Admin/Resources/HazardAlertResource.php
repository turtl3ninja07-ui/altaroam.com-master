<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\HazardAlert;
use App\Models\HikePlan;
use App\Models\Refuge;
use App\Models\Route;
use App\Models\RouteRegion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Trail closures & hazard alerts. Publishing queues an email to users who saved an
 * affected route (App\Jobs\NotifyHazardAlert, once per alert). Dates are entered
 * in Greek time and stored in UTC.
 */
class HazardAlertResource extends Resource
{
    public static string $model = HazardAlert::class;

    public static string $slug = 'hazard-alerts';

    public static string $label = 'Προειδοποιήσεις & κλεισίματα';

    public static string $singular = 'Προειδοποίηση';

    public const TYPES = [
        'closure' => 'Κλείσιμο μονοπατιού', 'fire_risk' => 'Κίνδυνος πυρκαγιάς', 'snow' => 'Χιόνι / πάγος',
        'flood' => 'Πλημμύρα / ποτάμι', 'rockfall' => 'Κατολισθήσεις', 'other' => 'Άλλο',
    ];

    public const SEVERITIES = ['info' => 'Ενημέρωση', 'warning' => 'Προσοχή', 'danger' => 'Κίνδυνος'];

    public const STATUSES = ['draft' => 'Πρόχειρο', 'published' => 'Δημοσιευμένο'];

    private const DATETIMES = ['valid_from', 'valid_until'];

    public function query(): Builder
    {
        return HazardAlert::query()->with('translations')->withCount(['routes', 'refuges', 'regions']);
    }

    public function searchable(): array
    {
        return ['title', 'body'];
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Κατάσταση', 'options' => self::STATUSES],
            'type' => ['label' => 'Τύπος', 'options' => self::TYPES],
            'active' => ['label' => 'Ισχύς', 'options' => ['1' => 'Ενεργές τώρα', '0' => 'Ανενεργές'], 'apply' => fn (Builder $q, $v) => $v === '1'
                ? $q->active()
                : $q->where(fn (Builder $w) => $w->where('status', '!=', 'published')->orWhere('valid_until', '<', now())->orWhere('valid_from', '>', now()))],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'type', 'label' => 'Τύπος', 'sortable' => true, 'value' => fn (HazardAlert $m) => $m->icon().' '.(self::TYPES[$m->type] ?? $m->type)],
            ['key' => 'severity', 'label' => 'Σοβαρότητα', 'sortable' => true, 'value' => fn (HazardAlert $m) => $this->severityBadge($m->severity)],
            ['key' => 'scope', 'label' => 'Εφαρμογή', 'value' => fn (HazardAlert $m) => $this->scopeSummary($m)],
            ['key' => 'valid_until', 'label' => 'Ισχύς', 'sortable' => true, 'value' => fn (HazardAlert $m) => $this->validity($m)],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn (HazardAlert $m) => static::badge($m->isActive() ? 'published' : ($m->status === 'published' ? 'hidden' : 'draft'))],
            ['key' => 'notified_at', 'label' => 'Email', 'sortable' => true, 'value' => fn (HazardAlert $m) => $m->notified_at ? $this->local($m->notified_at) : '—'],
        ];
    }

    public function fields(?Model $model): array
    {
        return [
            'Προειδοποίηση' => [
                Field::make('type', 'Τύπος', 'select')->options(self::TYPES)->required()->third(),
                Field::make('severity', 'Σοβαρότητα', 'select')->options(self::SEVERITIES)->required()->third(),
                Field::make('status', 'Κατάσταση', 'select')->options(self::STATUSES)->required()->third()
                    ->help('Με τη δημοσίευση στέλνεται email σε όσους έχουν αποθηκεύσει επηρεαζόμενη διαδρομή (μία φορά).'),
                Field::make('title', 'Τίτλος')->required()->translatable(),
                Field::make('body', 'Κείμενο', 'textarea')->rows(5)->translatable()->rules(['max:5000']),
                Field::make('source_url', 'Σύνδεσμος πηγής', 'url')->help('Π.χ. ανακοίνωση Πολιτικής Προστασίας, δασαρχείου ή meteo.gr.'),
                Field::make('valid_from', 'Ισχύει από', 'datetime')->half()->help('Ώρα Ελλάδας. Κενό = από τώρα.'),
                Field::make('valid_until', 'Ισχύει έως', 'datetime')->half()->help('Ώρα Ελλάδας. Κενό = μέχρι να αλλάξει.'),
            ],
            'Πού εφαρμόζεται' => [
                Field::make('routes', 'Διαδρομές', 'checkboxes')->relation('routes')
                    ->options(Route::query()->whereIn('status', ['published', 'pending'])->orderBy('title')->pluck('title', 'id')->all()),
                Field::make('regions', 'Περιοχές διαδρομών', 'checkboxes')->relation('regions')
                    ->options(RouteRegion::query()->orderBy('name')->pluck('name', 'id')->all())->half()
                    ->help('Όλες οι διαδρομές της περιοχής.'),
                Field::make('refuges', 'Καταφύγια', 'checkboxes')->relation('refuges')
                    ->options(Refuge::query()->where('status', 'published')->orderBy('title')->pluck('title', 'id')->all())->half(),
                Field::make('latitude', 'Κέντρο: Lat', 'decimal')->rules(['between:-90,90', 'required_with:radius_km'])->third(),
                Field::make('longitude', 'Κέντρο: Lng', 'decimal')->rules(['between:-180,180', 'required_with:radius_km'])->third(),
                Field::make('radius_km', 'Ακτίνα (km)', 'decimal')->rules(['min:0.1', 'max:300', 'required_with:latitude'])->third()
                    ->help('Διαδρομές που ξεκινούν και καταφύγια μέσα στην ακτίνα.'),
            ],
            'Ειδοποιήσεις' => [
                Field::make('notified', 'Email σε αποθηκευμένες διαδρομές', 'readonly')
                    ->value(fn (?HazardAlert $m) => $m?->notified_at ? 'Στάλθηκε '.$this->local($m->notified_at) : 'Όχι ακόμη'),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return $request->filled('valid_from') ? ['valid_until' => ['nullable', 'date', 'after:valid_from']] : [];
    }

    public function formValue(Field $field, ?Model $model): mixed
    {
        if ($field->type === 'datetime' && ! $field->value) {
            $value = $model?->getAttribute($field->name);

            return $value instanceof \DateTimeInterface ? Carbon::instance($value)->timezone(HikePlan::TIMEZONE)->format('Y-m-d\TH:i') : $value;
        }

        return parent::formValue($field, $model);
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        foreach (self::DATETIMES as $name) {
            $model->{$name} = filled($data[$name] ?? null) ? Carbon::parse($data[$name], HikePlan::TIMEZONE)->utc() : null;
        }
        if (! $model->exists) {
            $model->created_by = $request->user()?->id;
        }
    }

    public function actions(): array
    {
        return [
            'publish' => [
                'label' => '✓ Δημοσίευση', 'style' => 'a-btn-primary', 'inline' => true,
                'when' => fn (HazardAlert $m) => $m->status !== 'published',
                'apply' => fn (HazardAlert $m) => tap('Δημοσιεύτηκε.', fn () => $m->forceFill(['status' => 'published'])->save()),
            ],
            'unpublish' => [
                'label' => 'Απόσυρση', 'inline' => true,
                'when' => fn (HazardAlert $m) => $m->status === 'published',
                'apply' => fn (HazardAlert $m) => tap('Αποσύρθηκε.', fn () => $m->forceFill(['status' => 'draft'])->save()),
            ],
            'end' => [
                'label' => 'Λήξη τώρα', 'inline' => true, 'confirm' => 'Να λήξει η προειδοποίηση τώρα;',
                'when' => fn (HazardAlert $m) => $m->isActive(),
                'apply' => fn (HazardAlert $m) => tap('Η προειδοποίηση έληξε.', fn () => $m->forceFill(['valid_until' => now()])->save()),
            ],
        ];
    }

    private function scopeSummary(HazardAlert $m): string
    {
        $parts = array_filter([
            $m->routes_count ? $m->routes_count.' διαδρ.' : null,
            $m->regions_count ? $m->regions_count.' περιοχ.' : null,
            $m->refuges_count ? $m->refuges_count.' καταφ.' : null,
            $m->hasArea() ? '⌀ '.rtrim(rtrim(number_format($m->radius_km, 1), '0'), '.').' km' : null,
        ]);

        return $parts ? implode(' · ', $parts) : '—';
    }

    private function validity(HazardAlert $m): string
    {
        if (! $m->valid_from && ! $m->valid_until) {
            return 'Χωρίς λήξη';
        }

        return ($m->valid_from ? $this->local($m->valid_from) : '…').' → '.($m->valid_until ? $this->local($m->valid_until) : '…');
    }

    private function local(\DateTimeInterface $value): string
    {
        return Carbon::instance($value)->timezone(HikePlan::TIMEZONE)->format('d/m/Y H:i');
    }

    private function severityBadge(?string $severity): HtmlString
    {
        $class = ['danger' => 'bg-red-100 text-red-800', 'warning' => 'bg-amber-100 text-amber-800', 'info' => 'bg-sky-100 text-sky-800'][$severity] ?? 'bg-zinc-100 text-zinc-700';

        return new HtmlString('<span class="a-badge '.$class.'">'.e(self::SEVERITIES[$severity] ?? $severity ?? '—').'</span>');
    }
}
