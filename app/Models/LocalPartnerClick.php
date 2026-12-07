<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Daily outbound click counter per partner and target (website / phone / email). */
class LocalPartnerClick extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'date', 'clicks' => 'integer'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(LocalPartner::class, 'local_partner_id');
    }
}
