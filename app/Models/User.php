<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable implements HasLocalePreference
{
    use Notifiable;

    /** Admin buat semua. Jualan urus order dan pelanggan. Stor pack dan jaga stok. Ejen luar (agent) bukan staf, dan akaunnya dibuat di halaman Komisen. */
    public const ROLES = ['admin', 'sales', 'store'];

    protected $guarded = ['id'];

    protected $attributes = ['active' => true, 'role' => 'sales'];

    protected $hidden = ['password', 'remember_token', 'invite_hash', 'two_secret', 'two_codes', 'two_step'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'active' => 'boolean', 'bell' => 'array', 'told' => 'array', 'operator' => 'boolean', 'two_secret' => 'encrypted', 'two_codes' => 'encrypted:array', 'two_at' => 'datetime', 'invite_expires_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Nama dalam komisen ikut nama staf.
        static::updated(function (self $u): void {
            $u->wasChanged('name') && Seller::withoutGlobalScopes()->where('user_id', $u->id)->update(['name' => $u->name]);
        });
        // Staf yang tak lagi menjawab chat melepaskan chatnya kepada orang lain.
        static::updated(function (self $u): void {
            $u->wasChanged(['active', 'role']) && ! ($u->active && in_array($u->role, ['admin', 'sales'], true)) && $u->freeChats();
        });
        static::deleted(fn (self $u) => $u->freeChats());
    }

    private function freeChats(): void
    {
        Chat::withoutGlobalScopes()->where('user_id', $this->id)->update(['user_id' => null, 'given_at' => null]);
    }

    public function preferredLocale(): string
    {
        return $this->locale ?? config('app.locale');
    }

    /** Model ini tiada skop automatik kerana log masuk berlaku sebelum syarikat diketahui. */
    public function scopeOurs(Builder $q): void
    {
        $q->where('team_id', app(Tenant::class)->id ?? 0);
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return static::ours()->whereKey($value)->firstOrFail();
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(PushDevice::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Ejen luar: hanya nampak order dan komisen sendiri. */
    public function isAgent(): bool
    {
        return $this->role === 'agent';
    }

    public function scopeStaff(Builder $q): void
    {
        $q->whereIn('role', self::ROLES);
    }

    public function roleName(): string
    {
        return ['admin' => __('Admin'), 'sales' => __('Sales'), 'store' => __('Store'), 'agent' => __('Agent')][$this->role];
    }

    /** Pautan sekali guna untuk tetapkan e-mel dan kata laluan. */
    public function newInvite(): string
    {
        $token = Str::random(40);
        $this->forceFill(['invite_hash' => hash('sha256', $token), 'invite_expires_at' => now()->addDays(7)])->save();

        return route('invite', $token);
    }

    public function initials(): string
    {
        return inisial($this->name);
    }
}
