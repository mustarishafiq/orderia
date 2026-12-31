<?php

namespace App\Support\Market;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\MarketShop;
use App\Models\Order;
use Illuminate\Support\Str;

/** Chat contoh untuk kedai contoh, dijawab dalam bentuk marketplace masing-masing. Pembeli contoh balas selepas staf jawab. */
final class ChatDemo
{
    private const PHOTO = '/img/contoh-parcel.webp';

    /** Nama, dan mesej: minit lepas, siapa (b pembeli, s kedai), jenis, isi. */
    private const TALK = [
        'shopee' => [
            ['nurul.izzati88', [[34, 'b', 'order', ''], [33, 'b', 'text', 'Salam, order ni bila nak pos ya?'], [31, 'b', 'text', 'Nak pakai untuk kenduri hari Sabtu ni']]],
            ['tanweiling', [[128, 'b', 'text', 'Hi, sambal ni pedas tak? Anak saya umur 8 tahun'], [120, 's', 'text', 'Hai! Pedas sederhana sahaja. Untuk anak kecil, kami cadangkan yang original.'], [9, 'b', 'text', 'Ok noted. Kalau beli 10 balang ada diskaun?']]],
            ['faizrosli_', [[655, 'b', 'image', self::PHOTO], [654, 'b', 'text', 'Kotak sampai kemek. Satu balang bocor, macam mana ni?']]],
            ['kavitha.m', [[1510, 'b', 'text', 'Boleh tukar alamat? Saya tersalah letak rumah lama'], [1502, 's', 'text', 'Boleh. Bagi alamat penuh dan nombor telefon ya.'], [1490, 'b', 'text', 'Dah ok, terima kasih banyak!'], [1488, 's', 'text', 'Sama-sama. Parcel keluar petang ni.']]],
            ['azman_kb', [[2950, 'b', 'text', 'Barang dah sampai. Sedap, nanti repeat order'], [2940, 's', 'text', 'Alhamdulillah, terima kasih! Jangan lupa bagi bintang ya.']]],
        ],
        'tiktok' => [
            ['Aishah Hamdan', [[17, 'b', 'text', 'Kak, yang dalam live tadi ada lagi tak?'], [16, 'b', 'text', 'Combo raya tu']]],
            ['weijian_', [[214, 'b', 'order', ''], [213, 'b', 'text', 'Tracking belum gerak dari semalam'], [205, 's', 'text', 'Kami dah serah pada courier petang semalam. Biasanya bergerak dalam 24 jam ya.']]],
            ['Puspa Dewi', [[320, 'b', 'text', 'Boleh campur dua perisa dalam satu set?']]],
            ['ikmal.trg', [[4300, 'b', 'text', 'Ada COD?'], [4290, 's', 'text', 'Ada! Pilih bayar masa terima di checkout.']]],
        ],
        'lazada' => [
            ['Lim S.', [[52, 'b', 'text', 'Expiry date for this one until when?']]],
            ['Rosnah A.', [[430, 'b', 'order', ''], [429, 'b', 'text', 'Nak invois syarikat boleh?'], [401, 's', 'text', 'Boleh. Bagi nama syarikat, nombor SSM dan TIN ya.'], [398, 'b', 'text', 'Ok nanti saya bagi']]],
            ['Hafiz Z.', [[3120, 'b', 'text', 'Terima kasih, packing kemas'], [3100, 's', 'text', 'Terima kasih sudi beli dengan kami!']]],
        ],
    ];

    private const ANSWER = ['Ok, terima kasih!', 'Baik, noted ya.'];

    /** @return array<int,array{id:string,buyer:string,name:string,notes:list<array>}> yang terbaru dulu */
    private static function all(MarketShop $s): array
    {
        // Setiap chat contoh milik pembeli satu order contoh, supaya ordernya nampak di sebelah chat.
        $orders = Order::where('market_shop_id', $s->id)->where('created_at', '<=', $s->created_at->copy()->addDay())->orderBy('id')->limit(5)->pluck('ext')->all();
        $chats = [];
        foreach (self::TALK[$s->market] ?? [] as $i => [$name, $talk]) {
            $sn = $orders[$i] ?? null;
            $who = (string) crc32($sn ?? "$name-$s->id");
            $chats[$who] = ['id' => self::id($who), 'buyer' => $who, 'name' => $name, 'notes' => array_values(array_filter(array_map(fn ($m, $k) => $m[2] === 'order' && ! $sn ? null
                : ['id' => "$who-$k", 'buyer' => $m[1] === 'b', 'kind' => $m[2], 'what' => $m[2] === 'order' ? $sn : $m[3], 'at' => $s->created_at->timestamp - $m[0] * 60], $talk, array_keys($talk))))];
        }
        foreach (Chat::where('market_shop_id', $s->id)->whereNotNull('ext')->get() as $c) {
            $who = substr($c->ext, 5);
            $chats[$who] ??= ['id' => $c->ext, 'buyer' => $who, 'name' => $c->name, 'notes' => []];
            // Dua balasan sahaja, supaya chat contoh tak berpanjangan.
            foreach (ChatMessage::where('chat_id', $c->id)->whereNotNull('user_id')->where('from', 'shop')->where('status', 'sent')->orderBy('id')->get() as $k => $m) {
                $chats[$who]['notes'][] = ['id' => (string) $m->ext, 'buyer' => false, 'kind' => $m->kind, 'what' => (string) ($m->text ?? $m->url ?? $m->ref), 'at' => $m->sent_at->timestamp];
                isset(self::ANSWER[$k]) && $m->sent_at->lt(now()->subSeconds(12)) && $chats[$who]['notes'][] = ['id' => "$who-r$k", 'buyer' => true, 'kind' => 'text', 'what' => self::ANSWER[$k], 'at' => $m->sent_at->timestamp + 12];
            }
            usort($chats[$who]['notes'], fn ($a, $b) => $b['at'] <=> $a['at']);
        }
        foreach ($chats as &$c) {
            usort($c['notes'], fn ($a, $b) => $b['at'] <=> $a['at']);
        }
        unset($c);
        $chats = array_values(array_filter($chats, fn ($c) => $c['notes']));
        usort($chats, fn ($a, $b) => $b['notes'][0]['at'] <=> $a['notes'][0]['at']);

        return $chats;
    }

    private static function id(string $who): string
    {
        return "demo-$who";
    }

    private static function one(MarketShop $s, string $id): array
    {
        return collect(self::all($s))->firstWhere('id', $id)['notes'] ?? [];
    }

    private static function fresh(): string
    {
        return 'demo'.Str::lower(Str::random(16));
    }

    public static function shopee(string $path, array $d, MarketShop $s): array
    {
        return ['response' => match ($path) {
            'sellerchat/get_conversation_list' => ['page_result' => ['more' => false], 'conversations' => array_map(fn ($c) => ['conversation_id' => $c['id'], 'to_id' => $c['buyer'], 'to_name' => $c['name'], 'unread_count' => $c['notes'][0]['buyer'] ? 1 : 0,
                'latest_message_id' => $c['notes'][0]['id'], 'last_message_timestamp' => $c['notes'][0]['at'] * 1_000_000_000], self::all($s))],
            'sellerchat/get_message' => ['messages' => array_map(fn ($m) => ['message_id' => $m['id'], 'message_type' => $m['kind'], 'from_id' => $m['buyer'] ? substr($d['conversation_id'], 5) : 'kedai', 'created_timestamp' => $m['at'],
                'content' => [['text' => 'text', 'image' => 'url', 'order' => 'order_sn'][$m['kind']] => $m['what']]], self::one($s, $d['conversation_id']))],
            'sellerchat/upload_image' => ['url' => self::PHOTO],
            default => ['message_id' => self::fresh(), 'conversation_id' => self::id((string) $d['to_id'])],
        }];
    }

    public static function tiktok(string $path, array $d, MarketShop $s): array
    {
        return match (true) {
            isset($d['b']['buyer_user_id']) => ['conversation_id' => self::id($d['b']['buyer_user_id'])],
            isset($d['b']) => ['message_id' => self::fresh()],
            isset($d['_file']) => ['url' => self::PHOTO, 'width' => 900, 'height' => 675],
            isset($d['id']) => ['messages' => array_map(fn ($m) => ['id' => $m['id'], 'type' => ['text' => 'TEXT', 'image' => 'IMAGE', 'order' => 'ORDER_CARD'][$m['kind']], 'is_visible' => true, 'create_time' => $m['at'], 'sender' => ['role' => $m['buyer'] ? 'BUYER' : 'CUSTOMER_SERVICE'],
                'content' => json_encode([['text' => 'content', 'image' => 'url', 'order' => 'order_id'][$m['kind']] => $m['what']])], self::one($s, $d['id']))],
            default => ['conversations' => array_map(fn ($c) => ['id' => $c['id'], 'can_send_message' => true, 'unread_count' => $c['notes'][0]['buyer'] ? 1 : 0, 'participants' => [['role' => 'BUYER', 'user_id' => $c['buyer'], 'nickname' => $c['name']]],
                'latest_message' => ['id' => $c['notes'][0]['id'], 'create_time' => $c['notes'][0]['at']]], self::all($s))],
        };
    }

    public static function lazada(string $path, array $d, MarketShop $s): array
    {
        return ['success' => true, 'err_code' => '0'] + match ($path) {
            'im/session/list' => ['data' => ['has_more' => false, 'session_list' => array_map(fn ($c) => ['session_id' => $c['id'], 'buyer_id' => $c['buyer'], 'title' => $c['name'], 'unread_count' => $c['notes'][0]['buyer'] ? 1 : 0, 'last_message_id' => $c['notes'][0]['id'], 'last_message_time' => $c['notes'][0]['at'] * 1000], self::all($s))]],
            'im/message/list' => ['data' => ['has_more' => false, 'message_list' => array_map(fn ($m) => ['message_id' => $m['id'], 'type' => 1, 'from_account_type' => $m['buyer'] ? 1 : 2, 'template_id' => ['text' => 1, 'image' => 3, 'order' => 10007][$m['kind']], 'send_time' => $m['at'] * 1000,
                'content' => json_encode([['text' => 'txt', 'image' => 'imgUrl', 'order' => 'orderId'][$m['kind']] => $m['what']])], self::one($s, $d['session_id']))]],
            'im/session/open' => ['data' => ['session_id' => self::id((string) crc32($d['order_id']))]],
            'image/upload' => ['data' => ['image' => ['url' => self::PHOTO]]],
            default => ['data' => ['message_id' => self::fresh()]],
        };
    }
}
