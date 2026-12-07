<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\Organization;
use App\Models\Refuge;
use App\Models\RefugeRegion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class RefugeResource extends ContentResource
{
    public static string $model = Refuge::class;

    public static string $slug = 'refuges';

    public static string $label = 'Καταφύγια';

    public static string $singular = 'Καταφύγιο';

    protected string $publicRoute = 'refuges.show';

    protected string $publicParam = 'refuge';

    public function query(): Builder
    {
        return Refuge::query()->with('region', 'translations');
    }

    public function searchable(): array
    {
        return ['title', 'mountain', 'location', 'slug'];
    }

    public function defaultSort(): array
    {
        return ['title', 'asc'];
    }

    public function filters(): array
    {
        return parent::filters() + [
            'refuge_region_id' => ['label' => 'Περιοχή', 'options' => RefugeRegion::orderBy('name')->pluck('name', 'id')->all()],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'mountain', 'label' => 'Βουνό', 'sortable' => true],
            ['key' => 'region.name', 'label' => 'Περιοχή'],
            ['key' => 'elevation_m', 'label' => 'Υψόμετρο', 'sortable' => true, 'value' => fn ($m) => $m->elevation_m ? $m->elevation_m.' μ' : $m->elevation_raw],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->status)],
        ];
    }

    public function fields(?Model $model): array
    {
        return [
            'Βασικά' => [
                Field::make('title', 'Τίτλος')->required()->translatable(),
                $this->slugField(),
                $this->statusField(),
                Field::make('refuge_region_id', 'Περιοχή', 'select')->options(RefugeRegion::orderBy('name')->pluck('name', 'id')->all())->half(),
                Field::make('region_name', 'Όνομα περιοχής (κείμενο)')->translatable()->half(),
            ],
            'Στοιχεία' => [
                Field::make('mountain', 'Βουνό')->translatable()->half(),
                Field::make('location', 'Τοποθεσία')->translatable()->half(),
                Field::make('elevation_raw', 'Υψόμετρο (κείμενο)')->third()->placeholder('π.χ. 1.950'),
                Field::make('elevation_m', 'Υψόμετρο (μ)', 'number')->third(),
                Field::make('beds_raw', 'Κλίνες')->third()->placeholder('π.χ. 20-25 άτομα'),
                Field::make('notes', 'Σημειώσεις / κατάσταση')->translatable()->help('π.χ. «Δεν λειτουργεί ακόμα»'),
                Field::make('contact_info', 'Τηλέφωνο / επικοινωνία')->translatable(),
                Field::make('body', 'Περιεχόμενο', 'html')->translatable(),
            ],
            'Αιτήματα διαμονής & διαχείριση' => [
                Field::make('accepts_requests', 'Δέχεται αιτήματα διαμονής (φόρμα στη σελίδα)', 'checkbox'),
                Field::make('contact_email', 'Email αιτημάτων', 'email')->half()
                    ->help('Εδώ στέλνονται τα αιτήματα. Κενό = email του υπεύθυνου χρήστη, αλλιώς CONTACT_EMAIL.'),
                Field::make('manager_user_id', 'Υπεύθυνος χρήστης', 'select')->half()
                    ->options(User::query()->orderBy('display_name')->get(['id', 'display_name', 'email'])->mapWithKeys(fn ($u) => [$u->id => "{$u->display_name} ({$u->email})"])->all())
                    ->help('Βλέπει τα αιτήματα και ενημερώνει το ημερολόγιο διαθεσιμότητας από το /dashboard/refuges.'),
                Field::make('manager_organization_id', 'Φορέας διαχείρισης (EcoSystem)', 'select')->half()
                    ->options(Organization::query()->orderBy('title')->pluck('title', 'id')->all())
                    ->help('Οι διαχειριστές του φορέα έχουν την ίδια πρόσβαση.'),
                Field::make('stay_links', 'Αιτήματα', 'view')->view('admin.refuges.stay-links'),
            ],
            'SEO' => $this->seoFields(),
        ];
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        parent::fill($model, $data, $request);
        if ($model->refuge_region_id && blank($model->region_name)) {
            $model->region_name = RefugeRegion::find($model->refuge_region_id)?->name;
        }
    }
}
