<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\RouteRegion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class RouteRegionResource extends TaxonomyResource
{
    public static string $model = RouteRegion::class;

    public static string $slug = 'route-regions';

    public static string $label = 'Περιοχές διαδρομών';

    public static string $singular = 'Περιοχή διαδρομών';

    protected bool $translatableName = true;

    protected string $pivot = 'route_route_region';

    protected string $pivotKey = 'route_region_id';

    public function query(): Builder
    {
        return static::$model::query()->with('translations');
    }

    public function fields(?Model $model): array
    {
        $parents = static::$model::query()->when($model, fn ($q) => $q->whereKeyNot($model->getKey()))->orderBy('name')->pluck('name', 'id')->all();
        $fields = parent::fields($model);
        $fields['Όρος'][] = Field::make('parent_id', 'Γονική περιοχή', 'select')->options($parents)->third();
        $fields['Όρος'][] = Field::make('description', 'Περιγραφή', 'textarea')->translatable();
        // Region landing page (/route-region/{slug}, /en/regions/{slug}); not for refuge regions (subclass)
        if (static::$model === RouteRegion::class) {
            $fields['Σελίδα περιοχής'] = [
                Field::make('hero_media_id', 'Εικόνα κεφαλίδας', 'media'),
                Field::make('intro', 'Εισαγωγή', 'textarea')->rows(5)->translatable(),
                Field::make('best_season', 'Καλύτερη εποχή', 'textarea')->rows(3)->translatable()->half(),
                Field::make('getting_there', 'Πώς θα φτάσεις', 'textarea')->rows(3)->translatable()->half(),
                Field::make('faq', 'Συχνές ερωτήσεις (FAQ)', 'textarea')->rows(8)->translatable()
                    ->help('Μία ερώτηση ανά μπλοκ: πρώτη γραμμή η ερώτηση, οι επόμενες η απάντηση· κενή γραμμή ανάμεσα στις ερωτήσεις. Εμφανίζονται στη σελίδα και ως FAQ JSON-LD, μαζί με αυτόματες ερωτήσεις από τα δεδομένα.'),
            ];
        }
        $translatableSeo = static::$model === RouteRegion::class;
        $fields['SEO'] = [
            Field::make('seo_title', 'SEO τίτλος')->translatable($translatableSeo),
            Field::make('seo_description', 'SEO περιγραφή')->translatable($translatableSeo),
        ];

        return $fields;
    }

    public function publicUrl(Model $model): ?string
    {
        return static::$model === RouteRegion::class ? lroute('regions.show', ['region' => $model->slug], 'el') : null;
    }

    protected function usage(Model $model): ?string
    {
        return DB::table($this->pivot)->where($this->pivotKey, $model->getKey())->count().' διαδρομές';
    }
}
