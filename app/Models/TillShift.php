<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu syif di satu kaunter, daripada wang permulaan sampai laci dikira semula. */
class TillShift extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['live' => 1];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function scopeOpen(Builder $q): void
    {
        $q->where('live', 1)->orderBy('id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closer_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderByDesc('id');
    }

    public function moves(): HasMany
    {
        return $this->hasMany(TillMove::class)->orderByDesc('id');
    }

    /** Lebih kalau positif, kurang kalau negatif. */
    public function gap(): int
    {
        return (int) $this->counted - (int) $this->expected;
    }

    /** @return array{0:string,1:string} keadaan laci dan warnanya */
    public function result(): array
    {
        return match (true) {
            (bool) $this->live => [__('Open'), 'o-new'],
            $this->gap() === 0 => [__('Balanced'), 's-ok'],
            $this->gap() > 0 => [__('Over :rm', ['rm' => rm($this->gap())]), 's-low'],
            default => [__('Short :rm', ['rm' => rm(-$this->gap())]), 's-out'],
        };
    }
}
