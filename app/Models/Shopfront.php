<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTeam;
use App\Support\PayDesk;
use Illuminate\Database\Eloquent\Model;

/** Tetapan kedai online: alamat awam, cara bayar dan cara hantar. */
class Shopfront extends Model
{
    use BelongsToTeam;

    /** Bentuk alamat awam: huruf kecil, nombor dan sengkang di tengah. */
    public const SLUG = '[a-z0-9](?:[a-z0-9-]{1,28})[a-z0-9]';

    protected $guarded = ['id'];

    protected $attributes = ['open' => false, 'cod' => true, 'bank' => false, 'online' => false, 'deliver' => true, 'pickup' => false, 'reviews' => true, 'baskets' => true, 'waits' => true];

    protected function casts(): array
    {
        return ['open' => 'boolean', 'cod' => 'boolean', 'bank' => 'boolean', 'online' => 'boolean', 'deliver' => 'boolean', 'pickup' => 'boolean', 'reviews' => 'boolean', 'baskets' => 'boolean', 'waits' => 'boolean'];
    }

    public static function mine(): ?self
    {
        return self::first();
    }

    /** @return list<string> */
    public function pays(): array
    {
        // Cara yang tak perlu disemak kedai diletak dulu.
        return array_keys(array_filter(['online' => $this->online && once(fn () => PayDesk::offered() !== null), 'bank' => $this->bank && $this->bank_account, 'cod' => $this->cod]));
    }

    public function url(): string
    {
        return route('shop', $this->slug);
    }

    /** Gambar yang boleh dibuka orang luar. Hanya untuk produk dalam kedai dan gambar depan. */
    public function photo(string $path): string
    {
        return route('shop.photo', [$this->slug, basename($path)]);
    }
}
