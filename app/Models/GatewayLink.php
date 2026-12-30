<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Akaun Billplz atau CHIP satu kedai. Duit pembeli terus masuk ke akaun ni, tak melalui Orderia. */
class GatewayLink extends Model
{
    use BelongsToTeam;

    public const KINDS = ['billplz' => ['name' => 'Billplz', 'mark' => 'B', 'color' => '#2f6fd0'], 'chip' => ['name' => 'CHIP', 'mark' => 'C', 'color' => '#12715f']];

    /** Pilihan tempoh sebelum order yang tak dibayar dibatalkan, dalam jam. */
    public const HOURS = [1, 3, 6, 12, 24, 48, 72, 0];

    protected $guarded = ['id'];

    protected $hidden = ['secret', 'sign', 'hook'];

    protected $attributes = ['test' => false, 'demo' => false, 'hours' => 24];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'sign' => 'encrypted', 'test' => 'boolean', 'demo' => 'boolean', 'hours' => 'integer'] + array_fill_keys(['ended_at', 'broken_at', 'sign_bad_at', 'failed_at'], 'datetime');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Akaun yang sedang dipakai. */
    public static function mine(): ?self
    {
        return self::whereNull('ended_at')->latest('id')->first();
    }

    /** Alamat untuk berita bayaran. */
    public function news(): string
    {
        return route('webhooks.payments', $this->hook);
    }

    public function info(): array
    {
        return self::KINDS[$this->kind];
    }

    public function name(): string
    {
        return $this->demo ? __('Sample bank') : $this->info()['name'];
    }

    public function modeName(): string
    {
        return $this->demo ? __('Trial mode') : ($this->test ? __('Test mode') : __('Connected'));
    }
}
