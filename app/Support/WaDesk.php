<?php

namespace App\Support;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Order;
use App\Models\Team;
use App\Models\User;
use App\Models\WhatsAppLink;
use App\Support\Message\BuyerText;
use App\Support\Message\WaChat;
use App\Support\Message\WhatsApp;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Balasan WhatsApp pembeli dalam inbox chat.
 *
 * Meta hanya hantar mesej melalui webhook dan tak simpan sejarah, jadi salinan di sini ialah satu-satunya.
 * Pembeli dikenali melalui id Meta (BSUID), sebab nombor telefon pembeli yang guna username tak dihantar.
 */
class WaDesk
{
    /** Cubaan mengambil gambar atau fail pembeli. */
    private const TRIES = 6;

    private const KINDS = ['image' => 'image', 'sticker' => 'sticker', 'video' => 'video', 'audio' => 'audio', 'document' => 'file'];

    /** Berita daripada Meta untuk satu nombor. @return list<int> mesej yang failnya perlu diambil */
    public static function news(WhatsAppLink $l, array $v): array
    {
        $who = collect($v['contacts'] ?? [])->filter(fn ($x) => is_array($x));
        $out = [];
        $bad = null;
        foreach (['messages' => true, 'message_echoes' => false] as $k => $buyer) {
            foreach (array_filter((array) ($v[$k] ?? []), 'is_array') as $m) {
                $id = self::id($m[$buyer ? 'from_user_id' : 'to_user_id'] ?? null);
                $phone = self::phone($m[$buyer ? 'from' : 'to'] ?? null);
                $c = $who->first(fn ($x) => ($id && ($x['user_id'] ?? null) === $id) || ($phone && self::phone($x['wa_id'] ?? null) === $phone));
                try {
                    $x = self::take($l, $m, $id, $phone, $c ?? [], $buyer);
                    $x?->media && $out[] = $x->id;
                } catch (\Throwable $e) {
                    // Satu mesej bermasalah tak patut buang yang lain.
                    $bad = $e;
                }
            }
        }
        // Meta hantar semula bila jawapannya ralat. Yang dah disimpan tak jadi dua.
        $bad && throw $bad;

        return $out;
    }

    private static function take(WhatsAppLink $l, array $m, ?string $id, ?string $phone, array $who, bool $buyer): ?ChatMessage
    {
        $type = (string) ($m['type'] ?? '');
        $ext = is_string($m['id'] ?? null) ? $m['id'] : '';
        if ($type === 'system') {
            self::moved($l, (array) ($m['system'] ?? []), $phone);

            return null;
        }
        // Reaksi emoji tak perlu dijawab, dan perbualan kumpulan bukan milik seorang pembeli.
        if ($ext === '' || strlen($ext) > 255 || (! $id && ! $phone) || isset($m['group_id']) || in_array($type, ['reaction', 'request_welcome', ''], true)) {
            return null;
        }
        $p = (array) ($who['profile'] ?? []);
        $c = self::chat($l, $id, $phone, MarketDesk::text($p['name'] ?? null, 100) ?: (is_string($p['username'] ?? null) ? '@'.Str::limit($p['username'], 80, '') : null));

        return ChatDesk::on($c, function () use ($c, $m, $type, $ext, $buyer) {
            if (in_array($type, ['edit', 'revoke'], true)) {
                self::change($c, $type, (array) ($m[$type] ?? []), $buyer);
                ChatDesk::settle($c);

                return null;
            }
            if (ChatMessage::where('chat_id', $c->id)->where('ext', $ext)->exists()) {
                return null;
            }
            $at = Carbon::createFromTimestamp(min((int) ($m['timestamp'] ?? 0) ?: time(), time()), config('app.timezone'));
            $x = ChatMessage::create(['chat_id' => $c->id, 'ext' => $ext, 'from' => $buyer ? 'buyer' : 'shop', 'sent_at' => $at] + self::body($c, $m, $type));
            if ($buyer && BuyerDesk::replied(['from' => $c->phone] + $m)) {
                // BERHENTI dan MULA dah dibuat sendiri, jadi tiada apa nak dijawab.
                $c->done_at = $c->done_at?->gt($at) ? $c->done_at : $at;
            }
            ChatDesk::settle($c);

            return $x;
        });
    }

    /** Chat pembeli ni. Id Meta dicari dulu, kemudian nombornya. */
    private static function chat(WhatsAppLink $l, ?string $id, ?string $phone, ?string $name): Chat
    {
        $of = fn () => Chat::where('wa', $l->phone_id);
        $a = $id ? $of()->where('ext', $id)->first() : null;
        $b = $phone ? $of()->where('phone', $phone)->first() : null;
        if ($a && $b && $a->isNot($b)) {
            $b->ext ? self::free($b) : self::merge($b, $a);
            $b = null;
        } elseif (! $a && $b && $id && $b->ext && $b->ext !== $id) {
            // Nombor sama tapi id lain bermaksud nombor tu dah bertukar tangan.
            self::free($b);
            $b = null;
        }
        $c = $a ?? $b ?? new Chat(['wa' => $l->phone_id]);
        $id && $c->ext = $id;
        $phone && $c->phone = $phone;
        $name && $c->name = $name;
        $c->name ??= Customer::where('phone', (string) $phone)->value('name') ?? ($phone ? nomborTelefon($phone) : __('WhatsApp buyer'));
        try {
            $c->save();
        } catch (UniqueConstraintViolationException $e) {
            // Dua mesej pertama pembeli tiba serentak.
            $c = ($id ? $of()->where('ext', $id)->first() : null) ?? ($phone ? $of()->where('phone', $phone)->first() : null) ?? throw $e;
        }

        return $c;
    }

    private static function free(Chat $c): void
    {
        $c->update(['phone' => null]);
    }

    /** Pembeli yang sama dikenali dengan dua cara, sebab nombornya baru dikongsi. */
    private static function merge(Chat $from, Chat $to): void
    {
        ChatMessage::where('chat_id', $from->id)->update(['chat_id' => $to->id]);
        $to->update(['order_id' => $to->order_id ?? $from->order_id, 'user_id' => $to->user_id ?? $from->user_id]);
        $from->delete();
    }

    /** @return array<string,mixed> isi satu mesej dalam bentuk inbox */
    private static function body(Chat $c, array $m, string $type): array
    {
        $d = (array) ($m[$type] ?? []);
        $say = fn (mixed $t) => is_scalar($t) && trim((string) $t) !== '' ? Str::limit(trim((string) $t), 5000) : null;
        if (isset(self::KINDS[$type])) {
            $id = is_scalar($d['id'] ?? null) && preg_match('/^[A-Za-z0-9_-]{1,120}$/', (string) $d['id']) ? (string) $d['id'] : null;

            return ['kind' => self::KINDS[$type], 'text' => $say($d['caption'] ?? null), 'title' => MarketDesk::text($d['filename'] ?? null, 180), 'media' => $id, 'mime' => null];
        }
        if ($type === 'location') {
            $lat = (float) ($d['latitude'] ?? 0);
            $lng = (float) ($d['longitude'] ?? 0);

            return ['kind' => 'place', 'title' => MarketDesk::text($d['name'] ?? null, 180), 'text' => $say($d['address'] ?? null), 'url' => 'https://www.google.com/maps?q='.round($lat, 6).','.round($lng, 6)];
        }
        if ($type === 'contacts') {
            $rows = [];
            foreach (array_filter($d, 'is_array') as $x) {
                $n = self::phone($x['phones'][0]['wa_id'] ?? $x['phones'][0]['phone'] ?? null);
                // Pembeli tekan butang kongsi nombor. Kenalan orang lain yang dikongsi biasa tak dikira nombornya.
                if (($x['origin'] ?? '') === 'contact_request' && $n && ! $c->phone) {
                    self::know($c, $n);
                }
                $rows[] = trim((is_scalar($x['name']['formatted_name'] ?? null) ? $x['name']['formatted_name'].' ' : '').($n ? nomborTelefon($n) : ''));
            }

            return ['kind' => 'text', 'text' => $say(implode("\n", array_filter($rows)))];
        }
        if ($type === 'order') {
            $rows = array_map(fn ($i) => (int) ($i['quantity'] ?? 1).' x '.(is_scalar($i['product_retailer_id'] ?? null) ? $i['product_retailer_id'] : '-'), array_filter((array) ($d['product_items'] ?? []), 'is_array'));

            return ['kind' => 'text', 'text' => $say(implode("\n", [...$rows, ...array_filter([$say($d['text'] ?? null)])]))];
        }
        $t = $say(match ($type) {
            'text' => $d['body'] ?? null, 'button' => $d['text'] ?? null,
            'interactive' => $d['button_reply']['title'] ?? $d['list_reply']['title'] ?? $d['nfm_reply']['body'] ?? $d['product']['title'] ?? null,
            default => null,
        });

        // Yang tak dikenali tetap disimpan, supaya staf tahu pembeli ada hantar sesuatu.
        return ['kind' => $t === null ? 'other' : 'text', 'text' => $t];
    }

    private static function know(Chat $c, string $phone): void
    {
        $old = Chat::where('wa', $c->wa)->where('phone', $phone)->whereKeyNot($c->id)->first();
        if ($old) {
            $old->ext ? self::free($old) : self::merge($old, $c);
        }
        $c->update(['phone' => $phone]);
    }

    /** Pembeli ubah atau padam mesej yang dah dihantar. */
    private static function change(Chat $c, string $type, array $d, bool $buyer): void
    {
        $old = ChatMessage::where('chat_id', $c->id)->where('from', $buyer ? 'buyer' : 'shop')->where('ext', (string) ($d['original_message_id'] ?? '-'))->first();
        if (! $old || $old->kind === 'gone') {
            return;
        }
        if ($type === 'revoke') {
            self::drop($old);
            $old->update(['kind' => 'gone', 'text' => null, 'url' => null, 'ref' => null, 'title' => null, 'media' => null]);

            return;
        }
        $m = (array) ($d['message'] ?? []);
        $t = (string) ($m['type'] ?? '');
        $new = self::body($c, $m, $t);
        // Untuk gambar dan fail, hanya kapsyennya boleh diubah.
        isset(self::KINDS[$t]) ? $old->update(['text' => $new['text']]) : ($new['kind'] === 'text' && $old->update(['text' => $new['text']]));
    }

    /** Pembeli tukar nombor telefon. Meta beri id baru, jadi chat lamanya disambung. */
    private static function moved(WhatsAppLink $l, array $d, ?string $from): void
    {
        $was = self::id($d['previous_user_id'] ?? null);
        $id = self::id($d['user_id'] ?? null);
        $phone = self::phone($d['wa_id'] ?? null);
        $of = fn () => Chat::where('wa', $l->phone_id);
        $c = ($was ? $of()->where('ext', $was)->first() : null) ?? ($from ? $of()->where('phone', $from)->first() : null);
        if (! $c || (! $id && ! $phone) || ($id && $of()->where('ext', $id)->whereKeyNot($c->id)->exists())) {
            return;
        }
        $phone && ($x = $of()->where('phone', $phone)->whereKeyNot($c->id)->first()) && self::free($x);
        $c->update(['ext' => $id ?? $c->ext, 'phone' => $phone]);
        ChatMessage::create(['chat_id' => $c->id, 'from' => 'system', 'kind' => 'text', 'text' => $phone ? __('This buyer changed their number to :n.', ['n' => nomborTelefon($phone)]) : __('This buyer changed their phone number.'), 'sent_at' => now()]);
    }

    /** Berita status untuk mesej yang dihantar dari inbox. */
    public static function status(array $s): void
    {
        $id = (string) ($s['id'] ?? '');
        $m = $id === '' ? null : ChatMessage::where('ext', $id)->whereIn('from', ['shop', 'auto'])->first();
        // Meta mungkin terima mesej walaupun jawapannya tak sempat sampai ke sini.
        if (! $m && preg_match('/^ch-(\d+)$/', (string) ($s['biz_opaque_callback_data'] ?? ''), $x)) {
            $m = ChatMessage::whereIn('from', ['shop', 'auto'])->whereNull('ext')->find((int) $x[1]);
        }
        if (! $m || ! $m->chat->byWa()) {
            return;
        }
        $st = (string) ($s['status'] ?? '');
        if ($st === 'failed') {
            if ($m->step < 2) {
                $e = (array) ($s['errors'][0] ?? []);
                $m->update(['status' => 'failed', 'ext' => $m->ext ?? $id, 'error' => WhatsApp::why((int) ($e['code'] ?? 0), $e['title'] ?? null)]);
                ChatDesk::settle($m->chat);
            }
        } elseif ($step = ['sent' => 1, 'delivered' => 2, 'read' => 3][$st] ?? 0) {
            $was = $m->status;
            if ($was === 'failed' && $m->ext && $step === 1) {
                // Berita lama yang tiba selepas berita gagal.
                return;
            }
            $m->update(['ext' => $m->ext ?? $id, 'status' => 'sent', 'error' => null, 'step' => max($m->step, $step)]);
            $was === 'failed' && ChatDesk::settle($m->chat);
        }
    }

    /** Ambil gambar dan fail yang tertunggak. */
    public static function files(WhatsAppLink $l, ?array $only = null, int $seconds = 40): void
    {
        if (! $l->works() || $l->demo) {
            return;
        }
        $end = microtime(true) + $seconds;
        $api = new WaChat($l);
        $rows = ChatMessage::whereNotNull('media')->where('tries', '<', self::TRIES)->when($only !== null, fn ($q) => $q->whereIn('id', $only))->whereHas('chat', fn ($q) => $q->where('wa', $l->phone_id))->orderBy('tries')->orderBy('id')->limit(100)->get();
        foreach ($rows as $m) {
            // Semakin banyak kali gagal, semakin lama ditunggu.
            if (microtime(true) > $end || ($m->tries && $m->updated_at->gt(now()->subMinutes($m->tries ** 2)))
                || ! ChatMessage::whereKey($m->id)->whereNotNull('media')->where('tries', $m->tries)->update(['tries' => $m->tries + 1, 'updated_at' => now()])) {
                continue;
            }
            try {
                $api->fetch($m->refresh());
            } catch (\Throwable $e) {
                $m->update(['error' => Str::limit($e->getMessage(), 290)]);
                $e instanceof Market\MarketError || report($e);
                if (! $l->refresh()->works()) {
                    return;
                }

                continue;
            }
            $m->error && $m->update(['error' => null]);
        }
    }

    public static function drop(ChatMessage $m): void
    {
        if ($m->ref) {
            str_starts_with($m->ref, 'chats/') ? Storage::disk('local')->delete($m->ref) : (in_array($m->kind, ['image', 'sticker'], true) && Photos::drop($m->ref));
        }
    }

    /** Berita order yang dihantar sendiri kepada nombor ni, supaya staf nampak apa yang pembeli balas. @return list<ChatMessage> */
    public static function told(Chat $c, Carbon $from): array
    {
        return ! $c->phone ? [] : Message::where('channel', 'wa')->where('to', $c->phone)->whereIn('status', ['sent', 'delivered', 'read'])->where('created_at', '>=', $from)->latest('id')->limit(40)->get()
            ->map(fn ($m) => new ChatMessage(['from' => 'auto', 'kind' => 'text', 'text' => BuyerText::fill($m->kind, $m->data['lang'], $m->data['v'])[1], 'step' => ['delivered' => 2, 'read' => 3][$m->status] ?? 0, 'sent_at' => $m->created_at]))->all();
    }

    /** Minta pembeli balas dulu, dengan templat yang Meta dah luluskan. */
    public static function nudge(Chat $c, User $by, string $token): ChatMessage
    {
        $t = Team::find($c->team_id);
        $lang = BuyerDesk::prefs($t)['lang'];
        $o = $c->orders(1)->first();
        $about = $o ? __('order #:n', ['n' => $o->number], $lang) : __('your question', [], $lang);

        return ChatDesk::reply($c, $by, 'ask', BuyerText::fill('ask', $lang, ['name' => $c->name, 'shop' => $t->name, 'about' => $about])[1], $token, $about);
    }

    /** Pembeli minta tak dihubungi, jadi hanya jawab bila dia sendiri bertanya. */
    public static function stopped(Chat $c): bool
    {
        return $c->phone && Customer::where('phone', $c->phone)->whereNotNull('wa_stopped_at')->exists();
    }

    /** Butiran order sebagai teks, untuk disemak staf sebelum dihantar. */
    public static function about(Order $o): string
    {
        $t = Team::find($o->team_id);
        $lang = BuyerDesk::prefs($t)['lang'];
        $d = BuyerText::data($o, $t, $lang);
        $w = fn (string $k) => __($k, [], $lang);

        return implode("\n", array_filter(["Order {$d['no']}", ...$o->items->map(fn ($i) => "$i->qty x ".trim("$i->name $i->variant")), $w('Total').': '.$d['total'], $w('Payment').': '.$d['pay'], $d['tracking'] !== '' ? $w('Tracking').": {$d['courier']} {$d['tracking']}" : null]));
    }

    private static function id(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^[A-Za-z]{2}\.[A-Za-z0-9.]{1,150}$/', $v) ? $v : null;
    }

    private static function phone(mixed $v): ?string
    {
        $n = is_scalar($v) ? preg_replace('/\D/', '', (string) $v) : '';

        return preg_match('/^\d{7,20}$/', $n) ? $n : null;
    }
}
