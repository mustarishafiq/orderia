<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Product;
use App\Models\StockMove;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Membaca log daripada tiga tempat: activities, order_events dan stock_moves.
 *
 * Kerja yang sama oleh orang yang sama dalam jam yang sama jadi satu baris, supaya
 * seribu order yang dipack tak menenggelamkan satu harga yang diubah.
 */
class TrailList
{
    public const DAYS = ['1', '7', '30', '90'];

    /** Baris yang ditunjuk terus dalam satu kumpulan. */
    public const SHOW = 3;

    private const PAGE = 40;

    /** Selebihnya hanya bayangan order, belian dan pindahan, yang dah ada rekod sendiri. */
    private const STOCK = ['in', 'out', 'count'];

    /** @var Collection<int,User> */
    public Collection $people;

    /** @param array{days:string,user:?int,area:?string,search:string,on:?array{string,int}} $f */
    public function __construct(private readonly array $f)
    {
        $this->people = User::ours()->orderByDesc('active')->orderBy('name')->get()->keyBy('id');
    }

    public function page(int $n): LengthAwarePaginator
    {
        $all = collect();
        foreach ($this->sources() as $src) {
            $type = $src === 'log' ? 'type' : "'' as type";
            $hour = 'substr(created_at, 1, 13)';
            $q = $this->from($src)->toBase()->selectRaw("user_id, $type, kind, $hour as h, count(*) as n, max(created_at) as t, max(id) as id")
                ->groupByRaw('user_id, '.($src === 'log' ? 'type, ' : '')."kind, $hour");
            $all = $all->concat($q->get()->each(fn ($x) => $x->src = $src));
        }
        $all = $all->sortBy([['t', 'desc'], ['id', 'desc']])->values();
        $rows = $all->forPage($n, self::PAGE)->values();
        $this->fill($rows);

        return new LengthAwarePaginator($rows, $all->count(), self::PAGE, $n, ['path' => request()->url(), 'query' => request()->query()]);
    }

    /** Semua isi satu kumpulan. */
    public function group(string $src, int $user, string $type, string $kind, string $hour): Builder
    {
        return $this->bucket((object) ['src' => $src, 'user_id' => $user, 'type' => $type, 'kind' => $kind, 'h' => $hour])->with($this->with($src))->latest('id');
    }

    /** @return list<string> */
    private function sources(): array
    {
        if ($this->f['on']) {
            return ['log'];
        }

        return match ($this->f['area']) {
            null => ['log', 'order', 'stock'],
            'order', 'stock' => ['log', $this->f['area']],
            default => ['log'],
        };
    }

    private function from(string $src): Builder
    {
        $s = $this->f['search'];
        // Pengguna sentiasa daripada kedai ni, jadi rekod kedai lain tak mungkin terbaca.
        $who = $this->f['user'] ? [$this->f['user']] : $this->people->keys()->all();
        $q = (match ($src) {
            'order' => OrderEvent::query()->whereHas('order'),
            'stock' => StockMove::whereIn('kind', self::STOCK),
            default => Activity::query()->when($this->f['area'], fn ($q, $a) => $q->where('area', $a)),
        })->whereIn('user_id', $who);
        if ($this->f['on']) {
            [$type, $id] = $this->f['on'];

            return $q->whereIn('type', $type === 'product' ? ['product', 'tier'] : [$type])->where('subject_id', $id);
        }
        $q->where('created_at', '>=', today()->subDays((int) $this->f['days'] - 1));
        if ($s !== '') {
            $no = ltrim($s, '#');
            match ($src) {
                'order' => $q->whereIn('order_id', Order::query()->where(fn ($w) => $w->whereLike('name', "%$s%")->when(ctype_digit($no) && strlen($no) < 10, fn ($x) => $x->orWhere('number', (int) $no)))->select('id')),
                'stock' => $q->whereIn('product_id', Product::query()->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('sku', "%$s%"))->select('id')),
                default => $q->whereLike('name', "%$s%"),
            };
        }

        return $q;
    }

    private function bucket(object $b): Builder
    {
        $from = Carbon::createFromFormat('!Y-m-d H', $b->h);

        return $this->from($b->src)->where('user_id', $b->user_id)->where('kind', $b->kind)->when($b->src === 'log', fn ($q) => $q->where('type', $b->type))
            ->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addHour());
    }

    private function with(string $src): array
    {
        return ['log' => [], 'order' => ['order:id,number,name'], 'stock' => ['product:id,name,variant,bundle,photo', 'warehouse:id,name']][$src];
    }

    private function fill(Collection $rows): void
    {
        foreach ($rows->groupBy('src') as $src => $list) {
            // Satu soalan untuk semua kumpulan di halaman ni.
            $ids = null;
            foreach ($list as $b) {
                $q = $this->bucket($b)->select('id')->latest('id')->limit(self::SHOW)->toBase();
                $ids = $ids ? $ids->unionAll($q) : $q;
            }
            $got = (['log' => Activity::class, 'order' => OrderEvent::class, 'stock' => StockMove::class][$src])::with($this->with($src))->whereIn('id', $ids->pluck('id'))->orderByDesc('id')->get()
                ->groupBy(fn ($x) => implode('|', [$x->user_id, $src === 'log' ? $x->type : '', $x->kind, $x->created_at->format('Y-m-d H')]));
            foreach ($list as $b) {
                $b->items = $got["$b->user_id|$b->type|$b->kind|$b->h"] ?? collect();
            }
        }
        foreach ($rows as $b) {
            $b->user = $this->people[$b->user_id];
            $b->at = Carbon::parse($b->t);
            // Nota yang sama pada setiap baris cukup disebut sekali.
            $notes = $b->src === 'stock' && $b->n > 1 ? $b->items->pluck('note')->unique() : collect();
            $b->note = $notes->count() === 1 ? $notes->first() : null;
            [$b->area, $b->title] = self::head($b->src, $b->type, $b->kind, $b->items->first());
        }
    }

    /** @return array{string,string} */
    public static function head(string $src, string $type, string $kind, ?object $first): array
    {
        return match ($src) {
            'order' => ['order', (new OrderEvent(['kind' => $kind]))->text()],
            'stock' => ['stock', $kind === 'count' ? __('Stock counted') : (new StockMove(['kind' => $kind]))->kindName()],
            default => [$first->area ?? 'setting', Trail::title($type, $kind)],
        };
    }
}
