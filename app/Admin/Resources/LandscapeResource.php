<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\Landscape;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** AltaRoam Geo DB (legacy ar_landscape): bounding boxes used by Trail Intelligence. */
class LandscapeResource extends Resource
{
    public static string $model = Landscape::class;

    public static string $slug = 'landscapes';

    public static string $label = 'Geo DB (τοπία)';

    public static string $singular = 'Geo Object';

    public const TYPES = [
        'city' => 'Πόλη', 'village' => 'Χωριό/οικισμός', 'mountain' => 'Βουνό', 'forest' => 'Δάσος', 'gorge' => 'Φαράγγι',
        'lake' => 'Λίμνη', 'river' => 'Ποτάμι', 'protected_area' => 'Προστατευόμενη περιοχή',
        'trail_network' => 'Δίκτυο μονοπατιών', 'landscape' => 'Τοπίο/ζώνη',
    ];

    public function searchable(): array
    {
        return ['title', 'label', 'narrative_label'];
    }

    public function defaultSort(): array
    {
        return ['priority', 'desc'];
    }

    public function filters(): array
    {
        return ['type' => ['label' => 'Τύπος', 'options' => self::TYPES]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'type', 'label' => 'Τύπος', 'sortable' => true, 'value' => fn ($m) => self::TYPES[$m->type] ?? $m->type],
            ['key' => 'bbox', 'label' => 'Όρια (S,W,N,E)', 'class' => 'font-mono text-xs', 'value' => fn ($m) => collect([$m->south, $m->west, $m->north, $m->east])->map(fn ($v) => $v === null ? '—' : rtrim(rtrim((string) $v, '0'), '.'))->implode(', ')],
            ['key' => 'priority', 'label' => 'Priority', 'sortable' => true],
            ['key' => 'title_eligible', 'label' => 'Στον τίτλο', 'value' => fn ($m) => $m->title_eligible ? 'Ναι' : 'Όχι'],
        ];
    }

    public function fields(?Model $model): array
    {
        return [
            'Geo Intelligence δεδομένα' => [
                Field::make('title', 'Τίτλος')->required()->half(),
                Field::make('slug', 'Slug')->half(),
                Field::make('type', 'Τύπος', 'select')->options(self::TYPES)->required()->half(),
                Field::make('priority', 'Priority (0–100)', 'number')->rules(['min:0', 'max:100'])->third(),
                Field::make('title_eligible', 'Μπορεί να μπει στον τίτλο', 'checkbox')->third(),
                Field::make('label', 'Label')->half(),
                Field::make('narrative_label', 'Narrative label')->half()->placeholder('π.χ. περιοχή της Σκοπιάς'),
                Field::make('aliases', 'Aliases', 'tags')->help('Λίστα με κόμμα. Αποθηκεύεται αλλά δεν χρησιμοποιείται ακόμα από το engine.'),
            ],
            'Bounding box' => [
                Field::make('south', 'South (lat)', 'decimal')->rules(['between:-90,90'])->third(),
                Field::make('west', 'West (lng)', 'decimal')->rules(['between:-180,180'])->third(),
                Field::make('north', 'North (lat)', 'decimal')->rules(['between:-90,90', 'gte:south'])->third(),
                Field::make('east', 'East (lng)', 'decimal')->rules(['between:-180,180', 'gte:west'])->third(),
                Field::make('bbox_help', 'Βοήθεια', 'readonly')->value(fn () => 'Δεκαδικές μοίρες (WGS84), ακρίβεια 6 ψηφίων. Polygon/GeoJSON: επόμενη έκδοση.'),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return ['slug' => ['nullable', 'string', 'max:200', Rule::unique('landscapes', 'slug')->ignore($model?->getKey())]];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        $model->priority = (int) ($data['priority'] ?? 70);
    }
}
