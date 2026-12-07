<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A multi-day trip planned in /trips/plan: routes and refuges per day, public by its share token. */
class Trip extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::creating(function (Trip $trip) {
            $trip->share_token ??= self::newToken();
        });
    }

    public static function newToken(): string
    {
        do {
            $token = Str::lower(Str::random(12));
        } while (self::where('share_token', $token)->exists());

        return $token;
    }

    public function getRouteKeyName(): string
    {
        return 'share_token';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TripItem::class)->orderBy('day')->orderBy('position');
    }
}
