<?php

namespace App\Support;

use App\Models\Basket;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shopfront;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Troli yang ditinggalkan masa nak bayar. Disimpan hanya selagi pembeli benarkan, satu untuk setiap nombor,
 * dan dipadam sendiri. Staf yang menghantar mesejnya, jadi tiada apa yang dihantar tanpa orang tahu.
 */
class BasketDesk
{
    /** Minit sebelum troli dikira ditinggalkan. */
    public const WAIT = 60;

    /** Hari troli yang ditinggalkan disimpan. */
    public const KEEP = 14;

    /** Hari selepas diingatkan yang order masih dikira hasil peringatan. */
    public const CREDIT = 7;

    /** Had troli baru sehari untuk satu kedai, supaya bot tak boleh memenuhkan senarai. */
    private const DAILY = 1000;

    /** @param array<int,int> $qty */
    public static function keep(string $form, string $phone, ?string $name, array $qty, string $lang): void
    {
        $lines = ShopDesk::lines($qty);
        $qty = array_intersect_key($qty, $lines->keyBy('id')->all());
        if (! $qty || ! preg_match('/^\d{10,15}$/', $phone)) {
            return;
        }
        // Permintaan yang sampai lewat, selepas order dihantar.
        if (Order::where('token', $form)->exists() || Order::where('phone', $phone)->where('created_at', '>=', now()->subMinutes(10))->exists()
            || Customer::where('phone', $phone)->whereNotNull('wa_stopped_at')->exists()) {
            self::forget($form);

            return;
        }
        Basket::where('form', $form)->where('phone', '!=', $phone)->whereNull('order_id')->delete();
        $b = Basket::where('phone', $phone)->first();
        if (! $b && Basket::where('created_at', '>=', now()->subDay())->count() >= self::DAILY) {
            return;
        }
        $d = ['form' => $form, 'name' => Str::limit(Str::squish((string) $name), 100, '') ?: $b?->name, 'lang' => $lang, 'items' => $qty, 'total' => ShopDesk::sub($qty), 'seen_at' => now()];
        $b ??= Basket::createOrFirst(['phone' => $phone], $d + ['key' => Str::random(24)]);
        // Kali lain dia datang membeli, dia boleh diingatkan semula.
        $b->update($d + ($b->reminded_at?->lt(now()->subDays(self::CREDIT)) ? ['reminded_at' => null, 'user_id' => null] : []));
    }

    /** Pembeli tak mahu diingatkan, atau trolinya dah kosong. */
    public static function forget(string $form): void
    {
        Basket::where('form', $form)->whereNull('order_id')->delete();
    }

    /** Dipanggil bila order dibuat, sama ada di kedai online, oleh staf atau melalui API. Maklumat peribadinya dah ada dalam order. */
    public static function bought(Order $o): void
    {
        if (! $o->phone && ! $o->token) {
            return;
        }
        foreach (Basket::whereNull('order_id')->where(fn ($q) => $q->where('phone', $o->phone ?? '')->when($o->token, fn ($w, $t) => $w->orWhere('form', $t)))->get() as $b) {
            $b->reminded_at?->gte(now()->subDays(self::CREDIT)) ? $b->update(['order_id' => $o->id, 'name' => null, 'phone' => null, 'form' => null]) : $b->delete();
        }
    }

    public static function link(Basket $b, Shopfront $f): string
    {
        return route('shop.basket', [$f->slug, $b->key]);
    }

    /** Mesej dalam bahasa yang pembeli guna di kedai. */
    public static function message(Basket $b, Shopfront $f, Team $t): string
    {
        $all = Product::whereIn('id', array_keys($b->items))->get()->keyBy('id');
        $names = collect($b->items)->map(fn ($n, $id) => isset($all[$id]) ? "$n x ".trim($all[$id]->name.' '.$all[$id]->variant) : null)->filter()->values();
        $l = $b->lang;
        $hi = $b->name ? __('Hi :name,', ['name' => $b->name], $l) : __('Hi,', [], $l);
        $list = $names->take(5)->map(fn ($x) => "- $x")->implode("\n").($names->count() > 5 ? "\n".__('and :n more', ['n' => $names->count() - 5], $l) : '');

        return "$hi ".__('your items are still in your cart at :shop:', ['shop' => $t->name], $l)."\n\n$list\n\n".__('Continue your order here: :url', ['url' => self::link($b, $f)], $l)."\n\n".__('Changed your mind? You can ignore this message.', [], $l);
    }

    /** @param Collection<int,Basket> $rows @return Collection<int,Product> */
    public static function goods(Collection $rows): Collection
    {
        return Product::whereIn('id', $rows->flatMap(fn ($b) => array_keys($b->items))->unique())->get()->keyBy('id');
    }

    /** @return array{sum:int,n:int,won:int} nilai yang menunggu, dan order yang jadi dalam 30 hari */
    public static function sums(): array
    {
        $o = Order::whereIn('id', Basket::won()->where('updated_at', '>=', now()->subDays(30))->select('order_id'));

        return ['sum' => (int) Basket::waiting()->sum('total'), 'n' => $o->count(), 'won' => (int) $o->sum('total')];
    }

    public static function prune(): int
    {
        return Basket::withoutGlobalScope('team')->where(fn ($q) => $q->whereNull('order_id')->where('seen_at', '<', Carbon::now()->subDays(self::KEEP)))
            ->orWhere(fn ($q) => $q->whereNotNull('order_id')->where('updated_at', '<', Carbon::now()->subDays(90)))->delete();
    }

    public static function mark(Basket $b, User $by): void
    {
        $b->update(['reminded_at' => now(), 'user_id' => $by->id]);
    }
}
