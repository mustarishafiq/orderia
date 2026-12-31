<?php

namespace App\Support;

use App\Mail\OrderMail;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Order;
use App\Models\Team;
use App\Models\WhatsAppLink;
use App\Support\Message\BuyerText;
use App\Support\Message\SendFailed;
use App\Support\Message\WhatsApp;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Berita order kepada pembeli. Mesej dimasukkan ke giliran dalam transaksi yang sama dengan perubahan order,
 * kemudian dihantar selepas skrin dipaparkan dan setiap minit.
 *
 * Order marketplace tak pernah dihantar mesej: marketplace dah maklumkan pembelinya sendiri, dan nombornya disembunyikan.
 */
class BuyerDesk
{
    /** Minit sebelum cubaan seterusnya. */
    private const WAIT = [1, 5, 30, 120];

    /** Berita parcel yang lewat sehari cuma mengelirukan. */
    private const STALE_HOURS = 24;

    private const KEEP_DAYS = 90;

    public static function mailReady(): bool
    {
        return ! self::mailDemo() || ! app()->isProduction();
    }

    /** Email hanya ditulis ke log. */
    public static function mailDemo(): bool
    {
        return in_array(config('mail.default'), ['log', null, ''], true);
    }

    /** @return array{lang:string,reply:?string,on:array<string,array<string,bool>>} */
    public static function prefs(Team $t): array
    {
        return ($t->settings['messages'] ?? []) + ['lang' => 'ms', 'reply' => null, 'on' => []];
    }

    /** Saluran yang betul-betul boleh dipakai sekarang. @return array<string,list<string>> jenis => saluran */
    public static function plan(Team $t): array
    {
        $p = self::prefs($t);
        $wa = array_filter($p['on'], fn ($x) => ! empty($x['wa'])) ? WhatsAppLink::first() : null;
        $out = [];
        foreach (BuyerText::KINDS as $k) {
            $use = array_keys(array_filter(['wa' => ! empty($p['on'][$k]['wa']) && $wa?->approved($k, $p['lang']), 'mail' => ! empty($p['on'][$k]['mail']) && self::mailReady()]));
            $use && $out[$k] = $use;
        }

        return $out;
    }

    /** Masukkan berita ke giliran. Selamat dipanggil dua kali untuk order yang sama. */
    public static function tell(iterable $ids, string $kind): void
    {
        $team = Team::find(app(Tenant::class)->id);
        $use = $team ? (self::plan($team)[$kind] ?? []) : [];
        if (! $use) {
            return;
        }
        $lang = self::prefs($team)['lang'];
        $wa = in_array('wa', $use, true) && WhatsAppLink::first()->demo;
        $n = 0;
        foreach (collect($ids)->chunk(200) as $part) {
            $rows = [];
            $q = Order::whereIn('id', $part)->whereNull('ext')->where('notify', true)->with(['items', 'customer', 'shipment', 'warehouse'])
                ->when($kind === 'pickup', fn ($q) => $q->where('courier', 'self'))
                ->when(in_array($kind, ['shipped', 'delivered'], true), fn ($q) => $q->where('courier', '!=', 'self'))
                // Order lama yang baru dikemas tak perlu mengejutkan pembeli.
                ->when($kind === 'shipped', fn ($q) => $q->where('status', 'shipped')->where('shipped_at', '>=', now()->subDays(3))->whereNotNull('tracking')->where('tracking', '!=', ''))
                ->when($kind === 'delivered', fn ($q) => $q->where('shipped_at', '>=', now()->subDays(14)));
            foreach ($q->orderBy('id')->get() as $o) {
                foreach ($use as $ch) {
                    ($to = self::reach($o, $ch)) && $rows[] = self::row($team->id, $o->id, $ch, $kind, $to, ['lang' => $lang, 'v' => BuyerText::data($o, $team, $lang)], $ch === 'wa' ? $wa : self::mailDemo());
                }
            }
            $rows && $n += Message::insertOrIgnore($rows);
        }
        $n && self::soon();
    }

    /** Saluran yang sampai kepada pembeli ni untuk satu jenis berita. @return array<string,string> saluran => alamat */
    public static function ways(Order $o, Team $t, string $kind, ?string $mail = null): array
    {
        if ($o->fromMarket() || ! $o->notify) {
            return [];
        }

        return array_filter(array_combine($use = self::plan($t)[$kind] ?? [], array_map(fn ($ch) => $ch === 'mail' && $mail ? $mail : self::reach($o, $ch), $use)));
    }

    /**
     * Berita tentang satu order dengan maklumatnya sendiri. ref yang sama tak dihantar dua kali.
     *
     * @param  \Closure(string):array<string,string>  $v  diberi bahasa mesej
     */
    public static function news(Order $o, string $kind, string $ref, \Closure $v, ?string $mail = null): bool
    {
        $t = Team::findOrFail($o->team_id);
        $lang = self::prefs($t)['lang'];
        $rows = [];
        foreach ($to = self::ways($o, $t, $kind, $mail) as $ch => $where) {
            $rows[] = ['ref' => $ref] + self::row($t->id, $o->id, $ch, $kind, $where, ['lang' => $lang, 'v' => $v($lang)], $ch === 'wa' ? (bool) WhatsAppLink::first()?->demo : self::mailDemo());
        }
        $rows && Message::insertOrIgnore($rows) && self::soon();

        return $to !== [];
    }

    /** Mesej contoh, ke nombor atau email yang ditaip admin. */
    public static function test(Team $t, string $channel, string $kind, string $to): void
    {
        $lang = self::prefs($t)['lang'];
        Message::insert(self::row($t->id, null, $channel, $kind, $to, ['lang' => $lang, 'v' => BuyerText::sample($t, $lang, $kind)], $channel === 'wa' ? (bool) WhatsAppLink::first()?->demo : self::mailDemo()));
        self::soon();
    }

    /** Mesej order yang gagal dan masih baru, jadi masih berguna kalau dihantar semula. */
    public static function fresh()
    {
        return Message::where('status', 'failed')->whereNotNull('order_id')->where('created_at', '>=', now()->subDays(2));
    }

    /** Hantar semula yang gagal, dengan nombor, email dan maklumat order yang terkini. */
    public static function again(Message $m): bool
    {
        $o = $m->order?->load(['items', 'customer', 'shipment', 'warehouse']);
        $to = $o ? self::reach($o, $m->channel) : null;
        $lang = $m->data['lang'];
        if ($o && in_array($m->kind, BuyerText::TAX, true)) {
            // Pembeli mungkin beri email dalam borang e-Invois sahaja, jadi ia tiada dalam order.
            $to ??= $m->channel === 'mail' ? $m->to : null;
            $v = InvoiceNews::still($m) ? $m->data['v'] : null;
        } else {
            $v = $to ? BuyerText::data($o, Team::find($m->team_id), $lang) : null;
        }
        if (! $to || ! $v) {
            return false;
        }
        $ok = Message::whereKey($m->id)->where('status', 'failed')->update(['to' => $to, 'data' => json_encode(['lang' => $lang, 'v' => $v], JSON_THROW_ON_ERROR), 'demo' => $m->channel === 'wa' ? (bool) WhatsAppLink::first()?->demo : self::mailDemo(),
            'status' => 'queued', 'error' => null, 'external_id' => null, 'attempts' => 0, 'next_at' => now(), 'created_at' => now()]);
        $ok && self::soon();

        return (bool) $ok;
    }

    /** Nombor atau email pembeli, kalau ada dan dia tak minta berhenti. */
    private static function reach(Order $o, string $ch): ?string
    {
        if ($ch === 'mail') {
            return $o->email ?: null;
        }

        return preg_match('/^\d{10,15}$/', (string) $o->phone) && ! $o->customer?->wa_stopped_at ? $o->phone : null;
    }

    private static function row(int $team, ?int $order, string $ch, string $kind, string $to, array $data, bool $demo): array
    {
        return ['team_id' => $team, 'order_id' => $order, 'channel' => $ch, 'kind' => $kind, 'to' => $to, 'data' => json_encode($data, JSON_THROW_ON_ERROR), 'status' => 'queued', 'demo' => $demo, 'next_at' => now(), 'created_at' => now(), 'updated_at' => now()];
    }

    /** Hantar selepas skrin dipaparkan, supaya staf tak tunggu Meta atau server email. Yang banyak disambung oleh jadual. */
    private static function soon(): void
    {
        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            $team = app(Tenant::class)->id;
            defer(fn () => self::flush(15, $team), 'messages');
        }
    }

    /** Hantar yang menunggu. Selamat dijalankan serentak. @return int bilangan yang berjaya */
    public static function flush(int $seconds = 50, ?int $only = null): int
    {
        $tenant = app(Tenant::class);
        $was = $tenant->id;
        $end = microtime(true) + $seconds;
        $all = fn () => Message::withoutGlobalScope('team')->when($only, fn ($q) => $q->where('team_id', $only));
        // Proses terhenti separuh jalan. Tak pasti sampai atau tidak, jadi jangan ulang.
        $all()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(10))->update(['status' => 'failed', 'error' => __('Stopped halfway, so it is not clear whether the message arrived.')]);
        $all()->where('status', 'queued')->where('created_at', '<', now()->subHours(self::STALE_HOURS))->update(['status' => 'failed', 'error' => __('It waited more than a day, so it was not sent.')]);
        $sent = 0;
        try {
            // Bergilir antara kedai, supaya kedai dengan beribu mesej tak menahan yang lain.
            do {
                $moved = 0;
                foreach ($all()->where('status', 'queued')->where('next_at', '<=', now())->distinct()->pluck('team_id') as $id) {
                    $tenant->id = $id;
                    $link = WhatsAppLink::first();
                    $wa = $link?->works();
                    foreach (['wa', 'mail'] as $ch) {
                        if (microtime(true) > $end || ($ch === 'wa' && ! $wa)) {
                            continue;
                        }
                        $rows = self::claim($ch);
                        $moved += $rows->count();
                        $sent += $rows->isEmpty() ? 0 : ($ch === 'wa' ? self::whatsapp($link, $rows) : self::mails($rows, $end));
                    }
                }
            } while ($moved && microtime(true) < $end);
        } finally {
            $tenant->id = $was;
        }

        return $sent;
    }

    /** Siapa yang berjaya tukar status, dialah yang hantar. */
    private static function claim(string $ch): Collection
    {
        $ids = Message::where('channel', $ch)->where('status', 'queued')->where('next_at', '<=', now())->orderBy('id')->limit(WhatsApp::POOL)->pluck('id')
            ->filter(fn ($id) => Message::whereKey($id)->where('status', 'queued')->update(['status' => 'sending', 'updated_at' => now()]));

        return Message::whereIn('id', $ids)->with('order.customer')->orderBy('id')->get();
    }

    private static function whatsapp(WhatsAppLink $l, Collection $rows): int
    {
        [$off, $rows] = $rows->partition(fn ($m) => $m->order?->customer?->wa_stopped_at);
        $off->each(fn ($m) => self::settle($m, new SendFailed(__('The buyer has stopped receiving messages.'))));
        if ($rows->isEmpty()) {
            return 0;
        }
        try {
            $got = $l->demo ? $rows->mapWithKeys(fn ($m) => [$m->id => "demo-$m->id"])->all() : WhatsApp::send($l, $rows);
        } catch (\Throwable $e) {
            report($e);
            $got = [];
        }
        $n = 0;
        foreach ($rows as $m) {
            $r = $got[$m->id] ?? new SendFailed(__('Something went wrong. See the server log.'));
            if ($r instanceof SendFailed && $r->dead) {
                // Simpan mesejnya. Ia dihantar sebaik kedai sambung semula.
                $l->update(['broken_at' => now()]);
                Message::whereKey($m->id)->update(['status' => 'queued', 'error' => $r->getMessage()]);

                continue;
            }
            $n += (int) self::settle($m, $r);
        }

        return $n;
    }

    private static function mails(Collection $rows, float $end): int
    {
        $team = Team::find($rows[0]->team_id);
        $n = 0;
        foreach ($rows as $m) {
            if (microtime(true) > $end) {
                Message::whereKey($m->id)->update(['status' => 'queued']);

                continue;
            }
            try {
                $m->order?->loadMissing('items');
                $r = Mail::to($m->to)->send(new OrderMail($m, $team, self::prefs($team)['reply']))?->getMessageId() ?: "mail-$m->id";
            } catch (TransportExceptionInterface $e) {
                // SMTP 5xx ialah penolakan tetap, contohnya alamat tak wujud.
                $code = (int) $e->getCode();
                $no = $code >= 500 && $code < 600;
                $r = new SendFailed($no ? __('The email server refused this address. (:n)', ['n' => $code]) : __('Could not reach the email server.'), ! $no);
            } catch (\Throwable $e) {
                report($e);
                $r = new SendFailed(__('Something went wrong. See the server log.'));
            }
            $n += (int) self::settle($m, $r);
        }

        return $n;
    }

    private static function settle(Message $m, string|SendFailed $r): bool
    {
        if ($r instanceof SendFailed) {
            $again = $r->retry && isset(self::WAIT[$m->attempts]);
            $m->update(['status' => $again ? 'queued' : 'failed', 'error' => Str::limit($r->getMessage(), 290), 'attempts' => $m->attempts + 1, 'next_at' => $again ? now()->addMinutes(self::WAIT[$m->attempts]) : null]);

            return false;
        }
        Message::whereKey($m->id)->update(['external_id' => Str::limit($r, 190, ''), 'error' => null, 'attempts' => $m->attempts + 1]);
        // Berita "sampai" daripada Meta kadang tiba dulu. Jangan undurkan statusnya.
        Message::whereKey($m->id)->where('status', 'sending')->update(['status' => 'sent']);

        return true;
    }

    /** Berita status daripada Meta. */
    public static function moved(array $s): bool
    {
        $m = Message::where('channel', 'wa')->where('external_id', (string) ($s['id'] ?? '-'))->first();
        // Status kadang tiba sebelum rujukan Meta sempat disimpan.
        if (! $m && preg_match('/^or-(\d+)$/', (string) ($s['biz_opaque_callback_data'] ?? ''), $x)) {
            $m = Message::where('channel', 'wa')->whereNull('external_id')->find((int) $x[1]);
        }
        $new = (string) ($s['status'] ?? '');
        if (! $m) {
            return false;
        }
        if ($new === 'failed') {
            $e = $s['errors'][0] ?? [];
            (Message::RANK[$m->status] ?? 9) < 2 && $m->update(['status' => 'failed', 'error' => WhatsApp::why((int) ($e['code'] ?? 0), $e['title'] ?? null)]);
        } elseif (isset(Message::RANK[$new]) && Message::RANK[$new] > (Message::RANK[$m->status] ?? 0)) {
            $m->update(['status' => $new, 'error' => null]);
        }

        return true;
    }

    /** Pembeli balas BERHENTI atau MULA. @return bool ya, itu salah satu daripadanya */
    public static function replied(array $m): bool
    {
        $word = mb_strtolower(trim((string) ($m['text']['body'] ?? $m['button']['text'] ?? ''), " .!\n\t"));
        $stop = in_array($word, ['berhenti', 'henti', 'stop', 'unsubscribe'], true);
        if (! $stop && ! in_array($word, ['mula', 'start'], true)) {
            return false;
        }
        Customer::where('phone', (string) ($m['from'] ?? '-'))->update(['wa_stopped_at' => $stop ? now() : null]);

        return true;
    }

    /** Kedai putuskan WhatsApp, atau tukar daripada mod cuba kepada nombor sebenar. */
    public static function dropWaiting(): void
    {
        Message::where('channel', 'wa')->where('status', 'queued')->update(['status' => 'failed', 'error' => __('WhatsApp was disconnected before this was sent.')]);
    }

    public static function prune(): void
    {
        Message::withoutGlobalScope('team')->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }
}
