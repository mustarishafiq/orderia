<?php

namespace App\Support;

use App\Models\CodPayout;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Duit COD yang masih di tangan courier, dan bayaran yang dah masuk. */
class CodDesk
{
    /** Had satu bayaran. */
    public const MAX = 2000;

    /** Order COD yang dah keluar kedai dan duitnya belum masuk. */
    public static function owed(?string $tab = null)
    {
        return Order::where('pay', 'cod')->whereNull('paid_at')->whereIn('status', $tab === 'due' ? ['done'] : ($tab === 'transit' ? ['shipped'] : ['shipped', 'done']));
    }

    public static function late()
    {
        return self::owed('due')->where('done_at', '<', self::limit());
    }

    public static function limit()
    {
        return now()->subDays(config('orderia.cod_days'));
    }

    /** Jumlah ikut courier. Yang lambat dulu, kemudian paling banyak duit. Ambil sendiri di hujung sebab tiada courier yang berhutang. */
    public static function byCourier(string $tab): Collection
    {
        return self::owed($tab)->toBase()->selectRaw('courier, count(*) as n, sum(total) as rm, sum(case when done_at < ? then 1 else 0 end) as late', [self::limit()])
            ->groupBy('courier')->get()->sortBy([fn ($a, $b) => ($a->courier === 'self') <=> ($b->courier === 'self'), fn ($a, $b) => $b->late <=> $a->late, fn ($a, $b) => $b->rm <=> $a->rm])->values()
            ->map(fn ($r) => (object) (['key' => $r->courier, 'n' => (int) $r->n, 'rm' => (int) $r->rm, 'late' => (int) $r->late] + config("orderia.couriers.$r->courier")));
    }

    /**
     * Padankan nombor tracking atau nombor order dari penyata courier.
     *
     * @return array{0: array<int,int>, 1: array<int,array{0:string,1:string}>} id yang padan, dan yang tak boleh dibayar bersama sebabnya
     */
    public static function match(string $text, string $courier): array
    {
        $words = collect(preg_split('/[\s,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY))->map(fn ($w) => Str::upper(ltrim($w, '#')))->unique()->values();
        if ($words->isEmpty() || $words->count() > self::MAX) {
            throw ValidationException::withMessages(['list' => $words->isEmpty() ? __('Paste at least one tracking or order number.') : __('Paste up to :n numbers at a time.', ['n' => number_format(self::MAX)])]);
        }
        $found = collect();
        foreach ($words->chunk(500) as $part) {
            $nums = $part->filter(fn ($w) => ctype_digit($w) && strlen($w) < 10)->map(fn ($w) => (int) $w);
            $found = $found->concat(Order::where(fn ($q) => $q->whereIn(DB::raw('upper(tracking)'), $part)->when($nums->isNotEmpty(), fn ($w) => $w->orWhereIn('number', $nums)))
                ->get(['id', 'number', 'tracking', 'courier', 'pay', 'status', 'paid_at']));
        }
        $track = $found->filter->tracking->keyBy(fn ($o) => Str::upper($o->tracking));
        $number = $found->keyBy('number');
        $ids = $miss = [];
        foreach ($words as $w) {
            $o = $track[$w] ?? (ctype_digit($w) ? $number[(int) $w] ?? null : null);
            $why = match (true) {
                ! $o => __('Not found'),
                $o->pay !== 'cod' => __('Not a COD order'),
                (bool) $o->paid_at => __('Already paid'),
                ! in_array($o->status, ['shipped', 'done'], true) => $o->statusName(),
                $o->courier !== $courier => __('Sent with :c', ['c' => __($o->courierInfo()['name'])]),
                default => null,
            };
            $why ? $miss[] = [Str::limit($w, 40), $why] : $ids[$o->id] = $o->id;
        }

        return [array_values($ids), $miss];
    }

    /** @param array<int,int> $ids */
    public static function pay(string $courier, array $ids, array $d, User $by): CodPayout
    {
        return DB::transaction(function () use ($courier, $ids, $d, $by) {
            if ($d['token'] && $old = CodPayout::where('token', $d['token'])->first()) {
                return $old;
            }
            $orders = self::owed()->where('courier', $courier)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id', 'status', 'total']);
            $sum = (int) $orders->sum('total');
            // Orang lain mungkin dah rekod sebahagian order ni sementara borang terbuka.
            if ($orders->isEmpty() || $sum !== $d['expected']) {
                throw ValidationException::withMessages(['expected' => __('Some of these orders changed while you were here. Check the new total, then save again.')]);
            }
            if ($d['received'] > $sum) {
                throw ValidationException::withMessages(['received' => __('That is more than the :rm these orders are worth. Add the missing orders first.', ['rm' => rm($sum)])]);
            }
            $p = CodPayout::create(['user_id' => $by->id, 'token' => $d['token'], 'courier' => $courier, 'orders' => $orders->count(), 'expected' => $sum,
                'received' => $d['received'], 'received_on' => $d['received_on'], 'ref' => $d['ref'] ?? null]);
            foreach ($orders->chunk(500) as $part) {
                Order::whereIn('id', $part->pluck('id'))->update(['paid_at' => now(), 'cod_payout_id' => $p->id]);
                // Courier dah bayar bermaksud parcel dah sampai, melainkan parcel tu sedang dipulangkan.
                $arrived = Order::whereIn('id', $part->where('status', 'shipped')->pluck('id'))->whereDoesntHave('returns', fn ($r) => $r->where('status', 'waiting'))->pluck('id');
                Order::whereIn('id', $arrived)->update(['status' => 'done', 'done_at' => now()]);
                self::log($arrived, 'done', $by);
                PointDesk::earn($arrived, $by);
                self::log($part->pluck('id'), 'codpaid', $by);
            }

            return $p;
        }, 3);
    }

    /** Tersalah rekod: semua order kembali jadi belum dibayar. */
    public static function undo(CodPayout $p, User $by): void
    {
        DB::transaction(function () use ($p, $by) {
            $ids = $p->paidOrders()->orderBy('id')->lockForUpdate()->pluck('id');
            $p = CodPayout::lockForUpdate()->findOrFail($p->id);
            if (Order::whereIn('id', $ids)->whereHas('returns', fn ($r) => $r->where('status', '!=', 'cancelled')->where('refund', '>', 0))->exists()) {
                throw ValidationException::withMessages(['status' => __('An order in this payment already has a refund, so the payment cannot be undone.')]);
            }
            Order::whereIn('id', $ids)->update(['paid_at' => null, 'cod_payout_id' => null]);
            self::log($ids, 'codundone', $by);
            $p->delete();
        }, 3);
    }

    private static function log(Collection $ids, string $kind, User $by): void
    {
        OrderEvent::insert($ids->map(fn ($id) => ['order_id' => $id, 'user_id' => $by->id, 'kind' => $kind, 'created_at' => now()])->values()->all());
        StoreDesk::mark($ids, $kind);
    }
}
