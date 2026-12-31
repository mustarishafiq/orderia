<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Dashboard
{
    /** Kiraan untuk menu dan tile. Satu pertanyaan sahaja, ditanya di setiap halaman. */
    public static function counts(): array
    {
        $rows = Order::toBase()->selectRaw('status, hold, count(*) as n')->groupBy('status', 'hold')->get();
        $c = ['new' => 0, 'processing' => 0, 'ready' => 0, 'shipped' => 0, 'done' => 0, 'returned' => 0, 'cancelled' => 0, 'hold' => 0, 'all' => 0, 'address' => 0, 'stock' => 0, 'unpaid' => 0, 'link' => 0, 'cancel' => 0, 'store' => 0];
        foreach ($rows as $r) {
            $c['all'] += $r->n;
            if ($r->status === 'new' && $r->hold) {
                $c['hold'] += $r->n;
                $c[$r->hold] += $r->n;
            } else {
                $c[$r->status] += $r->n;
            }
        }

        $ask = Order::asking()->toBase()->selectRaw("count(*) as n, sum(case when status = 'new' and hold is not null then 1 else 0 end) as held")->first();
        $c['cancel'] = (int) $ask->n;
        $c['hold'] += $ask->n - (int) $ask->held;
        $odd = Order::stuck()->toBase()->selectRaw("count(*) as n, sum(case when status = 'new' and hold is not null then 1 else 0 end) as held")->first();
        $c['store'] = (int) $odd->n;
        $c['hold'] += $odd->n - (int) $odd->held;

        return $c;
    }

    /** Jualan selepas duit yang dipulangkan, sama seperti dalam Laporan. */
    private const NET = "(orders.total - (select coalesce(sum(r.refund), 0) from order_returns r where r.order_id = orders.id and r.refunded_at is not null and r.status != 'cancelled'))";

    public static function returns(): array
    {
        $n = OrderReturn::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all() + ['waiting' => 0, 'refund' => 0, 'done' => 0, 'cancelled' => 0];

        return $n + ['all' => array_sum($n), 'todo' => $n['waiting'] + $n['refund']];
    }

    public static function today(): array
    {
        $now = now();
        $day = fn (Carbon $a, Carbon $b) => Order::whereNotIn('status', Order::VOID)->where('created_at', '>=', $a)->where('created_at', '<', $b);
        $sum = function ($q) {
            $r = $q->toBase()->selectRaw('count(*) as n, coalesce(sum('.self::NET.'), 0) as rm')->first();

            return ['n' => (int) $r->n, 'rm' => (int) $r->rm, 'avg' => $r->n ? intdiv((int) $r->rm, (int) $r->n) : 0];
        };
        $start = $now->copy()->startOfDay();
        $y0 = $start->copy()->subDay();
        $a = $sum($day($start, $now->copy()->addSecond()));
        // Banding dengan semalam pada jam yang sama, bukan semalam penuh.
        $b = $sum($day($y0, $now->copy()->subDay()));
        $up = fn ($k) => $b[$k] ? (int) round(($a[$k] - $b[$k]) / $b[$k] * 100) : null;
        $hours = function ($from, $to) use ($day) {
            $h = array_fill(0, 24, ['n' => 0, 'rm' => 0]);
            foreach ($day($from, $to)->toBase()->selectRaw('created_at, '.self::NET.' as rm')->get() as $o) {
                $i = (int) substr($o->created_at, 11, 2);
                $h[$i]['n']++;
                $h[$i]['rm'] += (int) $o->rm;
            }

            return $h;
        };
        $channels = $day($start, $now->copy()->addSecond())->toBase()->selectRaw('channel, count(*) as n, sum('.self::NET.') as rm')->groupBy('channel')->orderByDesc('rm')->get()
            ->map(fn ($r) => ['key' => $r->channel, 'n' => (int) $r->n, 'rm' => (int) $r->rm, 'pct' => $a['rm'] ? round($r->rm / $a['rm'] * 100) : 0] + config("orderia.channels.$r->channel"));

        return ['sum' => $a, 'up' => ['n' => $up('n'), 'rm' => $up('rm'), 'avg' => $up('avg')], 'hour' => $now->hour,
            'hours' => $hours($start, $now->copy()->addSecond()), 'before' => $hours($y0, $start), 'channels' => $channels];
    }

    public static function best(int $days = 7)
    {
        return DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->join('products as p', 'p.id', '=', 'i.product_id')
            ->where('o.team_id', app(Tenant::class)->id)->whereNotIn('o.status', Order::VOID)->where('o.created_at', '>=', today()->subDays($days - 1))
            ->groupBy('p.id', 'p.name', 'p.variant', 'p.photo')->selectRaw('p.id, p.name, p.variant, p.photo, sum(i.qty) as qty, sum(i.qty * i.price) as rm')
            ->orderByDesc('rm')->limit(5)->get();
    }

    /** Parcel yang belum diserah, ikut courier: berapa dah siap daripada semua. */
    public static function pickup()
    {
        return Order::whereIn('status', ['new', 'processing', 'ready'])->whereNull('hold')->toBase()
            ->selectRaw("courier, count(*) as n, sum(case when status = 'ready' then 1 else 0 end) as ready")->groupBy('courier')->orderByDesc('n')->limit(5)->get()
            ->map(fn ($r) => ['key' => $r->courier, 'n' => (int) $r->n, 'ready' => (int) $r->ready] + config("orderia.couriers.$r->courier"));
    }

    public static function low()
    {
        return Product::physical()->where('active', true)->whereRaw('on_hand <= reserved + low_at')->orderByRaw('on_hand - reserved')->limit(5)->get();
    }
}
