<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Akaun Billplz atau CHIP pemilik sistem. Sama bentuk dengan akaun kedai, tapi bukan milik mana-mana kedai. */
class BillingLink extends GatewayLink
{
    protected $table = 'billing_links';

    protected $attributes = ['test' => false, 'demo' => false];

    /** Tiada skop kedai di sini. */
    protected static function bootBelongsToTeam(): void {}

    public static function mine(): ?self
    {
        return self::whereNull('ended_at')->latest('id')->first();
    }

    public function bills(): HasMany
    {
        return $this->hasMany(SubBill::class);
    }

    public function news(): string
    {
        return route('webhooks.billing', $this->hook);
    }
}
