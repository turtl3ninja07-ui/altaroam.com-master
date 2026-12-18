<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A plan shared from the trip planner v2: opened by its code, copied into the recipient's plans. */
class PlannerSharedPlan extends Model
{
    /** Code alphabet without look-alike characters (0/O, 1/l/I). */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'distance_km' => 'float', 'views' => 'integer'];
    }

    public static function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /** Single-line name: control characters and runs of whitespace become one space. */
    public static function cleanName(string $name): string
    {
        return trim(preg_replace('/[\p{Cc}\s]+/u', ' ', $name));
    }

    /** The v2 planner page in $locale, opening this plan. */
    public function shareUrl(string $locale = 'el'): string
    {
        return lroute('trips.plan_v2', [], $locale).'#s='.$this->code;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
