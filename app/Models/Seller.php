<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\Commission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** Orang yang bawa jualan: staf jualan, atau ejen luar. Ejen boleh ada login sendiri. */
class Seller extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $attributes = ['active' => true];

    protected $hidden = ['account'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'account' => 'encrypted'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(CommissionPayout::class);
    }

    public function scopeOpen(Builder $q): void
    {
        $q->where('active', true);
    }

    /** Penjual yang boleh dipilih, ikut id. */
    public static function choices(): Collection
    {
        return self::open()->with('user')->orderBy('name')->get()->keyBy('id');
    }

    /** Rekod penjual milik staf ni sendiri. */
    public static function mine(User $u): ?self
    {
        return self::open()->where('user_id', $u->id)->first();
    }

    public function kindName(): string
    {
        return $this->isStaff() ? __('Sales staff') : __('Agent');
    }

    public function rateText(Team $t): string
    {
        return Commission::say($this->com_kind ? $this : Commission::usual($t));
    }

    public function isStaff(): bool
    {
        return $this->user_id && ! $this->user?->isAgent();
    }

    /** Gambar staf, atau huruf pertama nama ejen. */
    public function face(): object
    {
        return (object) ['id' => $this->id, 'name' => $this->name, 'photo' => $this->user?->photo];
    }
}
