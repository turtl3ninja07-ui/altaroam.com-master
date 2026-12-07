<?php

namespace App\Admin\Resources;

use App\Models\OrganizationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class OrganizationTypeResource extends TaxonomyResource
{
    public static string $model = OrganizationType::class;

    public static string $slug = 'organization-types';

    public static string $label = 'Τύποι φορέων';

    public static string $singular = 'Τύπος φορέα';

    protected function usage(Model $model): ?string
    {
        return DB::table('organization_organization_type')->where('organization_type_id', $model->getKey())->count().' φορείς';
    }
}
