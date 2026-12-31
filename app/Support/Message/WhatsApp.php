<?php

namespace App\Support\Message;

use App\Models\Message;
use App\Models\Team;
use App\Models\WhatsAppLink;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** WhatsApp Cloud API rasmi Meta. Di luar 24 jam perbualan, hanya templat yang diluluskan boleh dihantar. */
class WhatsApp
{
    public const POOL = 10;

    /** Had kadar atau gangguan sementara di pihak Meta. */
    private const RETRY = [1, 2, 4, 80007, 130429, 131000, 131016, 131056, 133004];

    private const DEAD = [10, 190, 200];

    public static function demo(): bool
    {
        return config('services.whatsapp.demo') && ! app()->isProduction();
    }

    /** Semak nombor dan token sebelum disimpan. @return array{number:?string,name:?string} */
    public static function check(string $phone, string $account, string $token, string $secret): array
    {
        $r = self::call($token, 'get', $phone, ['fields' => 'display_phone_number,verified_name',
            // Meta tolak kalau app secret bukan milik aplikasi yang sama dengan token.
            'appsecret_proof' => hash_hmac('sha256', $token, $secret)]);
        self::call($token, 'get', "$account/message_templates", ['fields' => 'name', 'limit' => 1]);
        // Supaya Meta hantar berita mesej kepada aplikasi pemilik token ni.
        self::call($token, 'post', "$account/subscribed_apps");

        return ['number' => Str::limit((string) ($r['display_phone_number'] ?? ''), 36, '') ?: null, 'name' => Str::limit((string) ($r['verified_name'] ?? ''), 110, '') ?: null];
    }

    /** Baca status kelulusan. $send: hantar juga templat yang belum ada. */
    public static function templates(WhatsAppLink $l, string $lang, bool $send = false): void
    {
        if ($l->demo) {
            return;
        }
        $have = [];
        try {
            $rows = self::call($l->token, 'get', "$l->account_id/message_templates", ['fields' => 'name,language,status', 'limit' => 200, 'name' => 'orderia_'])['data'] ?? [];
            foreach (BuyerText::ALL as $k) {
                foreach ($rows as $r) {
                    ($r['name'] ?? '') === BuyerText::template($k) && $have["$k.{$r['language']}"] = $r['status'] ?? 'PENDING';
                }
                if ($send && ! isset($have["$k.$lang"])) {
                    $have["$k.$lang"] = self::call($l->token, 'post', "$l->account_id/message_templates", ['name' => BuyerText::template($k), 'language' => $lang, 'category' => 'UTILITY',
                        'components' => [['type' => 'BODY', 'text' => BuyerText::body($k, $lang), 'example' => ['body_text' => [BuyerText::values($k, $lang, BuyerText::sample(Team::find($l->team_id), $lang, $k))]]]]])['status'] ?? 'PENDING';
                }
            }
        } catch (SendFailed $e) {
            // Yang sempat dihantar tetap disimpan, supaya tak dihantar dua kali.
            $l->update(['templates' => $have + ($l->templates ?? [])] + ($e->dead ? ['broken_at' => now()] : []));
            throw $e;
        }
        $l->update(['templates' => $have, 'checked_at' => now()]);
    }

    /** @param Collection<int,Message> $rows paling banyak POOL @return array<int,string|SendFailed> id mesej => rujukan Meta */
    public static function send(WhatsAppLink $l, Collection $rows): array
    {
        $got = Http::pool(fn (Pool $p) => $rows->map(fn ($m) => self::http($p->as("m$m->id"), $l->token)->post(self::url("$l->phone_id/messages"), [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $m->to, 'type' => 'template',
            'template' => self::filled($m->kind, $m->data['lang'], $m->data['v']),
            'biz_opaque_callback_data' => "or-$m->id",
        ]))->all());

        return $rows->mapWithKeys(function ($m) use ($got) {
            $r = $got["m$m->id"] ?? null;

            return [$m->id => $r instanceof Response ? ($r->successful() && $r->json('messages.0.id') ? (string) $r->json('messages.0.id') : self::problem($r)) : self::cut($r)];
        })->all();
    }

    public static function filled(string $kind, string $lang, array $v): array
    {
        return ['name' => BuyerText::template($kind), 'language' => ['code' => $lang], 'components' => [['type' => 'body', 'parameters' => array_map(fn ($x) => ['type' => 'text', 'text' => $x], BuyerText::values($kind, $lang, $v))]]];
    }

    /** Hantar satu mesej, atau tandakan dah dibaca. @return string rujukan Meta */
    public static function post(WhatsAppLink $l, array $d): string
    {
        $r = self::call($l->token, 'post', "$l->phone_id/messages", ['messaging_product' => 'whatsapp'] + $d);

        return (string) ($r['messages'][0]['id'] ?? '');
    }

    /** @return string id fail di Meta */
    public static function upload(WhatsAppLink $l, string $jpg): string
    {
        try {
            $r = Http::withToken($l->token)->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(40)
                ->attach('file', $jpg, 'gambar.jpg', ['Content-Type' => 'image/jpeg'])->post(self::url("$l->phone_id/media"), ['messaging_product' => 'whatsapp', 'type' => 'image/jpeg']);
        } catch (ConnectionException) {
            // Gambar sahaja yang tak naik. Mesejnya belum dihantar langsung.
            throw new SendFailed(__('Could not reach Meta.'), true);
        }
        if ($r->failed() || ! is_string($r->json('id'))) {
            throw self::problem($r);
        }

        return $r->json('id');
    }

    /** Alamat fail hanya hidup 5 minit, jadi ia ditanya setiap kali. */
    public static function download(WhatsAppLink $l, string $id, string $to, int $mb): void
    {
        $r = self::call($l->token, 'get', $id, ['phone_number_id' => $l->phone_id]);
        $url = (string) ($r['url'] ?? '');
        // Token ikut dihantar, jadi hanya kepada pelayan Meta.
        if (! preg_match('#^https://([a-z0-9-]+\.)*(fbsbx\.com|facebook\.com|fbcdn\.net|whatsapp\.net)/#', $url)) {
            throw new SendFailed(__('Meta gave no address for this file.'));
        }
        $big = new SendFailed(__('This file is larger than :n MB. Ask the buyer to send it by email.', ['n' => $mb]));
        if ((int) ($r['file_size'] ?? 0) > $mb * 1048576) {
            throw $big;
        }
        try {
            $f = Http::withToken($l->token)->withoutRedirecting()->connectTimeout(5)->timeout(60)->sink($to)
                ->withOptions(['progress' => fn ($all, $now) => $now > $mb * 1048576 ? throw $big : null])->get($url);
        } catch (ConnectionException) {
            throw new SendFailed(__('Could not reach Meta.'), true);
        }
        clearstatcache(true, $to);
        // Jawapan palsu dalam ujian tak menulis ke fail.
        filesize($to) || file_put_contents($to, $f->body());
        if (! $f->ok() || ! filesize($to)) {
            throw new SendFailed(__('Meta did not give this file. (:n)', ['n' => $f->status()]), true);
        }
    }

    private static function call(string $token, string $method, string $path, array $d = []): array
    {
        try {
            $r = self::http(Http::acceptJson(), $token)->$method(self::url($path), $d);
        } catch (ConnectionException $e) {
            throw self::cut($e);
        }
        if ($r->failed() || ! is_array($r->json())) {
            throw self::problem($r);
        }

        return $r->json();
    }

    private static function http(mixed $http, string $token): mixed
    {
        return $http->withToken($token)->acceptJson()->asJson()->withoutRedirecting()->connectTimeout(5)->timeout(15);
    }

    private static function url(string $path): string
    {
        return 'https://graph.facebook.com/'.config('services.whatsapp.version')."/$path";
    }

    private static function cut(mixed $e): SendFailed
    {
        // cURL 6 dan 7: tak sempat sambung langsung. Selain tu mesej mungkin dah diterima, jadi jangan hantar dua kali.
        $never = $e instanceof \Throwable && preg_match('/cURL error [67]:/', $e->getMessage());

        return new SendFailed($never ? __('Could not reach Meta.') : __('The connection dropped, so it is not clear whether the message arrived.'), (bool) $never);
    }

    private static function problem(Response $r): SendFailed
    {
        $code = (int) $r->json('error.code');

        return new SendFailed(self::why($code, $r->json('error.error_user_msg') ?? $r->json('error.message')), in_array($code, self::RETRY, true) || $r->status() === 429 || ($code === 0 && $r->serverError()), in_array($code, self::DEAD, true));
    }

    public static function why(int $code, mixed $say = null): string
    {
        $t = match ($code) {
            10, 200 => __('The token is not allowed to use this WhatsApp account.'),
            190 => __('The WhatsApp token has expired or is wrong.'),
            368, 131031 => __('Meta has blocked this WhatsApp account.'),
            131047 => __('WhatsApp only allows answers within 24 hours after the buyer writes.'),
            131026 => __('This number cannot receive the message. It may not have WhatsApp.'),
            131030 => __('This number is not in the Meta test list yet.'),
            131042 => __('There is a payment problem on the Meta account.'),
            131049 => __('Meta held this message back so the buyer does not get too many.'),
            131050 => __('The buyer has stopped receiving messages.'),
            132001 => __('Meta has not approved this message yet.'),
            132015, 132016 => __('Meta has paused this message.'),
            133010 => __('This WhatsApp number is not registered yet.'),
            default => __('Meta refused: :why', ['why' => is_string($say) && $say !== '' ? $say : '-']),
        };

        return Str::limit($t.($code ? " ($code)" : ''), 280);
    }
}
