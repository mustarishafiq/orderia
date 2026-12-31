<?php

namespace App\Support;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Order;
use App\Models\WhatsAppLink;
use Illuminate\Support\Facades\Storage;

/** Pembeli contoh untuk mod cuba WhatsApp. Mesejnya masuk melalui jalan yang sama dengan berita Meta. */
final class WaDemo
{
    private const PHOTO = '/img/contoh-parcel.webp';

    /** Nama, dan mesej: minit lepas, siapa (b pembeli, s kedai), jenis, isi. Yang pertama hingga ketiga milik pembeli order sebenar. */
    private const TALK = [
        [null, [[23, 'b', 'text', 'Salam, order saya dah gerak ke?'], [22, 'b', 'text', 'Nak makan malam ni kalau sempat sampai']]],
        [null, [[96, 'b', 'document', 'Resit pindahan.pdf'], [95, 'b', 'text', 'Dah bayar ya, ni resitnya']]],
        [null, [[1390, 'b', 'text', 'Alamat saya dekat mana kedai boleh jumpa?'], [1384, 's', 'text', 'Boleh share location ya, nanti kami beritahu courier.'], [1380, 'b', 'location', 'Rumah hujung, pagar hijau']]],
        ['@dapurmaksu', [[41, 'b', 'text', 'Hai, ada harga borong untuk 50 balang?']]],
        ['Farid', [[2990, 'b', 'image', self::PHOTO], [2989, 'b', 'text', 'Kotak dia macam ni masa sampai, tapi isi ok'], [2970, 's', 'text', 'Terima kasih maklumkan. Kami tambah bubble wrap lepas ni.']]],
    ];

    private const ANSWER = ['Baik, terima kasih!', 'Ok noted.'];

    public static function run(WhatsAppLink $l): void
    {
        if (! $l->demo) {
            return;
        }
        Chat::where('wa', $l->phone_id)->exists() || self::start($l);
        foreach (Chat::where('wa', $l->phone_id)->where(fn ($q) => $q->whereNull('ext')->orWhereNotLike('ext', 'lama-%'))->get() as $c) {
            // Dua balasan sahaja, supaya chat contoh tak berpanjangan.
            $mine = ChatMessage::where('chat_id', $c->id)->whereNotNull('user_id')->where('from', 'shop')->where('status', 'sent')->orderBy('id')->limit(count(self::ANSWER))->get();
            foreach ($mine as $k => $m) {
                if ($m->sent_at->gt(now()->subSeconds(12)) || ChatMessage::where('chat_id', $c->id)->where('ext', "wa-$c->id-r$k")->exists()) {
                    continue;
                }
                $m->update(['step' => 3]);
                self::put($l, $c, ['id' => "wa-$c->id-r$k", 'timestamp' => $m->sent_at->timestamp + 12] + ($m->kind === 'phone'
                    ? ['type' => 'contacts', 'contacts' => [['origin' => 'contact_request', 'phones' => [['wa_id' => '60123450099']]]]] : ['type' => 'text', 'text' => ['body' => self::ANSWER[$k]]]));
            }
        }
    }

    private static function put(WhatsAppLink $l, Chat $c, array $m): void
    {
        WaDesk::news($l, ['messages' => [$m + ['from' => $c->phone, 'from_user_id' => $c->ext]], 'contacts' => [['wa_id' => $c->phone, 'user_id' => $c->ext, 'profile' => ['name' => $c->name]]]]);
    }

    private static function start(WhatsAppLink $l): void
    {
        $who = Order::whereNull('market_shop_id')->where('channel', 'whatsapp')->where('phone', '!=', '')->whereIn('status', ['shipped', 'processing', 'new'])->orderByRaw("case status when 'shipped' then 0 when 'new' then 1 else 2 end")->latest('id')->limit(60)->get(['id', 'name', 'phone', 'status'])->unique('phone')->values();
        foreach (self::TALK as $i => [$name, $talk]) {
            $o = $name ? null : ($who[$i * 3] ?? $who[$i] ?? null);
            $id = 'MY.'.(1000000000 + $i * 7919);
            $phone = $o?->phone ?? ($name && $name[0] === '@' ? null : '6012345000'.$i);
            $say = $o?->name ?? $name ?? 'Siti';
            foreach ($talk as $k => [$ago, $by, $type, $what]) {
                $m = ['id' => "wa-$i-$k", 'timestamp' => now()->timestamp - $ago * 60, 'type' => $type, $type => match ($type) {
                    'text' => ['body' => $what], 'location' => ['latitude' => 3.139, 'longitude' => 101.6869, 'name' => $what], 'document' => ['filename' => $what], default => []
                }];
                $b = $by === 'b';
                WaDesk::news($l, [$b ? 'messages' : 'message_echoes' => [$m + [$b ? 'from' : 'to' => $phone, $b ? 'from_user_id' : 'to_user_id' => $id]], 'contacts' => [['wa_id' => $phone, 'user_id' => $id, 'profile' => ['name' => $say]]]]);
                $x = ChatMessage::where('ext', "wa-$i-$k")->latest('id')->first();
                $type === 'image' && $x?->update(['url' => $what]);
                $type === 'document' && $x?->update(self::receipt());
            }
        }
        // Chat yang dah lebih sehari dikira pernah dibaca.
        Chat::where('wa', $l->phone_id)->whereNull('waiting_at')->update(['unread' => 0]);
    }

    /** @return array{ref:string,mime:string} */
    private static function receipt(): array
    {
        $ref = 'chats/'.app(Tenant::class)->id.'/contohresit.pdf';
        $text = 'BT /F1 18 Tf 40 150 Td (Contoh resit pindahan) Tj 0 -30 Td /F1 12 Tf (Fail contoh sahaja, bukan resit sebenar.) Tj ET';
        $parts = ['<</Type/Catalog/Pages 2 0 R>>', '<</Type/Pages/Kids[3 0 R]/Count 1>>', '<</Type/Page/Parent 2 0 R/MediaBox[0 0 360 220]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>', '<</Length '.strlen($text).">>stream\n$text\nendstream", '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>'];
        $pdf = "%PDF-1.4\n";
        $at = '';
        foreach ($parts as $n => $p) {
            $at .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($n + 1)." 0 obj\n$p\nendobj\n";
        }
        Storage::disk('local')->put($ref, $pdf."xref\n0 6\n0000000000 65535 f \n$at"."trailer<</Size 6/Root 1 0 R>>\nstartxref\n".strlen($pdf)."\n%%EOF\n");

        return ['ref' => $ref, 'mime' => 'application/pdf'];
    }
}
