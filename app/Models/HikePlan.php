<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * "Share my hike" plan. Public page: /hike/{token}; the creator's manage link
 * carries a separate secret whose SHA-256 is stored in manage_token_hash.
 * Deleted RETENTION_DAYS after creation (model:prune, routes/console.php).
 */
class HikePlan extends Model
{
    use Prunable;

    public const RETENTION_DAYS = 30;

    /** Plans may run at most this long (multi-day routes). */
    public const MAX_DURATION_DAYS = 14;

    public const TIMEZONE = 'Europe/Athens';

    protected $table = 'hike_plans';

    protected $guarded = [];

    protected $hidden = ['manage_token_hash'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expected_return_at' => 'datetime',
            'finished_at' => 'datetime',
            'group_size' => 'integer',
            'extensions' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<=', now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * Creates the plan with fresh tokens.
     *
     * @return array{0: self, 1: string} the plan and the plain manage secret (shown once, never stored)
     */
    public static function createWithTokens(array $attributes): array
    {
        $secret = Str::random(40);
        $plan = static::create($attributes + [
            'token' => Str::random(32),
            'manage_token_hash' => hash('sha256', $secret),
        ]);

        return [$plan, $secret];
    }

    public function checkSecret(string $secret): bool
    {
        return hash_equals($this->manage_token_hash, hash('sha256', $secret));
    }

    /** planned | underway | overdue | finished */
    public function status(): string
    {
        return match (true) {
            $this->finished_at !== null => 'finished',
            $this->expected_return_at->isPast() => 'overdue',
            $this->starts_at->isPast() => 'underway',
            default => 'planned',
        };
    }

    public function isOverdue(): bool
    {
        return $this->status() === 'overdue';
    }

    public function expiresAt(): Carbon
    {
        return $this->created_at->copy()->addDays(self::RETENTION_DAYS);
    }

    public function shareUrl(?string $locale = null): string
    {
        return lroute('hike.show', ['plan' => $this->token], $locale ?? $this->locale);
    }

    public function manageUrl(string $secret, ?string $locale = null): string
    {
        return lroute('hike.manage', ['plan' => $this->token, 'secret' => $secret], $locale ?? $this->locale);
    }
}
