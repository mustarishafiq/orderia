<?php

namespace App\Models\Concerns;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Mengasingkan data setiap syarikat. Kalau syarikat belum ditetapkan, tiada
 * rekod dipulangkan langsung, supaya kesilapan kod tidak membocorkan data.
 */
trait BelongsToTeam
{
    protected static function bootBelongsToTeam(): void
    {
        static::addGlobalScope('team', function (Builder $q) {
            $id = app(Tenant::class)->id;
            $id === null ? $q->whereRaw('1 = 0') : $q->where($q->qualifyColumn('team_id'), $id);
        });

        static::creating(function ($model) {
            $model->team_id ??= app(Tenant::class)->id
                ?? throw new \LogicException('Syarikat belum ditetapkan.');
        });
    }
}
