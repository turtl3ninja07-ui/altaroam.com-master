<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Models\EmergencyCard;
use Illuminate\Database\Eloquent\Model;

/** Emergency / safety cards (view only; contain personal trip data). */
class EmergencyCardResource extends ModerationResource
{
    public static string $model = EmergencyCard::class;

    public static string $slug = 'emergency-cards';

    public static string $label = 'Κάρτες ασφαλείας';

    public static string $singular = 'Κάρτα ασφαλείας';

    protected string $statusColumn = 'trip_status';

    public function searchable(): array
    {
        return ['id', 'emergency_note'];
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function filters(): array
    {
        return ['active' => ['label' => 'Ισχύς', 'options' => ['1' => 'Ενεργές', '0' => 'Έληξαν'], 'apply' => fn ($q, $v) => $v === '1' ? $q->where('expires_at', '>', now()) : $q->where('expires_at', '<=', now())]];
    }

    public function actions(): array
    {
        return [];
    }

    public function canEdit(?Model $model = null): bool
    {
        return false;
    }

    public function canDelete(?Model $model = null): bool
    {
        return false;
    }

    public function columns(): array
    {
        return [
            ['key' => 'id', 'label' => '#', 'sortable' => true, 'link' => true],
            ['key' => 'user_id', 'label' => 'Χρήστης', 'value' => fn ($m) => $this->userName($m->user_id)],
            ['key' => 'route_id', 'label' => 'Διαδρομή', 'value' => fn ($m) => $this->routeTitle($m->route_id)],
            ['key' => 'trip_status', 'label' => 'Κατάσταση', 'sortable' => true],
            ['key' => 'planned_return', 'label' => 'Επιστροφή', 'sortable' => true],
            ['key' => 'expires_at', 'label' => 'Λήξη', 'sortable' => true],
        ];
    }

    public function fields(?Model $model): array
    {
        $ro = fn (string $key, string $label, \Closure $value, string $width = 'half') => Field::make($key, $label, 'readonly')->value($value)->{$width}();

        return [
            'Κάρτα' => [
                $ro('u', 'Χρήστης', fn ($m) => $this->userName($m?->user_id)),
                $ro('r', 'Διαδρομή', fn ($m) => $this->routeTitle($m?->route_id)),
                $ro('s', 'Κατάσταση', fn ($m) => $m?->trip_status, 'third'),
                $ro('ps', 'Έναρξη', fn ($m) => $m?->planned_start?->format('d/m/Y H:i'), 'third'),
                $ro('pr', 'Επιστροφή', fn ($m) => $m?->planned_return?->format('d/m/Y H:i'), 'third'),
                $ro('cd', 'Check-in deadline', fn ($m) => $m?->checkin_deadline?->format('d/m/Y H:i'), 'third'),
                $ro('pos', 'Θέση', fn ($m) => $m?->latitude ? "{$m->latitude}, {$m->longitude} ({$m->altitude} μ)" : '—', 'third'),
                $ro('ex', 'Λήξη', fn ($m) => $m?->expires_at?->format('d/m/Y H:i'), 'third'),
                $ro('n', 'Σημείωση', fn ($m) => $m?->emergency_note ?: '—', 'full'),
                $ro('o', 'Εξόρμηση', fn ($m) => $m?->outing_id ? '#'.$m->outing_id : '—', 'third'),
            ],
        ];
    }
}
