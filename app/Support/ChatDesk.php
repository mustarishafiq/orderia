<?php

namespace App\Support;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\User;
use App\Models\WhatsAppLink;
use App\Support\Market\Client;
use App\Support\Market\MarketError;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Chat pembeli antara Orderia dengan marketplace. Bahagian WhatsApp yang berbeza ada dalam WaDesk.
 *
 * Marketplace ialah sumber sebenar untuk isi chat. Orderia hanya menyimpan salinan, siapa yang jawab,
 * dan sejak bila pembeli menunggu.
 */
class ChatDesk
{
    public const MAX = 2000;

    /** Kali pertama, chat yang lebih lama dari ini tak dibawa masuk. */
    private const DAYS = 14;

    /** Had halaman setiap pusingan, supaya kuota harian marketplace tak habis. */
    private const PAGES = 10;

    /** Selepas kali pertama, semua yang berubah dibaca walaupun server lama terhenti. */
    private const MORE = 50;

    /** Selepas gagal, tunggu dulu sebelum cuba lagi. */
    private const PAUSE = 5;

    /** Kedai yang chatnya boleh dibaca di sini. */
    public static function shops(): Builder
    {
        return MarketShop::open()->whereIn('market', array_keys(array_filter(Client::ALL, fn ($c) => $c::CHAT)));
    }

    /** Ada tempat yang chatnya masuk ke sini. */
    public static function any(): bool
    {
        return WhatsAppLink::exists() || self::shops()->exists();
    }

    /** Ambil chat yang berubah sejak pusingan lepas. @return int bilangan mesej baru */
    public static function pull(MarketShop $s, bool $now = false): int
    {
        if (! $s->works() || (! $now && $s->chat_error && $s->chat_try_at?->gt(now()->subMinutes(self::PAUSE)))) {
            return 0;
        }

        return Cache::lock("chats-$s->id", 600)->get(function () use ($s) {
            try {
                $n = self::read($s);
            } catch (MarketError $e) {
                $s->update(['chat_error' => Str::limit($e->getMessage(), 290), 'chat_try_at' => now()]);
                throw $e;
            }

            return $n;
        }) ?: 0;
    }

    private static function read(MarketShop $s): int
    {
        $api = $s->api();
        $start = now();
        $first = $s->chat_at === null;
        $from = $first ? $start->copy()->subDays(self::DAYS) : $s->chat_at->copy()->subMinutes(3);
        $n = 0;
        $bad = [];
        $cursor = '';
        for ($i = 0; $i < ($first ? self::PAGES : self::MORE) && $cursor !== null; $i++) {
            [$rows, $cursor] = $api->chats($cursor);
            $live = array_filter($rows, fn ($r) => $r['at'] >= $from->timestamp);
            foreach ($live as $r) {
                try {
                    $n += self::take($s, $r, $api, $first);
                } catch (MarketError $e) {
                    // Satu chat bermasalah tak patut halang yang lain, tapi beberapa bermaksud sambungan yang bermasalah.
                    $bad[] = $r['at'];
                    count($bad) > 2 && throw $e;
                }
            }
            // Chat yang disemat boleh duduk di atas walaupun lama, jadi berhenti hanya bila satu halaman penuh dah lama.
            if (! $live) {
                break;
            }
        }
        // Chat yang gagal dicuba lagi pada pusingan seterusnya, paling lama sehari.
        $at = $bad ? Carbon::createFromTimestamp(max(min($bad), $start->copy()->subDay()->timestamp), config('app.timezone')) : $start;
        $s->update(['chat_at' => $at->min($start), 'chat_try_at' => $start, 'chat_error' => null]);

        return $n;
    }

    private static function take(MarketShop $s, array $r, Client $api, bool $first): int
    {
        if ($r['ext'] === '' || strlen($r['ext']) > 120) {
            return 0;
        }
        $c = Chat::where('market_shop_id', $s->id)->where('ext', $r['ext'])->first()
            // Chat yang dimulakan dari sini belum tahu nombornya.
            ?? ($r['buyer'] ? Chat::where('market_shop_id', $s->id)->whereNull('ext')->where('buyer', $r['buyer'])->first() : null)
            ?? new Chat(['market_shop_id' => $s->id]);
        $new = ! $c->exists;
        $c->fill(array_filter(['ext' => $r['ext'], 'buyer' => $r['buyer'] ? Str::limit($r['buyer'], 40, '') : null, 'name' => MarketDesk::text($r['name'], 100), 'photo' => self::link($r['photo'], $s)]) + ['open' => $r['open']]);
        $c->name ??= __(':m buyer', ['m' => $s->info()['name']]);
        $c->save();
        if (! $new && $r['last'] !== '' && $r['last'] === $c->last_ext) {
            return 0;
        }

        return self::on($c, function () use ($c, $r, $api, $first) {
            $n = self::load($c, $api);
            // Chat lama yang dah dibaca di aplikasi marketplace dikira selesai masa mula disambung.
            $first && ! $r['unread'] && $r['at'] < now()->subDay()->timestamp && $c->done_at = now();
            self::settle($c, $r['last']);

            return $n;
        });
    }

    /** Satu chat satu kerja: mesej yang sedang dihantar tak patut dibaca balik sebagai mesej lain. */
    public static function on(Chat $c, callable $do): mixed
    {
        try {
            return Cache::lock("chat-$c->id", 120)->block(20, function () use ($c, $do) {
                $c->refresh();

                return $do();
            });
        } catch (LockTimeoutException) {
            throw new MarketError(__('This chat is busy. Try again in a moment.'));
        }
    }

    /** Baca mesej ke belakang sehingga jumpa yang dah ada. */
    private static function load(Chat $c, Client $api): int
    {
        if (! $c->ext || $c->byWa()) {
            return 0;
        }
        $n = 0;
        $cursor = '';
        $empty = ! ChatMessage::where('chat_id', $c->id)->whereNotNull('ext')->exists();
        for ($i = 0; $i < ($empty ? 2 : self::PAGES) && $cursor !== null; $i++) {
            [$rows, $cursor] = $api->chatMessages($c, $cursor);
            $rows = array_filter($rows, fn ($m) => $m['ext'] !== '' && strlen($m['ext']) <= 120);
            $have = ChatMessage::where('chat_id', $c->id)->whereIn('ext', array_column($rows, 'ext'))->get()->keyBy('ext');
            foreach (array_reverse($rows) as $m) {
                $old = $have[$m['ext']] ?? null;
                if ($old) {
                    $m['kind'] === 'gone' && $old->kind !== 'gone' && $old->update(['kind' => 'gone', 'text' => null, 'url' => null, 'ref' => null]);
                } else {
                    self::keep($c, $m);
                    $n++;
                }
            }
            if ($have->isNotEmpty()) {
                break;
            }
        }

        return $n;
    }

    private static function keep(Chat $c, array $m): void
    {
        $at = Carbon::createFromTimestamp($m['at'] ?: time(), config('app.timezone'));
        $text = is_scalar($m['text']) ? Str::limit(trim((string) $m['text']), 5000) : null;
        // Mesej kita sendiri yang tak sempat dapat nombornya, contohnya bila marketplace lambat jawab.
        $mine = $m['from'] === 'shop' ? ChatMessage::where('chat_id', $c->id)->whereNull('ext')->whereIn('from', ['shop', 'auto'])->where('kind', $m['kind'])
            ->when($m['kind'] === 'text', fn ($q) => $q->where('text', $text))->when($m['kind'] === 'order', fn ($q) => $q->where('ref', (string) $m['ref']))
            ->whereBetween('sent_at', [$at->copy()->subMinutes(10), $at->copy()->addMinutes(10)])->oldest('id')->first() : null;
        if ($mine) {
            $mine->update(['ext' => $m['ext'], 'status' => 'sent', 'error' => null, 'sent_at' => $at]);

            return;
        }
        $gone = $m['kind'] === 'gone';
        ChatMessage::create(['chat_id' => $c->id, 'ext' => $m['ext'], 'from' => $m['from'], 'kind' => $m['kind'], 'text' => $gone || $text === '' ? null : $text, 'url' => $gone ? null : self::link($m['url'], $c->shop),
            'ref' => $gone ? null : MarketDesk::text($m['ref'], 120), 'status' => $m['why'] ? 'blocked' : 'sent', 'error' => MarketDesk::text($m['why'], 300), 'sent_at' => $at]);
    }

    /** Kira semula sejak bila pembeli menunggu, dan ringkasan untuk senarai. */
    public static function settle(Chat $c, ?string $last = null): void
    {
        $all = fn () => ChatMessage::where('chat_id', $c->id);
        // Jawapan automatik belum menjawab soalan pembeli.
        $said = $all()->where('from', 'shop')->whereIn('status', ['sent', 'sending'])->max('sent_at');
        $from = collect([$said, $c->done_at])->filter()->map(fn ($t) => Carbon::parse($t))->max();
        $ask = $all()->where('from', 'buyer')->where('kind', '!=', 'gone')->when($from, fn ($q) => $q->where('sent_at', '>', $from));
        $seen = collect([$from, $c->read_at])->filter()->max();
        // Selagi pembeli menunggu, soalannya yang ditunjuk, bukan balasan automatik.
        $new = $all()->whereIn('from', $ask->exists() ? ['buyer', 'shop'] : ['buyer', 'shop', 'auto'])->latest('sent_at')->latest('id')->first() ?? $all()->where('from', '!=', 'note')->whereNotIn('kind', ['give', 'done'])->latest('sent_at')->latest('id')->first();
        $c->fill(['waiting_at' => (clone $ask)->min('sent_at'), 'unread' => $seen ? (clone $ask)->where('sent_at', '>', $seen)->count() : $ask->count()]);
        $new && $c->fill(['last_at' => $new->sent_at, 'last_id' => $new->id]);
        $c->byWa() && $c->asked_at = $all()->where('from', 'buyer')->max('sent_at');
        $last !== null && $last !== '' && $c->last_ext = Str::limit($last, 120, '');
        $c->save();
        ChatShare::share($c);
    }

    /** Staf buka chat ni. */
    public static function seen(Chat $c): void
    {
        if (! $c->unread) {
            return;
        }
        $c->update(['unread' => 0, 'read_at' => now()]);
        ($c->ext || $c->byWa()) && app()->terminating(function () use ($c) {
            app(Tenant::class)->id = $c->team_id;
            try {
                $c->api()->readChat($c);
            } catch (MarketError) {
                // Tanda dibaca sahaja, tak perlu dicuba lagi.
            }
        });
    }

    /** Selesai tanpa jawapan, contohnya bila pembeli hanya cakap terima kasih. */
    public static function done(Chat $c, bool $on, ?User $by = null): void
    {
        // Disimpan juga sebagai mesej, sebab done_at hanya ingat yang terakhir dan laporan perlu semuanya.
        if ($on && $c->waiting_at) {
            ChatMessage::create(['chat_id' => $c->id, 'user_id' => $by?->id, 'from' => 'system', 'kind' => 'done', 'sent_at' => now()]);
        } elseif (! $on && $c->done_at) {
            ChatMessage::where('chat_id', $c->id)->where('kind', 'done')->where('sent_at', '>=', $c->done_at->copy()->subSeconds(2))->delete();
        }
        $c->done_at = $on ? now() : null;
        self::settle($c);
    }

    /** Simpan dulu, baru hantar, supaya ayat yang gagal tak hilang. $token elak hantar dua kali. */
    public static function reply(Chat $c, User $by, string $kind, string $what, string $token, ?string $ref = null): ChatMessage
    {
        $m = ChatMessage::firstOrCreate(['chat_id' => $c->id, 'token' => $token], ['user_id' => $by->id, 'from' => 'shop', 'kind' => $kind, in_array($kind, ['image', 'order'], true) ? 'ref' : 'text' => $what, 'status' => 'sending', 'sent_at' => now()] + ($ref ? ['ref' => $ref] : []));
        ChatShare::take($c, $by);
        $m->wasRecentlyCreated && self::send($c, $m);

        return $m;
    }

    /** Balasan automatik waktu kedai tutup. $token menghalang pembeli dapat dua. */
    public static function away(Chat $c, string $text, string $token): bool
    {
        // Mungkin staf sempat menjawab sementara itu.
        if (! $c->refresh()->waiting_at) {
            return false;
        }
        $m = ChatMessage::firstOrCreate(['chat_id' => $c->id, 'token' => $token], ['from' => 'auto', 'kind' => 'text', 'text' => $text, 'status' => 'sending', 'sent_at' => now()]);
        $m->wasRecentlyCreated && self::send($c, $m);

        return $m->wasRecentlyCreated && $m->refresh()->status === 'sent';
    }

    public static function again(Chat $c, ChatMessage $m): void
    {
        if ($m->status !== 'failed' || $m->from !== 'shop') {
            return;
        }
        self::send($c, $m, true);
    }

    private static function send(Chat $c, ChatMessage $m, bool $again = false): void
    {
        try {
            self::on($c, function () use ($c, $m, $again) {
                $c->works() || throw new MarketError(__('This chat cannot be answered now.'));
                $api = $c->api();
                if ($again) {
                    // Mungkin dah sampai walaupun marketplace tak sempat jawab.
                    $api instanceof Client && self::load($c, $api);
                    if (($m->refresh()->ext && ! $c->byWa()) || $m->status !== 'failed') {
                        return;
                    }
                }
                $m->update(['status' => 'sending', 'error' => null, 'sent_at' => now()]);
                $r = $api->say($c, $c->byWa() ? $m : $m->kind, $m->kind === 'image' ? self::jpg($m->ref) : (string) ($m->text ?? $m->ref));
                $ext = $r['ext'] === '' ? null : Str::limit($r['ext'], 255, '');
                // Mungkin dah dibaca balik sebagai mesej lain.
                $ext && ChatMessage::where('chat_id', $c->id)->where('ext', $ext)->whereKeyNot($m->id)->delete();
                $m->update(['ext' => $ext, 'status' => 'sent']);
                $r['chat'] && ! $c->ext && $c->update(['ext' => Str::limit($r['chat'], 120, '')]);
                $m->from === 'shop' && $c->update(['read_at' => now()]);
            });
        } catch (MarketError $e) {
            $m->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 290)]);
        }
        self::settle($c->refresh());
    }

    /** Gambar disimpan sebagai WebP, tapi tak semua marketplace terima. */
    private static function jpg(string $path): string
    {
        $img = @imagecreatefromstring((string) Storage::disk('local')->get('photos/'.$path)) ?: throw new MarketError(__('This photo cannot be read. Try another one.'));
        $out = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopy($out, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
        // Lazada hadkan 1 MB.
        foreach ([85, 70, 50] as $q) {
            ob_start();
            imagejpeg($out, null, $q);
            $file = ob_get_clean();
            if (strlen($file) < 1_000_000) {
                break;
            }
        }

        return $file;
    }

    /** Chat dengan pembeli order ni, dicari dulu sebelum ditanya kepada marketplace. */
    public static function open(Order $o): Chat
    {
        if (! $o->market_shop_id) {
            $l = WhatsAppLink::first();
            $l?->works() && $o->canCall() || throw new MarketError(__('This order has no phone number to message.'));
            $c = Chat::firstOrCreate(['wa' => $l->phone_id, 'phone' => $o->phone], ['name' => $o->name]);
            $c->update(['order_id' => $o->id]);

            return $c;
        }
        $s = $o->shop;
        $s?->works() || throw new MarketError(__('This shop is no longer connected.'));
        $c = ($o->ext_buyer ? Chat::where('market_shop_id', $s->id)->where('buyer', $o->ext_buyer)->first() : null)
            ?? Chat::where('market_shop_id', $s->id)->where(fn ($q) => $q->where('order_id', $o->id)->orWhereHas('messages', fn ($m) => $m->where('kind', 'order')->where('ref', $o->ext)))->first();
        if (! $c) {
            $r = $s->api()->openChat($o);
            $c = $r['ext'] ? Chat::where('market_shop_id', $s->id)->where('ext', $r['ext'])->first() : null;
            $c ??= Chat::create(['market_shop_id' => $s->id, 'ext' => $r['ext'], 'buyer' => $r['buyer'], 'name' => $o->name]);
        }
        $c->order_id ?? $c->update(['order_id' => $o->id]);

        return $c;
    }

    /** Mesej yang terhenti separuh jalan, contohnya bila server dimatikan. */
    public static function tidy(): void
    {
        foreach (ChatMessage::withoutGlobalScope('team')->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(5))->limit(100)->get() as $m) {
            app(Tenant::class)->id = $m->team_id;
            $m->update(['status' => 'failed', 'error' => __('This message was interrupted. Send it again.')]);
            self::settle($m->chat);
        }
        app(Tenant::class)->id = null;
    }

    /** Alamat gambar dari marketplace. Kedai contoh guna gambar dalam server ni. */
    private static function link(mixed $u, MarketShop $s): ?string
    {
        return is_string($u) && strlen($u) <= 4000 && (str_starts_with($u, 'https://') || ($s->demo && str_starts_with($u, '/img/'))) && ! preg_match('/["\'<>()\s\\\\]/', $u) ? $u : null;
    }
}
