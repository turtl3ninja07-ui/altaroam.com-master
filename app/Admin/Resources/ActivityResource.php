<?php

namespace App\Admin\Resources;

use App\Models\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ActivityResource extends TaxonomyResource
{
    public static string $model = Activity::class;

    public static string $slug = 'activities';

    public static string $label = 'Δραστηριότητες';

    public static string $singular = 'Δραστηριότητα';

    protected bool $translatableName = true;

    public function query(): Builder
    {
        return Activity::query()->with('translations');
    }

    protected function usage(Model $model): ?string
    {
        return DB::table('activity_route')->where('activity_id', $model->getKey())->count().' διαδρομές';
    }
}
