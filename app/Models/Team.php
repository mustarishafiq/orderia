<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Team extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'trial_ends_at' => 'datetime', 'blocked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Stok mesti ada tempat, jadi setiap kedai bermula dengan satu gudang.
        static::created(fn (self $t) => Warehouse::create(['team_id' => $t->id, 'name' => __('Main warehouse')]));
    }

    /** Tempat courier ambil parcel, berat dan saiz biasa. Kosong selagi belum lengkap. */
    public function pickup(?Warehouse $w = null): ?array
    {
        $box = $this->settings['pickup'] ?? null;
        $w ??= Warehouse::main();

        return $box && $w->ready() ? ['name' => $w->contact] + $w->only(['phone', 'address', 'postcode', 'city', 'state']) + array_intersect_key($box, array_flip(['grams', 'length', 'width', 'height'])) : null;
    }

    /** Courier yang kedai ni guna, dengan caj sendiri. Selagi belum ditetapkan, semua dipakai. */
    public function couriers(): array
    {
        $mine = $this->settings['couriers'] ?? null;
        $out = [];
        foreach (config('orderia.couriers') as $k => $c) {
            if (empty($c['hidden']) && ($mine === null || isset($mine[$k]))) {
                $out[$k] = ['fee' => $mine[$k] ?? $c['fee']] + $c;
            }
        }

        return $out;
    }
}
