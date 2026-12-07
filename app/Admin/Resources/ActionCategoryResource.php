<?php

namespace App\Admin\Resources;

use App\Models\ActionCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ActionCategoryResource extends TaxonomyResource
{
    public static string $model = ActionCategory::class;

    public static string $slug = 'action-categories';

    public static string $label = 'Κατηγορίες δράσεων';

    public static string $singular = 'Κατηγορία δράσεων';

    protected function usage(Model $model): ?string
    {
        return DB::table('action_action_category')->where('action_category_id', $model->getKey())->count().' δράσεις';
    }
}
