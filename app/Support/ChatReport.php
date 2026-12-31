<?php

namespace App\Support;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Prestasi menjawab chat. Semua angka ikut masa jawapan dihantar.
 *
 * Satu soalan bermula pada mesej pertama pembeli yang belum dijawab, dan tamat pada jawapan pertama staf.
 * Bila kedai ada waktu kerja, hanya waktu buka dikira sebagai menunggu.
 * Balasan automatik dan nota tak dikira. Chat yang ditanda siap tanpa jawapan pun tak dikira.
 * Order dikira daripada chat kalau dibuat dalam masa DAYS hari selepas soalan pembeli dijawab. Ia milik jawapan terakhir sebelum order tu,
 * dan satu jawapan paling banyak satu order, supaya pelanggan tetap yang order setiap hari tak dikira berkali-kali.
 */
class ChatReport
{
    /** Hari selepas dijawab yang ordernya masih dikira daripada chat. */
    public const DAYS = 7;

    /** Minit yang dikira cepat. */
    public const QUICK = 60;

    /** Soalan yang lebih lama daripada ini sebelum tempoh laporan tak dicari lagi. */
    private const BACK = 30;

    /** @param Collection<int,object> $said jawapan: chat, user, at, secs @param Collection<int,object> $orders order: id, user, chat, answered, rm dan lain-lain */
    private function __construct(public Report $rep, public Collection $said, public Collection $orders) {}

    /** Tempoh ni dan tempoh sebelumnya, dibaca sekali. @return array{self,self} */
    public static function both(Report $rep, Hours $h): array
    {
        $old = $rep->before();
        $said = self::answers($old->from->copy()->subDays(self::DAYS), $rep->to, $h);
        $orders = self::orders($said, $old->from, $rep->to);

        return array_map(fn (Report $r) => new self($r, $said->filter(fn ($x) => $x->at >= $r->from->toDateTimeString() && $x->at < $r->to->toDateTimeString())->values(),
            $orders->filter(fn ($x) => $x->answered >= $r->from->toDateTimeString() && $x->answered < $r->to->toDateTimeString())->values()), [$rep, $old]);
    }

    /** Hanya angka seorang staf, untuk orang jualan yang tak patut nampak angka rakannya. */
    public function of(int $user): self
    {
        return new self($this->rep, $this->said->where('user', $user)->values(), $this->orders->where('user', $user)->values());
    }

    public function total(): object
    {
        return self::sum($this->said, $this->orders);
    }

    /** Setiap staf, dan yang dijawab di luar Orderia pada kunci 0. @return Collection<int,object> */
    public function staff(): Collection
    {
        $orders = $this->orders->groupBy('user');

        return $this->said->groupBy('user')->map(fn ($x, $u) => self::sum($x, $orders[$u] ?? collect()))->sortBy([['chats', 'desc'], ['speed', 'asc']]);
    }

    /** Ikut kedai marketplace atau WhatsApp. @return Collection<int|string,object> */
    public function places(): Collection
    {
        $orders = $this->orders->groupBy('place');

        return $this->said->groupBy('place')->map(fn ($x, $p) => self::sum($x, $orders[$p] ?? collect()))->sortByDesc('chats');
    }

    public function dates(): Collection
    {
        $len = $this->rep->byMonth() ? 7 : 10;
        $said = $this->said->groupBy(fn ($x) => substr($x->at, 0, $len));
        $orders = $this->orders->groupBy(fn ($x) => substr($x->answered, 0, $len));
        $out = collect();
        for ($d = $this->rep->from->copy(); $d->lt($this->rep->to); $len === 7 ? $d->startOfMonth()->addMonth() : $d->addDay()) {
            $k = substr($d->toDateString(), 0, $len);
            $out->push((object) (['date' => $d->copy()] + (array) self::sum($said[$k] ?? collect(), $orders[$k] ?? collect())));
        }

        return $out;
    }

    /** Soalan pembeli ikut jam ia ditanya. @return list<int> 24 angka */
    public function hours(): array
    {
        $n = $this->said->countBy(fn ($x) => (int) substr($x->asked, 11, 2));

        return array_map(fn ($h) => $n[$h] ?? 0, range(0, 23));
    }

    /** Tempoh dalam ayat pendek: 12 min, 3 jam 20 min, 2 hari. */
    public static function took(?int $secs): string
    {
        if ($secs === null) {
            return '-';
        }
        $m = max(1, (int) round($secs / 60));
        [$h, $r] = [intdiv($m, 60), $m % 60];

        return match (true) {
            $m < 60 => __(':n min', ['n' => $m]),
            $m < 600 && $r => __(':h h :m min', ['h' => $h, 'm' => $r]),
            $m < 2880 => __(':n h', ['n' => (int) round($m / 60)]),
            default => trans_choice('1 day|:n days', (int) round($m / 1440), ['n' => (int) round($m / 1440)]),
        };
    }

    private static function sum(Collection $said, Collection $orders): object
    {
        $n = $said->count();
        $quick = $said->where('secs', '<=', self::QUICK * 60)->count();

        return (object) ['chats' => $said->unique('chat')->count(), 'asked' => $n, 'speed' => $n ? (int) $said->median('secs') : null, 'quick' => $n ? (int) round($quick / $n * 100) : null,
            'late' => $said->where('secs', '>', Chat::LATE * 3600)->count(), 'orders' => $orders->count(), 'sales' => (int) $orders->sum('rm'), 'won' => $orders->unique('chat')->count()];
    }

    /** Padankan setiap soalan dengan jawapan pertamanya. */
    private static function answers(Carbon $from, Carbon $to, Hours $h): Collection
    {
        $rows = ChatMessage::query()->join('chats as c', 'c.id', '=', 'chat_messages.chat_id')
            ->where('chat_messages.sent_at', '>=', $from->copy()->subDays(self::BACK))->where('chat_messages.sent_at', '<', $to)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('from', 'buyer')->where('kind', '!=', 'gone'))->orWhere(fn ($w) => $w->where('from', 'shop')->where('status', 'sent'))->orWhere('kind', 'done'))
            ->orderBy('chat_messages.chat_id')->orderBy('chat_messages.sent_at')->orderBy('chat_messages.id')->toBase()
            ->select('chat_messages.chat_id as chat', 'chat_messages.from as by', 'chat_messages.user_id as user', 'chat_messages.sent_at as at', 'c.done_at as done', 'c.wa', 'c.market_shop_id as shop');
        $out = [];
        $chat = $ask = null;
        $start = $from->toDateTimeString();
        foreach ($rows->cursor() as $m) {
            $m->chat === $chat || [$chat, $ask] = [$m->chat, null];
            // Chat yang ditanda siap sebelum tandanya mula disimpan sebagai mesej.
            if ($ask !== null && $m->done !== null && $ask <= $m->done && $m->at > $m->done) {
                $ask = null;
            }
            if ($m->by === 'buyer') {
                $ask ??= $m->at;
            } elseif ($m->by !== 'shop') {
                $ask = null;
            } elseif ($ask !== null) {
                $m->at >= $start && $out[] = (object) ['chat' => (int) $m->chat, 'user' => (int) $m->user, 'asked' => $ask, 'at' => $m->at, 'secs' => $h->secs(strtotime($ask), strtotime($m->at)), 'place' => $m->wa !== null ? 'whatsapp' : (int) $m->shop];
                $ask = null;
            }
        }

        return collect($out);
    }

    /** Order yang dibuat selepas soalan pembelinya dijawab. */
    private static function orders(Collection $said, Carbon $from, Carbon $to): Collection
    {
        $by = $said->groupBy('chat');
        $got = [];
        $base = fn () => Order::whereNotIn('orders.status', Order::VOID)->where('orders.created_at', '>=', $from)->where('orders.created_at', '<', $to->copy()->addDays(self::DAYS))->toBase()
            ->select('orders.id', 'orders.number', 'orders.name', 'orders.channel', 'orders.total', 'orders.created_at', 'c.id as chat')
            ->selectSub(DB::table('order_returns as r')->whereColumn('r.order_id', 'orders.id')->whereNotNull('r.refunded_at')->where('r.status', '!=', 'cancelled')->selectRaw('coalesce(sum(r.refund), 0)'), 'refund');
        foreach ($by->keys()->chunk(500) as $ids) {
            $ways = [
                // Pembeli WhatsApp dikenali melalui nombor telefon, pembeli marketplace melalui id mereka.
                fn ($j) => $j->on('c.phone', '=', 'orders.phone')->whereNotNull('c.wa')->where('c.phone', '!=', ''),
                fn ($j) => $j->on('c.market_shop_id', '=', 'orders.market_shop_id')->on('c.buyer', '=', 'orders.ext_buyer'),
                fn ($j) => $j->on('c.order_id', '=', 'orders.id'),
            ];
            foreach ($ways as $way) {
                foreach ($base()->join('chats as c', fn ($j) => $way($j->on('c.team_id', '=', 'orders.team_id')))->whereIn('c.id', $ids)->get() as $o) {
                    $last = $by[$o->chat]->last(fn ($x) => $x->at <= $o->created_at);
                    if (! $last || strtotime($o->created_at) - strtotime($last->at) > self::DAYS * 86400 || (isset($got[$o->id]) && $got[$o->id]->answered >= $last->at)) {
                        continue;
                    }
                    $got[$o->id] = (object) ['id' => $o->id, 'number' => $o->number, 'name' => $o->name, 'channel' => $o->channel, 'at' => $o->created_at, 'rm' => (int) $o->total - (int) $o->refund, 'chat' => (int) $o->chat, 'user' => $last->user, 'place' => $last->place, 'answered' => $last->at];
                }
            }
        }

        return collect($got)->sortBy([['at', 'asc'], ['id', 'asc']])->unique(fn ($o) => "$o->chat|$o->answered")->reverse()->values();
    }
}
