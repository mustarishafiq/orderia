<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Review;
use App\Models\Shopfront;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ulasan produk. Hanya pembeli yang dah terima barang dari kedai online boleh menulis,
 * dan orang lain hanya nampak yang kedai dah luluskan. Rating dikira daripada yang ditunjuk.
 */
class ReviewDesk
{
    /** Hari selepas barang diterima yang ulasan masih boleh ditulis atau diubah. */
    public const DAYS = 90;

    /** Pembeli dianggap dah terima barang, dan masih dalam tempoh untuk mengulas. */
    public static function open(Order $o, ?Shopfront $f = null): bool
    {
        $at = self::got($o);

        return $at && $at->gte(now()->subDays(self::DAYS)) && ($f ?? Shopfront::mine())?->reviews;
    }

    /** Tak semua courier memberitahu bila parcel sampai, jadi sehari selepas dihantar pun dikira. */
    private static function got(Order $o): ?Carbon
    {
        return match (true) {
            ! $o->from_shop => null,
            $o->status === 'done' => $o->done_at,
            $o->status === 'shipped' && ($o->courier === 'self' || $o->shipped_at?->lte(now()->subDay())) => $o->shipped_at,
            default => null,
        };
    }

    /** Satu baris untuk setiap produk, walaupun ia ada dua kali dalam order. */
    public static function items(Order $o): Collection
    {
        return $o->items->filter(fn ($i) => $i->product)->unique('product_id')->values();
    }

    /**
     * @param  array<int,array{stars:int,text:?string,photo:?UploadedFile,drop:bool}>  $in  id produk => isi
     * @return int bilangan ulasan yang disimpan
     */
    public static function write(Order $o, array $in): int
    {
        $new = array_map(fn ($x) => Photos::store($x['photo']), $in);
        $old = [];
        try {
            $n = DB::transaction(function () use ($o, $in, $new, &$old) {
                Order::lockForUpdate()->find($o->id);
                $had = Review::where('order_id', $o->id)->get()->keyBy('product_id');
                $n = 0;
                foreach ($in as $id => $x) {
                    $v = $had[$id] ?? new Review(['order_id' => $o->id, 'product_id' => $id]);
                    $was = $v->photo;
                    $v->fill(['stars' => $x['stars'], 'text' => $x['text'], 'photo' => $new[$id] ?? ($x['drop'] ? null : $was)]);
                    if (! $v->isDirty()) {
                        continue;
                    }
                    // Yang diubah perlu disemak semula, supaya isi yang dah lulus tak boleh ditukar senyap-senyap.
                    $v->fill(['name' => self::mask($o->name), 'shown' => null, 'sent_at' => now()])->save();
                    $was !== $v->photo && $old[] = $was;
                    $n++;
                }

                return $n;
            });
        } catch (\Throwable $e) {
            array_map(Photos::drop(...), $new);

            throw $e;
        }
        array_map(Photos::drop(...), $old);

        return $n;
    }

    /** "Hanis Rahim" jadi "Hanis R.", supaya nama penuh pembeli tak terdedah. */
    public static function mask(?string $name): ?string
    {
        $w = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        if (! $w || ! preg_match('/^\p{L}/u', $w[0]) || preg_match('/\d{4}|@/', $w[0])) {
            return null;
        }

        return Str::limit($w[0], 24, '').(isset($w[1]) && preg_match('/^\p{L}/u', $w[1]) ? ' '.mb_strtoupper(mb_substr($w[1], 0, 1)).'.' : '');
    }

    /** @param iterable<int> $ids @return array<int,array{float,int}> id produk => [purata, bilangan] */
    public static function scores(iterable $ids): array
    {
        return Review::shown()->whereIn('product_id', collect($ids)->all())->toBase()->selectRaw('product_id, avg(stars) as a, count(*) as n')->groupBy('product_id')->get()
            ->mapWithKeys(fn ($x) => [$x->product_id => [round((float) $x->a, 1), (int) $x->n]])->all();
    }

    /** Bilangan untuk setiap bintang, 5 dulu. @return array{n:int,avg:float,bars:array<int,int>} */
    public static function spread(?int $product = null): array
    {
        $c = Review::shown()->when($product, fn ($q) => $q->where('product_id', $product))->toBase()->selectRaw('stars, count(*) as n')->groupBy('stars')->pluck('n', 'stars');
        $bars = [];
        foreach ([5, 4, 3, 2, 1] as $s) {
            $bars[$s] = (int) ($c[$s] ?? 0);
        }
        $n = array_sum($bars);

        return ['n' => $n, 'avg' => $n ? round(array_sum(array_map(fn ($s, $x) => $s * $x, array_keys($bars), $bars)) / $n, 1) : 0.0, 'bars' => $bars];
    }
}
