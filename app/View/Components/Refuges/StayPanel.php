<?php

namespace App\View\Components\Refuges;

use App\Models\Refuge;
use App\Models\RefugeAvailability;
use App\Support\Refuges\Availability;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Refuge page: availability calendar (Alpine month view over the ranges the
 * manager maintains) and the "Request a stay" form.
 */
class StayPanel extends Component
{
    public Collection $ranges;

    public function __construct(public Refuge $refuge)
    {
        $this->ranges = Availability::ranges($refuge, now()->subMonth(), now()->addMonths(Availability::MONTHS_AHEAD));
    }

    public function shouldRender(): bool
    {
        return $this->refuge->status === 'published' && ($this->refuge->accepts_requests || $this->ranges->isNotEmpty());
    }

    /** Ranges for the Alpine calendar (later entries win where they overlap). */
    public function calendar(): array
    {
        return $this->ranges->map(fn (RefugeAvailability $r) => [
            'from' => $r->starts_on->toDateString(),
            'to' => $r->ends_on->toDateString(),
            'status' => $r->status,
            'note' => (string) $r->note,
        ])->values()->all();
    }

    /** Upcoming ranges as text (no-JS fallback and screen readers). */
    public function upcoming(): Collection
    {
        return $this->ranges->filter(fn (RefugeAvailability $r) => $r->ends_on->gte(today()))->sortBy('starts_on')->values();
    }

    public function render(): View
    {
        return view('components.refuges.stay-panel');
    }
}
