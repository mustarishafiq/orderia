<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $hidden = ['tax'];

    protected function casts(): array
    {
        return ['tax' => 'encrypted:array', 'past_at' => 'datetime'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Mata ganjaran yang masuk dan keluar. */
    public function pointMoves(): HasMany
    {
        return $this->hasMany(PointMove::class);
    }

    /** Order daripada sistem lama. */
    public function past(): HasMany
    {
        return $this->hasMany(PastOrder::class);
    }

    public function scopeSearch(Builder $q, ?string $s): void
    {
        $s = trim((string) $s);
        if ($s === '') {
            return;
        }
        $n = telefon($s);
        $q->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('city', "%$s%")->when(strlen($n) > 3, fn ($p) => $p->orWhereLike('phone', "%$n%")));
    }
}
