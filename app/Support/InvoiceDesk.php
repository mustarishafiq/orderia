<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Models\InvoiceRequest;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\User;
use App\Support\Invoice\InvoiceError;
use App\Support\Invoice\MyInvois;
use App\Support\Invoice\Ubl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * e-Invois untuk jualan kedai sendiri. Order marketplace tak termasuk, sebab platform yang keluarkan e-Invoisnya.
 *
 * Setiap order hanya boleh berada dalam satu dokumen hidup (einvoice_orders.live), sama ada invois pembeli
 * atau invois gabungan bulanan. Kalau dokumen ditolak atau dibatalkan, ordernya dilepaskan semula.
 */
class InvoiceDesk
{
    /** Pembeli dalam invois gabungan, tepat seperti dalam garis panduan LHDN. */
    public const PUBLIC = ['type' => 'public', 'name' => 'General Public', 'tin' => 'EI00000000010', 'id_type' => 'BRN', 'id_no' => 'NA', 'sst' => 'NA', 'address' => 'NA', 'postcode' => '', 'city' => '', 'state' => '', 'phone' => 'NA', 'email' => ''];

    /** Dokumen dalam satu penghantaran. Had LHDN 100 dokumen dan 5 MB. */
    private const BATCH = 10;

    /** Duit yang dah dipulangkan untuk satu order. */
    private const BACK = '(select coalesce(sum(r.refund), 0) from order_returns r where r.order_id = orders.id and r.refunded_at is not null)';

    /** Tarikh jualan: duit masuk atau parcel sampai, mana yang dulu. */
    private const SOLD = '(case when orders.paid_at is null then orders.done_at when orders.done_at is null then orders.paid_at when orders.paid_at < orders.done_at then orders.paid_at else orders.done_at end)';

    /**
     * Jualan sendiri dalam sebulan yang masih perlu e-Invois.
     *
     * Order yang pembelinya dah minta e-Invois sendiri diasingkan, supaya tak masuk invois gabungan. $asked memilih yang diasingkan tu.
     */
    public static function pending(InvoiceLink $l, Carbon $month, ?bool $big = null, bool $asked = false): Builder
    {
        $from = $month->copy()->startOfMonth();
        $to = $from->copy()->addMonth();
        $l->since && $from = $from->max($l->since->copy()->startOfDay());
        $net = 'orders.total - '.self::BACK;

        return Order::whereNull('ext')->whereNotIn('orders.status', Order::VOID)->where('orders.total', '>', 0)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('orders.paid_at', '>=', $from)->where('orders.paid_at', '<', $to))->orWhere(fn ($w) => $w->where('orders.done_at', '>=', $from)->where('orders.done_at', '<', $to)))
            ->whereRaw(self::SOLD.' >= ?', [$from])->whereRaw("$net > 0")
            ->whereNotExists(fn ($q) => $q->from('einvoice_orders as x')->whereColumn('x.order_id', 'orders.id')->where('x.live', $l->mode))
            ->whereExists(fn ($q) => $q->from('einvoice_requests as p')->whereColumn('p.order_id', 'orders.id')->where('p.mode', $l->mode)->whereIn('p.status', InvoiceRequest::PENDING), 'and', ! $asked)
            ->when($big !== null, fn ($q) => $q->whereRaw("$net ".($big ? '>' : '<=').' ?', [config('einvoice.single_over')]))
            ->select('orders.*')->selectRaw("$net as net");
    }

    /** @return array{n:int,rm:int} */
    public static function sum(Builder $q): array
    {
        $r = DB::query()->fromSub($q->toBase(), 'q')->selectRaw('count(*) as n, coalesce(sum(net), 0) as rm')->first();

        return ['n' => (int) $r->n, 'rm' => (int) $r->rm];
    }

    /** Order marketplace dalam bulan yang sama, untuk ditunjuk sahaja. @return array{n:int,rm:int} */
    public static function platforms(Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $r = Order::whereNotNull('ext')->whereNotIn('status', Order::VOID)->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addMonth())->toBase()->selectRaw('count(*) as n, coalesce(sum(total), 0) as rm')->first();

        return ['n' => (int) $r->n, 'rm' => (int) $r->rm];
    }

    /** Dokumen asal yang masih hidup untuk order ni. */
    public static function of(Order $o, ?InvoiceLink $l): ?Invoice
    {
        return $l?->mode ? Invoice::now($l)->whereIn('kind', ['invoice', 'group'])->whereIn('status', Invoice::LIVE)->whereHas('covers', fn ($q) => $q->whereKey($o->id)->where('einvoice_orders.live', $l->mode))->first() : null;
    }

    /** Sebab e-Invois pembeli tak boleh dibuat. Kosong bermaksud boleh. */
    public static function refuse(Order $o, ?InvoiceLink $l): ?string
    {
        return match (true) {
            ! $l?->mode => __('Set up e-Invoice in Settings first.'),
            ! $l->ready() => __('Complete the tax details of the shop in Settings first.'),
            $o->fromMarket() => __('The marketplace issues the e-Invoice for this order.'),
            in_array($o->status, Order::VOID, true) => __('This order is cancelled or returned.'),
            $o->total - self::back($o) <= 0 => __('This order has no amount to invoice.'),
            self::of($o, $l) !== null => __('This order already has an e-Invoice.'),
            default => null,
        };
    }

    /** Semua yang kad e-Invois dalam halaman order perlukan. Kosong kalau kedai tak guna e-Invois. */
    public static function card(Order $o): ?object
    {
        $l = InvoiceLink::live();
        if (! $l || $o->fromMarket()) {
            return null;
        }
        $base = self::of($o, $l);
        $loose = self::loose($l, $o->id);

        return (object) [
            'req' => $base ? null : InvoiceAsk::of($o, $l), 'url' => InvoiceAsk::url($l, $o),
            'docs' => Invoice::now($l)->where('order_id', $o->id)->when($base, fn ($q) => $q->orWhere('id', $base->id))->orderByDesc('id')->limit(6)->get()->unique('id'),
            'can' => self::refuse($o, $l) === null, 'big' => $o->total - self::back($o) > config('einvoice.single_over'), 'loose' => $loose,
            'batal' => $loose->contains(fn ($x) => ! $x->ret && $x->base->kind === 'invoice' && $x->base->canCancel()), 'sah' => $base && ($base->status === 'valid' || $base->canCancel()),
        ];
    }

    /** Semak TIN dengan LHDN, supaya nombor yang salah ditegur sekarang dan bukan lepas dihantar. @param array<string,string> $buyer */
    public static function check(InvoiceLink $l, array $buyer): void
    {
        if (! $l->ready() || str_starts_with($buyer['tin'], 'EI') || $buyer['id_no'] === str_repeat('0', 12)) {
            return;
        }
        try {
            $same = MyInvois::for($l)->matches($buyer['tin'], $buyer['id_type'], $buyer['id_no']);
        } catch (InvoiceError) {
            $same = true;
        }
        $same || self::no('tin', __('LHDN has no record of this TIN with this ID number. Check both numbers.'));
    }

    /** e-Invois atas nama pembeli. @param array<string,string> $buyer */
    public static function invoice(Order $o, array $buyer, ?User $by): Invoice
    {
        ($l = InvoiceLink::live()) && self::check($l, $buyer);

        return self::store($o->team_id, function (InvoiceLink $l) use ($o, $buyer, $by) {
            $o = Order::lockForUpdate()->with('items')->findOrFail($o->id);
            ($no = self::refuse($o, $l)) && self::no('order', $no);
            $lines = $o->items->map(fn ($i) => ['code' => '022', 'text' => trim("$i->name $i->variant"), 'qty' => $i->qty, 'price' => $i->price, 'sum' => $i->qty * $i->price])->values()->all();
            $o->shipping && $lines[] = ['code' => '022', 'text' => __('Shipping'), 'qty' => 1, 'price' => $o->shipping, 'sum' => $o->shipping];
            $total = $o->total - self::back($o);
            $i = self::add($l, 'invoice', ['user_id' => $by?->id, 'order_id' => $o->id, 'slot' => "o$o->id", 'total' => $total, 'discount' => array_sum(array_column($lines, 'sum')) - $total,
                'pay' => ['cod' => '01', 'bank' => '03', 'cash' => '01', 'transfer' => '03'][$o->pay_by ?? $o->pay] ?? ($o->pay === 'online' ? ['fpx' => '03', 'qr' => '03', 'card' => '04', 'wallet' => '06'][$o->payments()->where('status', 'paid')->whereNull('problem')->value('method')] ?? '08' : null), 'data' => ['buyer' => $buyer, 'lines' => $lines]]);
            $i->covers()->attach($o->id, ['amount' => $total, 'live' => $l->mode]);
            $o->customer?->update(['tax' => array_intersect_key($buyer, array_flip(['type', 'name', 'tin', 'id_type', 'id_no', 'sst']))]);
            // Permintaan pembeli selesai, walaupun staf yang menaip butirannya.
            InvoiceRequest::where('order_id', $o->id)->where('mode', $l->mode)->update(['status' => 'sent', 'einvoice_id' => $i->id, 'reason' => null]);
            OrderDesk::log($o->id, $by, 'invoiced', $i->number);

            return $i;
        });
    }

    /**
     * Gabungkan semua jualan sebulan yang belum ada e-Invois.
     *
     * @return Collection<int,Invoice>
     */
    public static function month(Carbon $month, ?User $by): Collection
    {
        $month = $month->copy()->startOfMonth();
        $month->copy()->addMonth()->isFuture() && self::no('month', __('This month is not over yet.'));

        return self::store(app(Tenant::class)->id, function (InvoiceLink $l) use ($month, $by) {
            $l->ready() || self::no('month', __('Complete the tax details of the shop in Settings first.'));
            $out = collect();
            $lines = $cover = [];
            $last = null;
            $flush = function () use (&$lines, &$cover, &$last, $l, $month, $by, $out) {
                if (! $cover) {
                    return;
                }
                $i = self::add($l, 'group', ['user_id' => $by?->id, 'month' => $month, 'orders' => count($cover), 'total' => array_sum($cover),
                    'data' => ['buyer' => self::PUBLIC, 'lines' => array_map(fn ($x) => ['code' => '004', 'text' => 'Order '.$x['a'].($x['b'] > $x['a'] ? '-'.$x['b'] : ''), 'qty' => 1, 'price' => $x['rm'], 'sum' => $x['rm']], $lines)]]);
                foreach (array_chunk($cover, 500, true) as $c) {
                    DB::table('einvoice_orders')->insert(array_map(fn ($id, $rm) => ['einvoice_id' => $i->id, 'order_id' => $id, 'amount' => $rm, 'live' => $l->mode], array_keys($c), $c));
                }
                $out->push($i);
                $lines = $cover = [];
                $last = null;
            };
            foreach (self::pending($l, $month, false)->toBase()->select('orders.id', 'orders.number')->selectRaw('orders.total - '.self::BACK.' as net')->orderBy('orders.number')->get() as $o) {
                // Baris baru setiap kali turutan nombor order terputus, ikut garis panduan.
                if ($last === null || $o->number !== $last + 1) {
                    count($lines) >= config('einvoice.lines') && $flush();
                    $lines[] = ['a' => $o->number, 'b' => $o->number, 'rm' => 0];
                }
                $k = array_key_last($lines);
                $lines[$k]['b'] = $last = $o->number;
                $lines[$k]['rm'] += (int) $o->net;
                $cover[$o->id] = (int) $o->net;
            }
            $flush();

            return $out;
        });
    }

    /**
     * Jualan yang dah ada e-Invois tapi duitnya dipulangkan, atau ordernya tak jadi.
     *
     * @return Collection<int,object{order:Order,ret:?OrderReturn,base:Invoice,rm:int}>
     */
    public static function loose(InvoiceLink $l, ?int $order = null): Collection
    {
        $base = fn ($q) => $q->from('einvoice_orders as x')->join('einvoices as e', 'e.id', '=', 'x.einvoice_id')->where('x.live', $l->mode)->whereIn('e.status', $order ? Invoice::LIVE : ['valid']);
        $used = fn ($q) => $q->from('einvoices as n')->where('n.team_id', $l->team_id)->where('n.mode', $l->mode)->whereNotNull('n.slot')->whereNotNull('n.parent_id');
        $r = OrderReturn::whereNotNull('refunded_at')->where('refund', '>', 0)->when($order, fn ($q) => $q->where('order_id', $order))
            ->whereExists(fn ($q) => $base($q)->whereColumn('x.order_id', 'order_returns.order_id')->whereColumn('e.created_at', '<', 'order_returns.refunded_at'))
            ->whereNotExists(fn ($q) => $used($q)->whereColumn('n.order_return_id', 'order_returns.id'))->with('order')->orderBy('id')->limit(200)->get();
        $v = Order::where(fn ($q) => $q->where('status', 'cancelled')->orWhere(fn ($w) => $w->where('status', 'returned')->whereNull('paid_at')))->when($order, fn ($q) => $q->whereKey($order))
            ->whereIn('orders.id', fn ($q) => $base($q)->where('e.team_id', $l->team_id)->when($order, fn ($w) => $w->where('x.order_id', $order))->select('x.order_id'))->whereNotExists(fn ($q) => $used($q)->whereColumn('n.order_id', 'orders.id')->whereNull('n.order_return_id'))->orderBy('id')->limit(200)->get();
        $seen = [];

        return $r->map(fn ($x) => (object) ['order' => $x->order, 'ret' => $x])->concat($v->map(fn ($o) => (object) ['order' => $o, 'ret' => null]))->map(function ($x) use ($l, &$seen) {
            $x->base = self::of($x->order, $l);
            $left = $seen[$x->order->id] ?? ($x->base ? self::left($x->base, $x->order) : 0);
            $x->rm = $x->ret ? min($left, $x->ret->refund) : $left;
            $seen[$x->order->id] = $left - $x->rm;

            return $x;
        })->filter(fn ($x) => $x->rm > 0)->values();
    }

    /** Betulkan satu order: batalkan e-Invoisnya kalau masih sempat, kalau tidak keluarkan nota. */
    public static function settle(object $x, ?User $by): Invoice
    {
        if (! $x->ret && $x->base->kind === 'invoice' && $x->base->canCancel()) {
            return self::cancel($x->base, __('The order was cancelled'));
        }
        $x->base->status === 'valid' || self::no('order', __('Wait until LHDN has finished checking the first e-Invoice.'));

        return self::store($x->order->team_id, function (InvoiceLink $l) use ($x, $by) {
            $slot = $x->ret ? 'r'.$x->ret->id : 'x'.$x->order->id;
            $rm = min($x->rm, self::left($x->base, $x->order));
            if ($rm <= 0 || Invoice::now($l)->where('slot', $slot)->exists()) {
                self::no('order', __('This was already put right.'));
            }
            // Nota pulangan kalau duit dipulangkan, nota kredit kalau pembeli memang belum bayar.
            $kind = $x->ret || $x->order->paid_at ? 'refund' : 'credit';
            $i = self::add($l, $kind, ['user_id' => $by?->id, 'order_id' => $x->order->id, 'order_return_id' => $x->ret?->id, 'parent_id' => $x->base->id, 'slot' => $slot, 'total' => $rm,
                'data' => ['buyer' => $x->base->data['buyer'], 'lines' => [['code' => $x->base->kind === 'group' ? '004' : '022', 'text' => __('Refund for order :n', ['n' => $x->order->number]), 'qty' => 1, 'price' => $rm, 'sum' => $rm]]]]);
            OrderDesk::log($x->order->id, $by, 'invoiced', $i->number);

            return $i;
        });
    }

    public static function cancel(Invoice $i, string $why): Invoice
    {
        $i->canCancel() || self::no('status', __('LHDN only allows this within 72 hours. Use a refund note instead.'));
        Invoice::where('parent_id', $i->id)->whereIn('status', Invoice::LIVE)->exists() && self::no('status', __('Cancel the notes for this e-Invoice first.'));
        if ($i->status === 'waiting') {
            // Tuntut dulu, supaya tak dibatalkan di sini sedangkan ia sedang dihantar.
            Invoice::whereKey($i->id)->where('status', 'waiting')->where('unsure', false)->update(['status' => 'cancelled']) || self::no('status', __('This e-Invoice is being sent. Try again in a while.'));
        } else {
            $l = InvoiceLink::live();
            try {
                MyInvois::for($l)->cancel($i->uuid, $why);
            } catch (InvoiceError $e) {
                $e->dead && $l->update(['broken_at' => now()]);
                self::no('status', $e->getMessage());
            }
        }
        self::close($i->refresh(), 'cancelled', ['cancelled_at' => now(), 'reason' => $why]);

        return $i;
    }

    /** Buang tuntutan nombor dan order, supaya yang baru boleh dibuat. */
    private static function close(Invoice $i, string $status, array $x): void
    {
        DB::transaction(function () use ($i, $status, $x) {
            $i->update(['status' => $status, 'slot' => null, 'unsure' => false, 'next_at' => null] + $x);
            DB::table('einvoice_orders')->where('einvoice_id', $i->id)->update(['live' => null]);
        }, 3);
        self::fresh($i->team_id);
    }

    /** Hantar yang menunggu. $only untuk satu dokumen sahaja, terus selepas orang menekan butang. */
    public static function flush(InvoiceLink $l, ?Invoice $only = null): int
    {
        if (! $l->mode || $l->broken_at) {
            return 0;
        }
        $n = 0;
        $api = MyInvois::for($l);
        $ids = Invoice::now($l)->where('status', 'waiting')->where(fn ($q) => $q->whereNull('next_at')->orWhere('next_at', '<=', now()))->when($only, fn ($q) => $q->whereKey($only->id))->orderBy('id')->limit(200)->pluck('id');
        foreach ($ids->chunk(self::BATCH) as $c) {
            // Hanya satu proses boleh menuntut dokumen yang sama.
            $mine = $c->filter(fn ($id) => Invoice::whereKey($id)->where('status', 'waiting')->where(fn ($q) => $q->whereNull('next_at')->orWhere('next_at', '<=', now()))->update(['next_at' => now()->addMinutes(5)]));
            $docs = Invoice::with('parent')->whereIn('id', $mine)->orderBy('id')->get();
            $posted = false;
            try {
                $docs = $docs->reject(function ($i) use ($api) {
                    if ($i->unsure && $got = $api->find($i->number, $i->issued_at)) {
                        $i->update(['status' => 'sent', 'uuid' => $got['uuid'], 'submission_uid' => $got['uid'], 'sent_at' => $i->issued_at, 'unsure' => false, 'next_at' => null, 'error' => null]);

                        return true;
                    }

                    return false;
                });
                if ($docs->isEmpty()) {
                    continue;
                }
                // Ditanda dulu. Kalau server mati di tengah jalan, dokumen ni dicari dulu sebelum dihantar semula.
                // Masa asal dikekalkan kalau tak pasti, supaya LHDN sendiri kenal dokumen yang berulang.
                $docs = $docs->filter(fn ($i) => Invoice::whereKey($i->id)->where('status', 'waiting')->update(['issued_at' => $i->unsure ? $i->issued_at : now(), 'unsure' => true, 'attempts' => min(250, $i->attempts + 1)]))->each->refresh();
                if ($docs->isEmpty()) {
                    continue;
                }
                $posted = true;
                $r = $api->submit($docs->map(fn ($i) => ['number' => $i->number, 'json' => Ubl::json($i)])->values()->all());
            } catch (InvoiceError $e) {
                $e->dead && $l->update(['broken_at' => now()]);
                $refused = $posted && ! $e->retry && ! $e->unsure && ! $e->dead;
                foreach ($docs as $i) {
                    if ($refused && $docs->count() === 1) {
                        self::close($i, 'invalid', ['error' => $e->say]);

                        continue;
                    }
                    // Kalau mungkin dah sampai, tunggu sepuluh minit supaya LHDN sempat mendaftarkannya sebelum dicari.
                    $wait = max($e->wait ?? 0, $e->unsure ? 600 : min(3600, 60 * 2 ** min(6, $i->attempts)));
                    $i->update(['unsure' => $posted ? $e->unsure : $i->unsure, 'next_at' => $e->dead || $refused ? null : now()->addSeconds($wait), 'error' => $e->say]);
                }
                if ($e->dead) {
                    break;
                }
                // Satu dokumen yang rosak tak patut menahan yang lain, jadi hantar satu demi satu.
                foreach ($refused && $docs->count() > 1 ? $docs : [] as $i) {
                    $n += self::flush($l, $i);
                }

                continue;
            }
            foreach ($docs as $i) {
                if ($u = $r['ok'][$i->number] ?? null) {
                    $i->update(['status' => 'sent', 'uuid' => $u, 'submission_uid' => $r['uid'], 'sent_at' => now(), 'unsure' => false, 'next_at' => null, 'error' => null]);
                    $n++;
                } elseif (isset($r['bad'][$i->number])) {
                    self::close($i, 'invalid', ['error' => $r['bad'][$i->number]]);
                } else {
                    $i->update(['next_at' => now()->addMinutes(2)]);
                }
            }
        }

        return $n;
    }

    /** Baca keputusan LHDN. Dokumen yang sah pun dibaca semula selama 72 jam, sebab boleh dibatalkan di portal MyInvois. */
    public static function poll(InvoiceLink $l, ?Invoice $only = null): int
    {
        if (! $l->mode || $l->broken_at) {
            return 0;
        }
        $n = 0;
        $api = MyInvois::for($l);
        $rows = Invoice::now($l)->whereNotNull('submission_uid')->when($only, fn ($q) => $q->whereKey($only->id))
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('status', 'sent')->where(fn ($x) => $x->whereNull('seen_at')->orWhere('seen_at', '<', now()->subSeconds(5))))
                ->orWhere(fn ($w) => $w->where('status', 'valid')->where('mode', '!=', 'demo')->where('validated_at', '>', now()->subHours(Invoice::CANCEL_HOURS + 2))->where('seen_at', '<', now()->subHours(6))))
            ->orderBy('seen_at')->limit(100)->get()->groupBy('submission_uid');
        foreach ($rows as $uid => $docs) {
            try {
                $got = $api->status($uid);
                foreach ($docs as $i) {
                    $s = $got[$i->uuid] ?? null;
                    $was = $i->status;
                    match ($s['status'] ?? '') {
                        'valid' => $i->update(['status' => 'valid', 'long_id' => $s['long'] ?? $i->long_id, 'validated_at' => $i->validated_at ?? $s['at'] ?? now(), 'seen_at' => now()]),
                        'invalid' => self::close($i, 'invalid', ['seen_at' => now(), 'error' => $api->why($i->uuid)]),
                        'cancelled' => self::close($i, 'cancelled', ['seen_at' => now(), 'cancelled_at' => now(), 'reason' => __('Cancelled in the MyInvois portal')]),
                        default => $i->update(['seen_at' => now()]),
                    };
                    if ($i->status !== $was) {
                        $n++;
                        $i->status === 'valid' && InvoiceNews::ready($i);
                        $i->status === 'invalid' && InvoiceNews::rejected($i);
                    }
                }
            } catch (InvoiceError $e) {
                $e->dead && $l->update(['broken_at' => now()]);
                if ($e->dead || $e->retry) {
                    break;
                }
                Invoice::whereIn('id', $docs->modelKeys())->update(['seen_at' => now()]);
            }
        }
        $n && self::fresh($l->team_id);

        return $n;
    }

    /** Hantar dan tunggu sekejap keputusannya, supaya orang yang menekan butang nampak hasilnya. */
    public static function push(Invoice $i): Invoice
    {
        $l = InvoiceLink::live();
        if ($l && self::flush($l, $i)) {
            $l->mode === 'demo' || sleep(app()->runningUnitTests() ? 0 : 2);
            self::poll($l, $i->refresh());
        }

        return $i->refresh();
    }

    /** Kerja automatik: invois gabungan pada hari ketiga hingga ketujuh, dan nota untuk duit yang dipulangkan. */
    public static function books(InvoiceLink $l): int
    {
        if (! $l->mode || $l->broken_at || ! $l->auto || ! $l->ready()) {
            return 0;
        }
        $n = 0;
        $m = today()->startOfMonth()->subMonth();
        // Kalau LHDN dah tolak bulan ni sekali, tunggu orang betulkan dulu.
        if (now()->day >= 3 && now()->day <= config('einvoice.due_day') && ! Invoice::now($l)->where('kind', 'group')->where('month', $m)->where('status', 'invalid')->exists()) {
            $n += self::month($m, null)->count();
        }
        foreach (self::loose($l) as $x) {
            // Nota yang ditolak tak dicuba sendiri berulang kali.
            if (Invoice::now($l)->where('order_id', $x->order->id)->where('order_return_id', $x->ret?->id)->whereIn('kind', ['refund', 'credit'])->where('status', 'invalid')->exists()) {
                continue;
            }
            try {
                self::settle($x, null);
                $n++;
            } catch (ValidationException) {
                continue;
            }
        }

        return $n;
    }

    /**
     * Perkara yang perlu dibuat orang. Disimpan sekejap sebab menu bertanya di setiap halaman.
     *
     * @return array{month:?array,big:int,loose:int,invalid:int,asked:int,n:int}
     */
    public static function todo(InvoiceLink $l): array
    {
        return Cache::remember("einvoice:todo:$l->team_id:$l->mode", 120, function () use ($l) {
            $m = today()->startOfMonth()->subMonth();
            $s = self::sum(self::pending($l, $m, false));
            $r = ['month' => $s['n'] ? $s + ['key' => $m->format('Y-m')] : null, 'big' => self::pending($l, $m, true)->toBase()->getCountForPagination() + self::pending($l, today(), true)->toBase()->getCountForPagination(),
                'loose' => self::loose($l)->count(), 'invalid' => self::rejected($l)->count(), 'asked' => InvoiceRequest::pending($l)->where('status', 'open')->count()];

            return $r + ['n' => count(array_filter($r))];
        });
    }

    /** Invois pembeli yang ditolak dan belum diganti. */
    public static function rejected(InvoiceLink $l): Builder
    {
        return Invoice::now($l)->where('kind', 'invoice')->where('status', 'invalid')->where('created_at', '>', now()->subDays(40))
            ->whereHas('order', fn ($o) => $o->whereNotIn('status', Order::VOID)->whereNotExists(fn ($q) => $q->from('einvoice_orders as x')->whereColumn('x.order_id', 'orders.id')->where('x.live', $l->mode)))
            ->whereNotExists(fn ($q) => $q->from('einvoices as b')->whereColumn('b.order_id', 'einvoices.order_id')->whereColumn('b.id', '>', 'einvoices.id'));
    }

    public static function fresh(int $team): void
    {
        foreach (['demo', 'sandbox', 'production'] as $m) {
            Cache::forget("einvoice:todo:$team:$m");
        }
    }

    public static function due(Carbon $month): Carbon
    {
        return $month->copy()->startOfMonth()->addMonth()->day(config('einvoice.due_day'))->endOfDay();
    }

    private static function back(Order $o): int
    {
        return (int) OrderReturn::where('order_id', $o->id)->whereNotNull('refunded_at')->sum('refund');
    }

    /** Baki nilai order dalam dokumen asal selepas ditolak nota yang masih hidup. */
    private static function left(Invoice $base, Order $o): int
    {
        return (int) DB::table('einvoice_orders')->where('einvoice_id', $base->id)->where('order_id', $o->id)->value('amount')
            - (int) Invoice::where('parent_id', $base->id)->where('order_id', $o->id)->whereIn('status', Invoice::LIVE)->sum('total');
    }

    private static function store(int $team, \Closure $do): mixed
    {
        $x = DB::transaction(function () use ($do) {
            // Kunci ni juga menjaga nombor dokumen dan semakan "dah ada invois".
            $l = InvoiceLink::whereNotNull('mode')->lockForUpdate()->first();
            $l || self::no('order', __('Set up e-Invoice in Settings first.'));

            return $do($l);
        }, 3);
        self::fresh($team);

        return $x;
    }

    private static function add(InvoiceLink $l, string $kind, array $d): Invoice
    {
        $d['data']['seller'] = ['sst' => $l->sst ?: 'NA', 'email' => $l->email ?? ''] + $l->only(InvoiceLink::FIELDS);
        $i = Invoice::create($d + ['mode' => $l->mode, 'kind' => $kind, 'number' => sprintf('%s%05d', Invoice::KINDS[$kind][1], $l->next_number)]);
        $l->increment('next_number');

        return $i;
    }

    private static function no(string $key, string $why): never
    {
        throw ValidationException::withMessages([$key => $why]);
    }
}
