<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A bulk import run (trail-network GPX batch or refuge CSV), from the admin or the CLI. */
class ImportLog extends Model
{
    public const TYPE_TRAIL_NETWORK = 'trail-network';

    public const TYPE_REFUGES_CSV = 'refuges-csv';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'results' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, ['done', 'failed'], true);
    }

    public function percent(): int
    {
        return $this->total > 0 ? (int) floor(100 * $this->processed / $this->total) : ($this->isFinished() ? 100 : 0);
    }

    /** JSON payload for the progress endpoint. */
    public function progress(): array
    {
        return [
            'id' => $this->id,
            'batch' => $this->batch,
            'status' => $this->status,
            'total' => $this->total,
            'processed' => $this->processed,
            'percent' => $this->percent(),
            'created' => $this->created_count,
            'skipped' => $this->skipped_count,
            'failed' => $this->failed_count,
            'finished' => $this->isFinished(),
            'error' => $this->error,
            'results' => array_values((array) $this->results),
        ];
    }
}
