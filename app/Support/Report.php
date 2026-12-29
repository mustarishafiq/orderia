<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Laporan ikut tarikh order dibuat. Semua duit dalam sen.
 *
 * Jualan = barang + pos - diskaun - duit yang dah dipulangkan. Order batal dan order yang balik semua tak dikira.
 * Untung = jualan - caj courier - kos barang - caj COD - caj marketplace selepas order selesai - komisen penjual. Kalau courier ditempah dalam sistem, caj sebenar dipakai.
 * Kalau tak, pos yang pelanggan bayar dianggap habis untuk courier. Kos barang termasuk unit yang balik rosak atau hilang, walaupun ordernya tak lagi dikira jualan.
 */
class Report
{
    public const ZERO = ['n' => 0, 'goods' => 0, 'postage' => 0, 'courier' => 0, 'discount' => 0, 'refund' => 0, 'cost' => 0, 'fee' => 0, 'commission' => 0];

    /** Lebih lama daripada ini, graf dan jadual dikumpul ikut bulan. */
    public const DAYS = 92;

    /** @var array<int,object>|null angka bagi setiap hari dan saluran */
    private ?array $cells = null;

    /** $to ialah saat pertama selepas tempoh. */
    public function __construct(public Carbon $from, public Carbon $to) {}

    /** @param array{range?:mixed,from?:mixed,to?:mixed} $q */
    public static function range(array $q): array
    {
        $today = today();
        $day = function ($v) {
            try {
                return is_string($v) && preg_match('/^\d{4}-\d\d-\d\d$/', $v) ? Carbon::createFromFormat('!Y-m-d', $v) : null;
            } catch (\Throwable) {
                return null;
            }
        };
        $a = $day($q['from'] ?? null);
        $b = $day($q['to'] ?? null);
        if ($a && $b) {
            [$a, $b] = $a->gt($b) ? [$b, $a] : [$a, $b];
            $b = $b->min($today);
            // Paling lama setahun, supaya satu laporan tak membebankan sistem.
            $a = $a->min($b)->max($b->copy()->subDays(365));

            return ['custom', $a->copy(), $b->copy()];
        }
        $k = in_array($q['range'] ?? null, ['today', '30', 'month', 'last'], true) ? $q['range'] : '7';

        return [$k, ...match ($k) {
            'today' => [$today->copy(), $today],
            '7' => [$today->copy()->subDays(6), $today],
            '30' => [$today->copy()->subDays(29), $today],
            'month' => [$today->copy()->startOfMonth(), $today],
            'last' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->startOfMonth()->subDay()],
        }];
    }

    public static function between(Carbon $first, Carbon $last): self
    {
        return new self($first->copy()->startOfDay(), $last->copy()->startOfDay()->addDay());
    }

    /** Tempoh sama panjang sebelum ini. Kalau tempoh belum habis, banding hingga jam yang sama. */
    public function before(): self
    {
        $n = $this->days();

        return new self($this->from->copy()->subDays($n), $this->to->copy()->min(now()->addSecond())->subDays($n));
    }

    public function days(): int
    {
        return (int) round($this->from->diffInDays($this->to));
    }

    public function byMonth(): bool
    {
        return $this->days() > self::DAYS;
    }

    public function total(): object
    {
        return self::sum($this->cells());
    }

    /** Ikut saluran, jualan paling banyak dulu. */
    public function channels(): Collection
    {
        return collect($this->cells())->groupBy('channel')->map(fn ($c, $k) => (object) (['key' => $k] + config("orderia.channels.$k") + (array) self::sum($c)))->sortByDesc('sales')->values();
    }

    /** Setiap hari atau bulan dalam tempoh, termasuk yang tiada order. */
    public function dates(): Collection
    {
        $len = $this->byMonth() ? 7 : 10;
        $got = collect($this->cells())->groupBy(fn ($c) => substr($c->day, 0, $len));
        $out = collect();
        for ($d = $this->from->copy(); $d->lt($this->to); $len === 7 ? $d->startOfMonth()->addMonth() : $d->addDay()) {
            $out->push((object) (['date' => $d->copy()] + (array) self::sum($got[substr($d->toDateString(), 0, $len)] ?? [])));
        }

        return $out;
    }

    /** Ikut produk. Diskaun dan duit dipulangkan dibahagi ikut nilai barang; caj COD, marketplace dan komisen tak dibahagi. */
    public function products(string $sort = 'sales'): Collection
    {
        $rows = $this->orders()->join('order_items as i', 'i.order_id', '=', 'orders.id')->whereNotNull('i.product_id')->toBase()->groupBy('i.product_id')
            ->selectRaw("i.product_id as id, sum(case when status = 'returned' then 0 else i.qty end) as units, sum(i.cost * i.qty) as cost,
                sum(case when status = 'returned' or subtotal = 0 then 0 else 1.0 * i.price * i.qty * (subtotal - discount) / subtotal end) as sales")->get()
            ->mapWithKeys(fn ($r) => [$r->id => (object) ['id' => $r->id, 'units' => (int) $r->units, 'back' => 0, 'sales' => (float) $r->sales, 'cost' => (int) $r->cost]]);
        foreach ($this->backs()->selectRaw('i.product_id as id, sum(ri.good * i.cost) as cost, sum(ri.good + ri.damaged) as n')->groupBy('i.product_id')->get() as $r) {
            $rows[$r->id]->cost -= (int) $r->cost;
            $rows[$r->id]->back += (int) $r->n;
        }
        $weight = DB::table('return_items as x')->join('order_items as y', 'y.id', '=', 'x.order_item_id')->whereColumn('x.order_return_id', 'r.id')->selectRaw('sum(x.qty * y.price)');
        $lines = $this->refunds()->join('return_items as ri', 'ri.order_return_id', '=', 'r.id')->join('order_items as i', 'i.id', '=', 'ri.order_item_id')->toBase()
            ->select('i.product_id as id', 'r.refund', 'ri.qty', 'i.price')->selectSub($weight, 'w')->get();
        foreach ($lines as $r) {
            $rows[$r->id]->sales -= $r->w ? $r->refund * $r->qty * $r->price / $r->w : 0;
        }

        return $rows->each(function ($r) {
            $r->sales = (int) round($r->sales);
            $r->profit = $r->sales - $r->cost;
            $r->margin = self::pct($r->profit, $r->sales);
        })->filter(fn ($r) => $r->units || $r->back || $r->cost)->sortBy([[$sort, 'desc'], ['id', 'asc']])->values();
    }

    /** Produk yang terjual tanpa harga kos, jadi untung nampak lebih tinggi daripada sebenar. */
    public function withoutCost(): int
    {
        return Product::whereIn('id', $this->orders()->whereNotIn('status', Order::VOID)->join('order_items as i', 'i.order_id', '=', 'orders.id')->where('i.cost', 0)->select('i.product_id'))->count();
    }

    public static function pct(int $part, int $of): ?float
    {
        return $of > 0 ? round($part / $of * 100, 1) : null;
    }

    /** Beza peratus daripada tempoh sebelum ini. Kosong kalau tiada asas yang munasabah. */
    public static function change(int $now, int $old): ?int
    {
        return $old > 0 ? (int) round(($now - $old) / $old * 100) : null;
    }

    private static function sum(iterable $cells): object
    {
        $s = self::ZERO;
        foreach ($cells as $c) {
            foreach ($s as $k => $v) {
                $s[$k] = $v + $c->$k;
            }
        }
        $s['sales'] = $s['goods'] + $s['postage'] - $s['discount'] - $s['refund'];
        $s['avg'] = $s['n'] ? intdiv($s['sales'], $s['n']) : 0;
        $s['profit'] = $s['sales'] - $s['courier'] - $s['cost'] - $s['fee'] - $s['commission'];
        $s['margin'] = self::pct($s['profit'], $s['sales']);

        return (object) $s;
    }

    /** Semua jumlah lain dikira daripada sini, supaya setiap jadual sentiasa sepadan. */
    private function cells(): array
    {
        if ($this->cells !== null) {
            return $this->cells;
        }
        $cells = [];
        $add = function ($q, string $sums) use (&$cells) {
            $q->selectRaw("date(orders.created_at) as day, orders.channel as channel, $sums")->groupByRaw('date(orders.created_at), orders.channel');
            foreach (($q instanceof Builder ? $q : $q->toBase())->get() as $r) {
                $c = $cells["$r->day|$r->channel"] ??= (object) (['day' => $r->day, 'channel' => $r->channel] + self::ZERO);
                foreach (array_diff_key((array) $r, ['day' => 1, 'channel' => 1]) as $k => $v) {
                    $k === 'back' ? $c->cost -= (int) $v : $c->$k += (int) round((float) $v);
                }
            }
        };
        $add($this->orders()->whereNotIn('orders.status', Order::VOID), 'count(*) as n, sum(subtotal) as goods, sum(shipping) as postage, sum(coalesce(courier_cost, shipping)) as courier, sum(discount) as discount, sum(commission) as commission');
        $add($this->orders()->where('orders.status', 'returned')->where('courier_cost', '>', 0), 'sum(courier_cost) as courier');
        $add($this->refunds(), 'sum(r.refund) as refund');
        $add($this->orders()->join('order_items as i', 'i.order_id', '=', 'orders.id'), 'sum(i.cost * i.qty) as cost');
        $add($this->backs(), 'sum(ri.good * i.cost) as back');
        // Caj COD dibahagi kepada setiap order ikut nilainya dalam bayaran tu.
        $add($this->orders()->join('cod_payouts as c', 'c.id', '=', 'orders.cod_payout_id')->where('c.expected', '>', 0), 'sum(1.0 * orders.total * (c.expected - c.received) / c.expected) as fee');
        $add($this->orders()->whereNotIn('orders.status', Order::VOID)->whereNotNull('market_fee'), 'sum(market_fee) as fee');

        return $this->cells = array_values($cells);
    }

    /** Order dalam tempoh ini, termasuk yang dipulangkan sebab kosnya mungkin hilang. */
    private function orders()
    {
        return Order::where('orders.status', '!=', 'cancelled')->where('orders.created_at', '>=', $this->from)->where('orders.created_at', '<', $this->to);
    }

    private function refunds()
    {
        return $this->orders()->where('orders.status', '!=', 'returned')->join('order_returns as r', 'r.order_id', '=', 'orders.id')->whereNotNull('r.refunded_at')->where('r.status', '!=', 'cancelled');
    }

    private function backs()
    {
        return $this->orders()->join('order_returns as r', 'r.order_id', '=', 'orders.id')->whereNotNull('r.received_at')->where('r.status', '!=', 'cancelled')
            ->join('return_items as ri', 'ri.order_return_id', '=', 'r.id')->join('order_items as i', 'i.id', '=', 'ri.order_item_id')->toBase();
    }
}
