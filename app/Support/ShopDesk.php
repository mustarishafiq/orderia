<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Product;
use App\Models\Shopfront;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Kedai online untuk pembeli. Harga, stok, caj pos dan potongan sentiasa dikira di sini,
 * bukan diambil daripada browser. Troli disimpan dalam sesi, jadi pembeli tak perlu akaun.
 */
class ShopDesk
{
    /** Jenis barang dan unit paling banyak dalam satu order. */
    public const LINES = 50;

    public const UNITS = 999;

    public static function shown(): Builder
    {
        return Product::where('active', true)->where('shop', true);
    }

    /** Sebab kedai belum boleh dibuka, kalau ada. */
    public static function lacks(?Shopfront $f, Team $t): ?string
    {
        return match (true) {
            ! $f?->exists => __('Save the shop settings first.'),
            ! $f->pays() => __('Choose at least one way to pay.'),
            ! $f->pickup && ! self::delivers($f, $t) => __('Choose at least one courier in Settings, or allow self pickup.'),
            ! self::shown()->exists() => __('Show at least one product in the shop.'),
            default => null,
        };
    }

    public static function delivers(Shopfront $f, Team $t): bool
    {
        return $f->deliver && array_diff_key($t->couriers(), ['self' => 1]) !== [];
    }

    // ---------- troli ----------

    /** @return array<int,int> id produk => bilangan */
    public static function cart(Request $r): array
    {
        return $r->session()->get(self::key(), []);
    }

    /** Barang yang disorok, habis atau terlebih dibetulkan di sini. @param array<int,int> $qty */
    public static function keep(Request $r, array $qty): array
    {
        $qty = array_slice(array_filter($qty, fn ($n) => $n > 0), 0, self::LINES, true);
        $ada = $qty ? self::shown()->whereIn('id', array_keys($qty))->with(['parts.stocks', 'stocks'])->get()->keyBy('id') : collect();
        $qty = array_filter(array_map(fn ($id) => isset($ada[$id]) ? max(0, min($qty[$id], self::most($ada[$id]))) : 0, array_combine(array_keys($qty), array_keys($qty))));
        $r->session()->put(self::key(), $qty);

        return $qty;
    }

    public static function forget(Request $r): void
    {
        $r->session()->forget(self::key());
    }

    private static function key(): string
    {
        return 'troli.'.app(Tenant::class)->id;
    }

    /** Paling banyak yang boleh dibeli sekarang. */
    public static function most(Product $p): int
    {
        // Sekali sahaja bagi setiap halaman, sebab senarai produk memanggilnya berkali-kali.
        $r = request()->attributes;
        $r->has('dijanji') || $r->set('dijanji', OrderDesk::promised());

        return max(0, min(self::UNITS, $p->free() - ($r->get('dijanji')[$p->id] ?? 0)));
    }

    /** Barang dalam troli ikut susunan ia dimasukkan. @param array<int,int> $qty */
    public static function lines(array $qty): Collection
    {
        $all = self::shown()->whereIn('id', array_keys($qty))->with(['parts.stocks', 'stocks'])->get()->keyBy('id');

        return collect(array_keys($qty))->map(fn ($id) => $all[$id] ?? null)->filter()->values();
    }

    /** @param array<int,int> $qty */
    public static function sub(array $qty): int
    {
        return $qty ? PriceDesk::sub(PriceDesk::steps(self::lines($qty)), $qty) : 0;
    }

    // ---------- order ----------

    /** Caj pos ikut peraturan courier kedai. Kosong selagi negeri belum dipilih. */
    public static function fee(Team $t, array $qty, ?string $state, string $pay): ?array
    {
        return $state && $qty ? AutoDesk::courier($t, ['state' => $state, 'pay' => $pay, 'channel' => 'website', 'send' => true] + AutoDesk::goods($t, self::lines($qty), $qty)) : null;
    }

    /** @param array<int,int> $qty */
    public static function buy(array $d, array $qty): Order
    {
        $self = $d['courier'] === 'self';

        return OrderDesk::create(['channel' => 'website', 'from_shop' => true, 'shipping' => $self ? 0 : null, 'discount' => 0] + ($self ? ['address' => null, 'postcode' => null, 'city' => null, 'state' => null] : []) + $d, $qty, null);
    }

    /** Halaman order untuk pembeli. Tandanya tak boleh diteka, jadi alamat ni sendiri yang jadi kunci. */
    public static function link(Order $o, ?Shopfront $f = null): ?string
    {
        $f ??= Shopfront::first();

        return $f ? route('shop.order', [$f->slug, $o->number, $o->slip()]) : null;
    }

    /** Apa yang pembeli perlu tahu sekarang: [ikon, warna, tajuk, ayat]. */
    public static function says(Order $o): array
    {
        $self = $o->courier === 'self';
        $owe = in_array($o->pay, Order::OWES, true) && ! $o->paid_at;

        return match ($o->status) {
            'cancelled' => ['silang', 'kn', __('This order is cancelled'), __('Contact the shop if this is wrong.')],
            'returned' => ['pulang', 'kn', __('This order was returned'), __('Contact the shop if you have a question.')],
            'done' => ['ok', 'hj', $self ? __('Order collected') : __('Order delivered'), __('Thank you for shopping with us.')],
            'shipped' => $self ? ['ok', 'hj', __('Order collected'), __('Thank you for shopping with us.')] : ['lori', '', __('Your order is on the way'), $o->tracking ? __('Use the tracking number below to follow it.') : __('The tracking number will appear here.')],
            'ready' => $self ? ['kedai', '', __('Ready to collect'), __('Show this page when you collect your items.')] : ['kotak', '', __('Your order is packed'), __('It is waiting for the courier to pick it up.')],
            'processing' => ['kotak', '', __('Your order is being prepared'), __('We are packing your items now.')],
            default => match (true) {
                $owe && $o->proof => ['jam', 'kn', __('We are checking your payment'), __('Your order moves on once the shop confirms it.')],
                $owe && $o->pay === 'online' => ['kad', 'kn', __('One step left: payment'), __('Your order is confirmed as soon as the payment goes through.')],
                $owe => ['bank', 'kn', __('Order received, please pay now'), __('Transfer the exact amount, then send the receipt here.')],
                default => ['ok', 'hj', __('Thank you, your order is in'), $self ? __('We will tell you when it is ready to collect.') : __('We will prepare it as soon as we can.')],
            },
        };
    }

    /** Cadangan alamat awam daripada nama kedai. */
    public static function suggest(string $name): string
    {
        $s = trim(Str::limit(Str::slug($name), 26, ''), '-');
        $s = strlen($s) < 3 ? 'kedai-'.Str::lower(Str::random(4)) : $s;

        return Shopfront::withoutGlobalScope('team')->where('slug', $s)->exists() ? substr($s, 0, 25).'-'.random_int(100, 999) : $s;
    }
}
