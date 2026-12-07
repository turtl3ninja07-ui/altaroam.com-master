<?php

namespace App\Admin\Resources;

use App\Models\Refuge;
use App\Models\RefugeRegion;
use Illuminate\Database\Eloquent\Model;

class RefugeRegionResource extends RouteRegionResource
{
    public static string $model = RefugeRegion::class;

    public static string $slug = 'refuge-regions';

    public static string $label = 'Περιοχές καταφυγίων';

    public static string $singular = 'Περιοχή καταφυγίων';

    protected function usage(Model $model): ?string
    {
        return Refuge::where('refuge_region_id', $model->getKey())->count().' καταφύγια';
    }
}
