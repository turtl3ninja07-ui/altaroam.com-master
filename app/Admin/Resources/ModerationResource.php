<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\Route;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Base for user-submitted field reports: pending → published / rejected. */
abstract class ModerationResource extends Resource
{
    protected string $statusColumn = 'moderation_status';

    public const MODERATION = ['pending' => 'Σε αναμονή', 'published' => 'Δημοσιευμένο', 'rejected' => 'Απορρίφθηκε'];

    public function canCreate(): bool
    {
        return false;
    }

    public function filters(): array
    {
        return [$this->statusColumn => ['label' => 'Έλεγχος', 'options' => self::MODERATION]];
    }

    public function actions(): array
    {
        $col = $this->statusColumn;

        return [
            'publish' => [
                'label' => '✓ Δημοσίευση', 'style' => 'a-btn-primary', 'inline' => true,
                'when' => fn (Model $m) => $m->{$col} !== 'published',
                'apply' => fn (Model $m) => $this->setStatus($m, 'published'),
            ],
            'reject' => [
                'label' => '✕ Απόρριψη', 'inline' => true, 'style' => 'text-red-700',
                'when' => fn (Model $m) => $m->{$col} !== 'rejected',
                'apply' => fn (Model $m) => $this->setStatus($m, 'rejected'),
            ],
        ];
    }

    protected function setStatus(Model $model, string $status): string
    {
        $model->{$this->statusColumn} = $status;
        $model->save();
        $this->touchRoute($model);

        return $status === 'published' ? 'Δημοσιεύτηκε.' : 'Απορρίφθηκε.';
    }

    public function afterSave(Model $model, Request $request): void
    {
        parent::afterSave($model, $request);
        $this->touchRoute($model);
    }

    /** Field intelligence is part of the route payload: let route listeners refresh. */
    protected function touchRoute(Model $model): void
    {
        $routeId = $model->route_id ?? null;
        if ($routeId) {
            Route::whereKey($routeId)->first()?->touch();
        }
    }

    protected function routeTitle(?int $id): string
    {
        static $cache = [];

        return $id ? ($cache[$id] ??= (string) (Route::withTrashed()->find($id)?->title ?? '#'.$id)) : '—';
    }

    protected function userName(?int $id): string
    {
        static $cache = [];

        return $id ? ($cache[$id] ??= (string) (User::find($id)?->display_name ?? '#'.$id)) : '—';
    }

    protected function statusField(): Field
    {
        return Field::make($this->statusColumn, 'Κατάσταση ελέγχου', 'select')->options(self::MODERATION)->required()->half();
    }
}
