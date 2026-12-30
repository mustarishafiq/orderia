<?php

namespace App\Support;

use App\Models\Hook;
use App\Models\HookSend;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shopfront;
use App\Models\Team;
use GuzzleHttp\Exception\RequestException as TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Webhook: memberitahu sistem luar bila order atau stok berubah.
 *
 * Berita masuk giliran dalam transaksi yang sama dengan perubahannya, kemudian dihantar selepas
 * skrin dipaparkan dan setiap minit. Satu berita boleh sampai lebih daripada sekali, tapi tak hilang.
 */
class HookDesk
{
    /** Minit sebelum cubaan seterusnya. Semuanya lebih kurang 20 jam. */
    private const WAIT = [1, 5, 30, 120, 360, 720];

    /** Alamat yang tak menjawab selama ni berhenti dihubungi. */
    private const GIVE_UP_HOURS = 24;

    private const POOL = 10;

    /** Jawapan penerima tak dibaca lebih daripada ni. */
    private const MAX_REPLY = 65536;

    public const KEEP_DAYS = 14;

    /** Rekod order => berita kepada sistem luar. */
    private const ORDER = [
        'created' => 'order.created', 'bought' => 'order.created', 'api' => 'order.created', 'sold' => 'order.created',
        'paid' => 'order.paid', 'paidonline' => 'order.paid', 'ready' => 'order.packed', 'shipped' => 'order.shipped', 'done' => 'order.delivered',
        'cancelled' => 'order.cancelled', 'received' => 'order.returned',
        'edited' => 'order.updated', 'booked' => 'order.updated', 'unbooked' => 'order.updated', 'arranged' => 'order.updated', 'resized' => 'order.updated',
    ];

    /** @return array<string,array{0:string,1:string,2:string}> berita => [ikon, nama, bila] */
    public static function events(): array
    {
        return [
            'order.created' => ['order', __('New order'), __('From any channel')],
            'order.paid' => ['duit', __('Order paid'), __('You confirm it, or it is paid online')],
            'order.updated' => ['ubah', __('Order changed'), __('Address, courier or tracking number')],
            'order.packed' => ['kotak', __('Order packed'), __('Waiting for the courier')],
            'order.shipped' => ['lori', __('Order shipped'), __('With the tracking number')],
            'order.delivered' => ['ok', __('Order delivered'), __('The buyer has the parcel')],
            'order.cancelled' => ['silang', __('Order cancelled'), __('The stock is free again')],
            'order.returned' => ['pulang', __('Order returned'), __('The parcel is back at the shop')],
            'stock.changed' => ['stok', __('Stock changed'), __('The number that can be sold')],
        ];
    }

    public static function name(string $event): string
    {
        return $event === 'ping' ? __('Test') : (self::events()[$event][1] ?? $event);
    }

    public static function secret(): string
    {
        return 'whsec_'.Str::random(32);
    }

    // ---------- masuk giliran ----------

    /** Dipanggil untuk setiap rekod order. @param iterable<int> $ids */
    public static function order(iterable $ids, string $kind): void
    {
        isset(self::ORDER[$kind]) && self::queue(self::ORDER[$kind], collect($ids));
    }

    /** Dipanggil setiap kali satu produk disimpan. Unit yang keluar bersama parcel dah lama ditempah, jadi ia tak mengubah apa-apa. */
    public static function stock(Product $p): void
    {
        if ($p->bundle || $p->on_hand - $p->reserved === (int) $p->getOriginal('on_hand') - (int) $p->getOriginal('reserved')) {
            return;
        }
        // Bundle yang ada barang ni turut berubah.
        self::queue('stock.changed', fn () => Product::where('active', true)->where(fn ($q) => $q->whereKey($p->id)->orWhereHas('parts', fn ($x) => $x->whereKey($p->id)))->pluck('id'));
    }

    /** @param Collection<int,int>|\Closure():Collection<int,int> $ids */
    private static function queue(string $event, Collection|\Closure $ids): void
    {
        $hooks = Hook::live()->get(['id', 'team_id', 'events'])->filter(fn ($h) => in_array($event, $h->events, true));
        if ($hooks->isEmpty()) {
            return;
        }
        $ids = $ids instanceof \Closure ? $ids() : $ids;
        foreach ($hooks as $h) {
            foreach ($ids->chunk(200) as $part) {
                // Yang belum dihantar akan membawa keadaan terkini, jadi tak perlu dua.
                $has = HookSend::where('hook_id', $h->id)->where('event', $event)->where('status', 'queued')->whereNull('body')->whereIn('subject_id', $part)->pluck('subject_id')->all();
                $rows = $part->diff($has)->map(fn ($id) => self::row($h, $event, $id))->values()->all();
                $rows && HookSend::insert($rows);
            }
        }
        self::soon();
    }

    public static function test(Hook $h): HookSend
    {
        $s = HookSend::create(['hook_id' => $h->id, 'uid' => (string) Str::uuid(), 'event' => 'ping', 'status' => 'sending', 'next_at' => now()]);
        self::send($h, collect([$s]), retry: false);

        return $s->refresh();
    }

    private static function row(Hook $h, string $event, ?int $id): array
    {
        return ['team_id' => $h->team_id, 'hook_id' => $h->id, 'uid' => (string) Str::uuid(), 'event' => $event, 'subject_id' => $id, 'status' => 'queued', 'next_at' => now(), 'created_at' => now(), 'updated_at' => now()];
    }

    private static function soon(): void
    {
        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            $team = app(Tenant::class)->id;
            defer(fn () => self::flush(12, $team), 'webhooks');
        }
    }

    // ---------- hantar ----------

    /** Hantar yang menunggu. Selamat dijalankan serentak. @return int bilangan yang diterima */
    public static function flush(int $seconds = 50, ?int $only = null): int
    {
        $tenant = app(Tenant::class);
        $was = $tenant->id;
        $end = microtime(true) + $seconds;
        $all = fn () => HookSend::withoutGlobalScope('team')->when($only, fn ($q) => $q->where('hook_sends.team_id', $only));
        // Proses terhenti separuh jalan. Penerima boleh kenal yang berulang melalui id, jadi hantar semula.
        $all()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'queued', 'next_at' => now()]);
        $sent = 0;
        try {
            // Bergilir antara alamat, supaya satu yang perlahan tak menahan yang lain.
            do {
                $moved = 0;
                foreach ($all()->where('status', 'queued')->where('next_at', '<=', now())->distinct()->pluck('team_id', 'hook_id') as $id => $team) {
                    if (microtime(true) > $end) {
                        break;
                    }
                    $tenant->id = $team;
                    $h = Hook::live()->find($id);
                    if (! $h) {
                        self::stop($id);

                        continue;
                    }
                    $rows = self::claim($h);
                    $moved += $rows->count();
                    $sent += $rows->isEmpty() ? 0 : self::send($h, $rows);
                }
            } while ($moved && microtime(true) < $end);
        } finally {
            $tenant->id = $was;
        }

        return $sent;
    }

    private static function claim(Hook $h): Collection
    {
        $ids = HookSend::where('hook_id', $h->id)->where('status', 'queued')->where('next_at', '<=', now())->orderBy('id')->limit(self::POOL)->pluck('id')
            ->filter(fn ($id) => HookSend::whereKey($id)->where('status', 'queued')->update(['status' => 'sending', 'updated_at' => now()]));

        return HookSend::whereIn('id', $ids)->orderBy('id')->get();
    }

    private static function send(Hook $h, Collection $rows, bool $retry = true): int
    {
        self::fill($rows);
        [$rows, $gone] = $rows->partition(fn ($s) => $s->body);
        $gone->each->delete();
        if ($rows->isEmpty()) {
            return 0;
        }
        $pin = HookUrl::pin($h->url);
        $got = [];
        if ($pin !== null) {
            try {
                $got = Http::pool(fn (Pool $p) => $rows->map(fn ($s) => self::post($p->as((string) $s->id), $h, $s, $pin))->all());
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $n = 0;
        foreach ($rows as $s) {
            $r = $got[$s->id] ?? null;
            $code = $r instanceof Response ? $r->status() : null;
            if ($code >= 200 && $code < 300) {
                $s->update(['status' => 'sent', 'code' => $code, 'error' => null, 'attempts' => $s->attempts + 1, 'next_at' => null]);
                $n++;

                continue;
            }
            // Silap dalam kod sendiri tak patut kelihatan macam alamat yang rosak.
            $r instanceof \Throwable && ! $r instanceof ConnectionException && ! $r instanceof TransferException && report($r);
            $why = match (true) {
                $pin === null => __('This address cannot be reached from here. Check the link.'),
                $code !== null => self::said($r),
                $r instanceof ConnectionException && str_contains($r->getMessage(), 'timed out') => __('No answer within 10 seconds.'),
                default => __('Could not connect to the address.'),
            };
            $again = $retry && isset(self::WAIT[$s->attempts]);
            $s->update(['status' => $again ? 'queued' : 'failed', 'code' => $code, 'error' => Str::limit($why, 290), 'attempts' => $s->attempts + 1, 'next_at' => $again ? now()->addMinutes(self::WAIT[$s->attempts]) : null]);
        }
        if ($n) {
            $h->update(['sent_at' => now(), 'failing_at' => null]);
        } elseif ($retry) {
            $gone = collect($got)->contains(fn ($r) => $r instanceof Response && $r->status() === 410);
            $h->failing_at ??= now();
            // 410 bermaksud penerima sendiri minta berhenti.
            if ($gone || $h->failing_at->lt(now()->subHours(self::GIVE_UP_HOURS))) {
                $h->broken_at = now();
            }
            $h->save();
            $h->broken_at && self::stop($h->id);
        }

        return $n;
    }

    private static function post($to, Hook $h, HookSend $s, array $pin)
    {
        $body = json_encode($s->body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $t = now()->timestamp;

        return $to->withoutRedirecting()->connectTimeout(5)->timeout(10)
            ->withHeaders(['User-Agent' => 'Orderia-Webhook/1', 'Orderia-Event' => $s->event, 'Orderia-Delivery' => $s->uid, 'Orderia-Signature' => 't='.$t.',v1='.self::sign($h->secret, $t, $body)])
            ->withOptions(['progress' => fn ($size, $down) => $down > self::MAX_REPLY] + ($pin ? ['curl' => [CURLOPT_RESOLVE => $pin]] : []))
            ->withBody($body, 'application/json')->post($h->url);
    }

    public static function sign(string $secret, int $t, string $body): string
    {
        return hash_hmac('sha256', "$t.$body", $secret);
    }

    private static function said(Response $r): string
    {
        $text = Str::squish(strip_tags(mb_scrub(substr($r->body(), 0, 2000))));

        return trim(__('The address answered with error :n.', ['n' => $r->status()]).' '.Str::limit($text, 160));
    }

    /** Isi dibina masa dihantar, jadi ia membawa keadaan terkini. Cubaan semula menghantar isi yang sama. */
    private static function fill(Collection $rows): void
    {
        $new = $rows->whereNull('body');
        if ($new->isEmpty()) {
            return;
        }
        [$stock, $order] = $new->where('event', '!=', 'ping')->partition(fn ($s) => $s->event === 'stock.changed');
        $orders = $order->isEmpty() ? collect() : Order::with(ApiShape::ORDER_WITH)->whereIn('id', $order->pluck('subject_id'))->get()->keyBy('id');
        $products = $stock->isEmpty() ? collect() : Product::with(ApiShape::PRODUCT_WITH)->whereIn('id', $stock->pluck('subject_id'))->get()->keyBy('id');
        $steps = $products->isEmpty() ? [] : PriceDesk::steps($products->values());
        $f = $orders->isEmpty() ? null : Shopfront::first();
        $shop = Team::find($rows->first()->team_id)->name;
        foreach ($new as $s) {
            $data = match (true) {
                $s->event === 'ping' => ['message' => 'It works.'],
                $s->event === 'stock.changed' => ($p = $products[$s->subject_id] ?? null) ? ApiShape::product($p, $steps[$p->id][0][1]) : null,
                default => ($o = $orders[$s->subject_id] ?? null) ? ApiShape::order($o, $f) : null,
            };
            $data && $s->update(['body' => ['id' => $s->uid, 'event' => $s->event, 'created_at' => $s->created_at->toIso8601String(), 'shop' => $shop, 'data' => $data]]);
        }
    }

    /** Alamat ditutup, jadi yang menunggu tak akan dihantar. */
    public static function stop(int $hook): void
    {
        HookSend::where('hook_id', $hook)->where('status', 'queued')->update(['status' => 'failed', 'error' => __('The webhook was off, so this was not sent.'), 'next_at' => null]);
    }

    /** Yang gagal dan alamatnya masih hidup. */
    public static function fresh()
    {
        return HookSend::where('status', 'failed')->where('event', '!=', 'ping')->where('created_at', '>=', now()->subDays(3))->whereIn('hook_id', Hook::live()->select('id'));
    }

    public static function again($q): int
    {
        $n = $q->where('status', 'failed')->update(['status' => 'queued', 'attempts' => 0, 'error' => null, 'code' => null, 'next_at' => now()]);
        $n && self::soon();

        return $n;
    }

    public static function prune(): void
    {
        HookSend::withoutGlobalScope('team')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }
}
