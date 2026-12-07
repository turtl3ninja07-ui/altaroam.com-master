<?php

namespace App\Admin\Resources;

use App\Models\OrganizationCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OrganizationCategoryResource extends TaxonomyResource
{
    public static string $model = OrganizationCategory::class;

    public static string $slug = 'organization-categories';

    public static string $label = 'Κατηγορίες φορέων';

    public static string $singular = 'Κατηγορία φορέα';

    protected function usage(Model $model): ?string
    {
        return DB::table('organization_organization_category')->where('organization_category_id', $model->getKey())->count().' φορείς';
    }
}
