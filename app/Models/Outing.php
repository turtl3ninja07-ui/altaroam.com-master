<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Outing extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['outing_date' => 'date', 'planned_return' => 'datetime'];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(OutingMember::class);
    }

    public function interests(): HasMany
    {
        return $this->hasMany(OutingInterest::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(OutingMessage::class);
    }
}
