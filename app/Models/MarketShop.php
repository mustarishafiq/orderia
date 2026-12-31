<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\Market\Client;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu kedai di marketplace. Kekal selepas diputuskan, supaya order lama tak masuk dua kali kalau disambung semula. */
class MarketShop extends Model
{
    use BelongsToTeam;

    protected $guarded = ['id'];

    protected $hidden = ['access_token', 'refresh_token', 'cipher'];

    protected $attributes = ['demo' => false, 'push_stock' => false, 'tell' => false];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'cipher' => 'encrypted', 'demo' => 'boolean', 'push_stock' => 'boolean', 'tell' => 'boolean', 'places' => 'array']
            + array_fill_keys(['expires_at', 'relogin_at', 'broken_at', 'since', 'synced_at', 'listed_at', 'chat_at', 'chat_try_at'], 'datetime');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    public function api(): Client
    {
        return Client::for($this);
    }

    /** Kedai sendiri di Shopify, bukan marketplace. */
    public function own(): bool
    {
        return Client::ALL[$this->market]::OWN;
    }

    public function info(): array
    {
        return config("orderia.channels.$this->market");
    }

    /** Masih disambung, walaupun mungkin perlu log masuk semula. */
    public function scopeOpen(Builder $q): void
    {
        $q->whereNotNull('claim');
    }

    /** Log masuk hampir tamat dan tak boleh dipanjangkan sendiri. */
    public function ending(): bool
    {
        return $this->works() && $this->relogin_at?->lt(now()->addDays(7));
    }

    public function works(): bool
    {
        return $this->claim && ! $this->broken_at;
    }
}
