<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\Promo;
use App\Models\Team;
use Illuminate\Validation\ValidationException;

/**
 * Satu tempat untuk harga jual: order manual, ejen, kaunter dan import Excel semua bertanya di sini.
 *
 * Setiap produk ada tangga harga: harga seunit mula dari bilangan tertentu. Promosi dan harga borong
 * tak bertindih, yang paling murah dipakai. Kod diskaun ditolak kemudian daripada jumlah barang.
 */
class PriceDesk
{
    /**
     * Tangga harga setiap produk, sentiasa bermula dari 1 unit dan makin murah.
     *
     * @param  iterable<Product>  $products
     * @return array<int,list<array{0:int,1:int,2:?string,3:?int}>> id produk => [mula dari, harga, tier atau promo, id promosi]
     */
    public static function steps(iterable $products): array
    {
        $products = collect($products);
        $promos = Promo::running()->with('products:id')->orderBy('id')->get()->map(fn (Promo $p) => [$p, $p->products->pluck('id')->flip()]);
        $tiers = PriceTier::whereIn('product_id', $products->pluck('id'))->orderBy('min_qty')->get()->groupBy('product_id');
        $out = [];
        foreach ($products as $p) {
            $best = [1, $p->price, null, null];
            foreach ($promos as [$x, $ids]) {
                if (($x->everything || $ids->has($p->id)) && ($rm = $x->price($p->price)) < $best[1]) {
                    $best = [1, $rm, 'promo', $x->id];
                }
            }
            $steps = [$best];
            foreach ($tiers[$p->id] ?? [] as $t) {
                $t->price < end($steps)[1] && $steps[] = [$t->min_qty, $t->price, 'tier', null];
            }
            $out[$p->id] = $steps;
        }

        return $out;
    }

    /** Anak tangga untuk bilangan ni. app.js guna cara yang sama. */
    public static function at(array $steps, int $qty): array
    {
        $now = $steps[0];
        foreach ($steps as $s) {
            $s[0] <= $qty && $now = $s;
        }

        return $now;
    }

    /** @param array<int,int> $qty id produk => bilangan */
    public static function sub(array $steps, array $qty): int
    {
        return (int) array_sum(array_map(fn ($id) => self::at($steps[$id], $qty[$id])[1] * $qty[$id], array_keys($qty)));
    }

    /** Tangga dalam bentuk yang app.js baca. */
    public static function json(array $steps): string
    {
        return json_encode(array_map(fn ($s) => [$s[0], $s[1]], $steps));
    }

    /** Ada kod yang boleh dipakai hari ini. Kedai yang tak guna kod tak perlu nampak medannya. */
    public static function hasCodes(): bool
    {
        return Coupon::running()->exists() || PointDesk::prefs(Team::find(app(Tenant::class)->id))->on;
    }

    /**
     * Semak kod. $sub null bermaksud jumlah belum diketahui. $strict bermaksud order sedang disimpan,
     * jadi nombor telefon mesti ada kalau kod dihadkan kepada setiap pembeli.
     */
    public static function coupon(mixed $code, ?int $sub, ?string $phone, bool $strict = true): ?Coupon
    {
        $code = Coupon::clean($code);
        if ($code === '') {
            return null;
        }
        $c = Coupon::where('code', $code)->first() ?? self::no(__('Code :c does not exist.', ['c' => mb_substr($code, 0, 20)]));
        match ($c->state()) {
            'off' => self::no(__('Code :c is switched off.', ['c' => $code])),
            'soon' => self::no(__('Code :c starts on :d.', ['c' => $code, 'd' => $c->starts_on->translatedFormat('j M Y')])),
            'ended' => self::no(__('Code :c ended on :d.', ['c' => $code, 'd' => $c->ends_on->translatedFormat('j M Y')])),
            default => null,
        };
        $c->max_uses && $c->used() >= $c->max_uses && self::no(__('Code :c is used up.', ['c' => $code]));
        // Kod daripada mata ganjaran hanya untuk pelanggan yang menukarnya.
        if ($c->customer_id) {
            $strict && ! $phone && self::no(__('Code :c needs the buyer\'s phone number.', ['c' => $code]));
            $phone && $phone !== $c->customer?->phone && self::no(__('Code :c belongs to another phone number.', ['c' => $code]));
        }
        if ($c->per_buyer) {
            $strict && ! $phone && self::no(__('Code :c needs the buyer\'s phone number.', ['c' => $code]));
            $phone && $c->used($phone) >= $c->per_buyer && self::no(__('This phone number has already used code :c.', ['c' => $code]));
        }
        $sub !== null && $sub < $c->min_spend && self::no(__('Code :c needs at least :rm of products.', ['c' => $code, 'rm' => rm($c->min_spend)]));

        return $c;
    }

    private static function no(string $why): never
    {
        throw ValidationException::withMessages(['coupon' => $why]);
    }
}
