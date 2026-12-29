<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Team extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    /** Alamat ambil parcel, berat dan saiz biasa. Kosong selagi belum lengkap. */
    public function pickup(): ?array
    {
        return $this->settings['pickup'] ?? null;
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
