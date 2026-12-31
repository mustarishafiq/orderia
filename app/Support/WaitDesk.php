<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Product;
use App\Models\Shopfront;
use App\Models\Team;
use App\Models\User;
use App\Models\Wait;
use Illuminate\Support\Str;

/**
 * Pembeli yang menunggu produk yang habis. Bila stok masuk, staf dapat senarai siapa yang perlu diberitahu,
 * yang paling lama menunggu dulu. Staf sendiri yang menghantar mesejnya.
 */
class WaitDesk
{
    /** Hari permintaan disimpan selagi stok belum masuk. */
    public const KEEP = 90;

    /** Hari selepas diberitahu sebelum nombor dipadam. */
    public const AFTER = 14;

    /** Hari selepas diberitahu yang order masih dikira hasilnya. */
    public const CREDIT = 7;

    /** Had permintaan baru sehari untuk satu kedai, supaya bot tak boleh memenuhkan senarai. */
    private const DAILY = 1000;

    /** Kosong bila had hari ini dah cukup. */
    public static function ask(Product $p, string $phone, ?string $name, string $lang): ?Wait
    {
        $w = Wait::where('product_id', $p->id)->where('phone', $phone)->first();
        if (! $w && Wait::where('created_at', '>=', now()->subDay())->count() >= self::DAILY) {
            return null;
        }
        $d = ['name' => Str::squish((string) $name) ?: $w?->name, 'lang' => $lang];
        $w ??= Wait::createOrFirst(['product_id' => $p->id, 'phone' => $phone], $d + ['key' => Str::random(24), 'asked_at' => now()]);
        // Yang dah diberitahu tapi terlepas stoknya boleh minta semula. Yang masih menunggu kekal giliran asal.
        $w->update($d + ($w->told_at ? ['asked_at' => now(), 'told_at' => null, 'user_id' => null] : []));

        return $w;
    }

    /** Produk yang ditunggu dan boleh dibeli di kedai sekarang. @return list<int> */
    public static function ready(): array
    {
        $ids = Wait::waiting()->distinct()->pluck('product_id');

        return $ids->isEmpty() ? [] : ShopDesk::shown()->whereIn('id', $ids)->with('parts.stocks')->get()->filter(fn ($p) => ShopDesk::most($p) > 0)->modelKeys();
    }

    /** Dipanggil bila order dibuat, sama ada di kedai online, oleh staf atau melalui API. */
    public static function bought(Order $o): void
    {
        if (! $o->phone) {
            return;
        }
        foreach (Wait::whereNull('order_id')->where('phone', $o->phone)->whereIn('product_id', $o->items()->select('product_id'))->get() as $w) {
            $w->told_at?->gte(now()->subDays(self::CREDIT)) ? $w->update(['order_id' => $o->id, 'name' => null, 'phone' => null]) : $w->delete();
        }
    }

    /** Mesej dalam bahasa yang pembeli guna di kedai. */
    public static function message(Wait $w, Shopfront $f, Team $t): string
    {
        $l = $w->lang;
        $hi = $w->name ? __('Hi :name,', ['name' => $w->name], $l) : __('Hi,', [], $l);

        return "$hi ".__(':p is back in stock at :shop.', ['p' => trim($w->product->name.' '.$w->product->variant), 'shop' => $t->name], $l)
            ."\n\n".__('Order here: :url', ['url' => route('shop.item', [$f->slug, $w->product_id])], $l)
            ."\n\n".__('You asked us to tell you. If you no longer need it, ignore this message.', [], $l);
    }

    public static function mark(Wait $w, User $by): void
    {
        $w->update(['told_at' => now(), 'user_id' => $by->id]);
    }

    public static function prune(): int
    {
        return Wait::withoutGlobalScope('team')->where(fn ($q) => $q->whereNull('order_id')->where('asked_at', '<', now()->subDays(self::KEEP)))
            ->orWhere(fn ($q) => $q->whereNull('order_id')->where('told_at', '<', now()->subDays(self::AFTER)))
            ->orWhere(fn ($q) => $q->whereNotNull('order_id')->where('updated_at', '<', now()->subDays(90)))->delete();
    }
}
