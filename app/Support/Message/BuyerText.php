<?php

namespace App\Support\Message;

use App\Models\Order;
use App\Models\Team;
use Illuminate\Support\Str;

/**
 * Teks mesej kepada pembeli. Teks yang sama dipakai untuk templat WhatsApp dan email.
 * Meta mesti luluskan setiap templat, jadi kalau teks di sini diubah, naikkan VERSION supaya templat baharu dihantar.
 */
class BuyerText
{
    public const KINDS = ['received', 'paid', 'shipped', 'pickup', 'delivered', 'cancelled', 'taxready', 'taxfix'];

    /** Berita e-Invois. Datanya datang dari InvoiceNews, bukan dari order. */
    public const TAX = ['taxready', 'taxfix'];

    /** Semua templat yang Meta perlu luluskan. ask dipakai dalam inbox, bila 24 jam WhatsApp dah tutup. */
    public const ALL = [...self::KINDS, 'ask'];

    public const ICONS = ['received' => 'order', 'paid' => 'bank', 'shipped' => 'lori', 'pickup' => 'kedai', 'delivered' => 'ok', 'cancelled' => 'silang', 'taxready' => 'invois', 'taxfix' => 'ubah'];

    private const VERSION = 1;

    private const TEXT = [
        'ms' => [
            'received' => ['Order {{no}} diterima', "Hai {{name}}, terima kasih kerana membeli di {{shop}}.\n\nOrder: {{no}}\nBarang: {{items}}\nJumlah: {{total}}\nBayaran: {{pay}}\n\nSimpan mesej ini untuk rujukan."],
            'paid' => ['Bayaran order {{no}} diterima', "Hai {{name}}, bayaran {{total}} untuk order {{no}} di {{shop}} dah diterima.\n\nBarang: {{items}}\n\nOrder anda sedang disediakan."],
            'shipped' => ['Order {{no}} dah dihantar', "Hai {{name}}, parcel daripada {{shop}} dah diserahkan kepada courier.\n\nOrder: {{no}}\nCourier: {{courier}}\nNombor tracking: {{tracking}}\nBayaran: {{pay}}\n\nSimpan nombor tracking ini untuk menyemak parcel anda."],
            'pickup' => ['Order {{no}} sedia untuk diambil', "Hai {{name}}, order {{no}} dah siap dan boleh diambil di {{shop}}.\n\nBarang: {{items}}\nAlamat: {{address}}\nBayaran: {{pay}}\n\nTunjukkan mesej ini semasa mengambil barang."],
            'delivered' => ['Order {{no}} dah sampai', "Hai {{name}}, parcel order {{no}} daripada {{shop}} dah sampai.\n\nBarang: {{items}}\n\nTerima kasih kerana membeli dengan kami."],
            'cancelled' => ['Order {{no}} dibatalkan', "Hai {{name}}, order {{no}} di {{shop}} dah dibatalkan.\n\nBarang: {{items}}\nJumlah: {{total}}\n\nKalau anda tak minta order ini dibatalkan, sila hubungi kami."],
            'taxready' => ['e-Invois order {{no}} dah siap', "Hai {{name}}, e-Invois untuk order {{no}} di {{shop}} dah diterima oleh LHDN.\n\nNombor e-Invois: {{invoice}}\nJumlah: {{total}}\nLihat di sini: {{link}}\n\nSimpan mesej ini untuk rekod cukai anda."],
            'taxfix' => ['e-Invois order {{no}} perlu dibetulkan', "Hai {{name}}, permintaan e-Invois untuk order {{no}} di {{shop}} belum berjaya.\n\nSebab: {{reason}}\nBetulkan butiran di sini: {{link}}\n\nSila hantar semula secepat mungkin."],
            'ask' => ['Mesej daripada {{shop}}', "Hai {{name}}, kami dari {{shop}}. Ada perkara tentang {{about}} yang perlu kami sahkan dengan anda.\n\nBalas mesej ini supaya kami boleh sambung di sini."],
            'stop' => 'Balas BERHENTI kalau tak mahu terima mesej order lagi.',
        ],
        'en' => [
            'received' => ['Order {{no}} received', "Hi {{name}}, thank you for buying from {{shop}}.\n\nOrder: {{no}}\nItems: {{items}}\nTotal: {{total}}\nPayment: {{pay}}\n\nKeep this message for your reference."],
            'paid' => ['Payment for order {{no}} received', "Hi {{name}}, your payment of {{total}} for order {{no}} at {{shop}} has been received.\n\nItems: {{items}}\n\nYour order is being prepared."],
            'shipped' => ['Order {{no}} is on its way', "Hi {{name}}, your parcel from {{shop}} has been handed to the courier.\n\nOrder: {{no}}\nCourier: {{courier}}\nTracking number: {{tracking}}\nPayment: {{pay}}\n\nKeep this tracking number to check on your parcel."],
            'pickup' => ['Order {{no}} is ready for pickup', "Hi {{name}}, order {{no}} is ready to be collected at {{shop}}.\n\nItems: {{items}}\nAddress: {{address}}\nPayment: {{pay}}\n\nShow this message when you collect your items."],
            'delivered' => ['Order {{no}} has arrived', "Hi {{name}}, the parcel for order {{no}} from {{shop}} has arrived.\n\nItems: {{items}}\n\nThank you for buying from us."],
            'cancelled' => ['Order {{no}} is cancelled', "Hi {{name}}, order {{no}} at {{shop}} has been cancelled.\n\nItems: {{items}}\nTotal: {{total}}\n\nIf you did not ask for this, please contact us."],
            'taxready' => ['e-Invoice for order {{no}} is ready', "Hi {{name}}, LHDN has accepted the e-Invoice for order {{no}} at {{shop}}.\n\ne-Invoice number: {{invoice}}\nTotal: {{total}}\nSee it here: {{link}}\n\nKeep this message for your tax records."],
            'taxfix' => ['e-Invoice for order {{no}} needs a correction', "Hi {{name}}, the e-Invoice request for order {{no}} at {{shop}} did not go through.\n\nReason: {{reason}}\nCorrect the details here: {{link}}\n\nPlease send it again as soon as you can."],
            'ask' => ['Message from {{shop}}', "Hi {{name}}, this is {{shop}}. There is something about {{about}} that we need to confirm with you.\n\nReply to this message so we can continue here."],
            'stop' => 'Reply STOP if you do not want these order messages.',
        ],
    ];

    /** @return array<string,array{0:string,1:string}> nama dan bila ia dihantar, untuk skrin tetapan */
    public static function names(): array
    {
        return [
            'received' => [__('Order received'), __('Right after a manual order is saved')],
            'paid' => [__('Payment confirmed'), __('When you confirm a bank transfer, or an online payment comes in')],
            'shipped' => [__('Parcel sent'), __('Once the parcel is with the courier and has a tracking number')],
            'pickup' => [__('Ready to collect'), __('When a self pickup order is packed')],
            'delivered' => [__('Parcel arrived'), __('When the courier delivers it')],
            'cancelled' => [__('Order cancelled'), __('When you cancel the order')],
            'taxready' => [__('e-Invoice ready'), __('When LHDN accepts the e-Invoice of a buyer')],
            'taxfix' => [__('e-Invoice needs a correction'), __('When a request is declined by you or by LHDN')],
        ];
    }

    public static function template(string $kind): string
    {
        return "orderia_{$kind}_v".self::VERSION;
    }

    /** Badan templat Meta: nama medan diganti nombor ikut susunan. */
    public static function body(string $kind, string $lang): string
    {
        $n = 0;

        return preg_replace_callback('/\{\{\w+\}\}/', function () use (&$n) {
            return '{{'.++$n.'}}';
        }, self::raw($kind, $lang));
    }

    /** @param array<string,string> $v @return list<string> nilai ikut susunan dalam templat */
    public static function values(string $kind, string $lang, array $v): array
    {
        preg_match_all('/\{\{(\w+)\}\}/', self::raw($kind, $lang), $m);

        // Meta tolak nilai kosong, baris baru, tab dan jarak berganda.
        return array_map(fn ($k) => Str::limit(Str::squish($v[$k] ?? ''), 300) ?: '-', $m[1]);
    }

    /** @return array{0:string,1:string} tajuk dan isi, tanpa ayat BERHENTI */
    public static function fill(string $kind, string $lang, array $v): array
    {
        return array_map(fn ($t) => preg_replace_callback('/\{\{(\w+)\}\}/', fn ($m) => $v[$m[1]] ?? '-', $t), self::TEXT[$lang][$kind]);
    }

    public static function stop(string $lang): string
    {
        return self::TEXT[$lang]['stop'];
    }

    private static function raw(string $kind, string $lang): string
    {
        return self::TEXT[$lang][$kind][1]."\n\n".self::stop($lang);
    }

    /** @return array<string,string> */
    public static function data(Order $o, Team $t, string $lang): array
    {
        $items = $o->items->map(fn ($i) => "$i->qty x ".trim("$i->name $i->variant"));
        $more = $items->count() - 4;
        $list = $items->take(4)->implode(', ').($more > 0 ? ' '.trans_choice('and :n more|and :n more', $more, ['n' => $more], $lang) : '');
        $track = (string) $o->tracking;
        $url = $o->shipment?->awb === $o->tracking ? $o->shipment?->track_url : null;

        return ['name' => $o->name, 'shop' => $t->name, 'no' => "#$o->number", 'items' => $list, 'total' => rm($o->total), 'address' => $o->sender($t),
            'courier' => __($o->courierInfo()['name'], [], $lang), 'tracking' => $track.($url && str_starts_with($url, 'https://') ? " ($url)" : ''),
            'pay' => match (true) {
                $o->paid_at !== null => __('Paid', [], $lang),
                $o->pay === 'cod' && $o->courier === 'self' => __('Pay :rm when you collect', ['rm' => rm($o->total)], $lang),
                $o->pay === 'cod' => __('Pay :rm to the courier', ['rm' => rm($o->total)], $lang),
                $o->pay === 'online' => __('Pay online here: :url', ['url' => $o->pay_key ? route('pay.show', $o->pay_key) : '-'], $lang),
                default => __('Bank transfer, waiting to be confirmed', [], $lang),
            }];
    }

    /** Nilai contoh untuk pratonton, mesej ujian dan permohonan templat. */
    public static function sample(Team $t, string $lang, string $kind = 'received'): array
    {
        return ['name' => 'Siti Hajar', 'shop' => $t->name, 'no' => '#1024', 'about' => __('order #:n', ['n' => 1024], $lang), 'items' => '2 x Sambal Garing Bilis 240 g', 'total' => 'RM45.80', 'address' => $t->address ?: '1, Jalan Contoh 1, 43000 Kajang',
            'courier' => 'J&T Express', 'tracking' => '630012345678', 'pay' => __('Paid', [], $lang),
            'invoice' => 'INV00012', 'link' => $kind === 'taxfix' ? route('ask.order', ['contoh23', 1024]) : 'https://myinvois.hasil.gov.my/CONTOH', 'reason' => __('The company name does not match the TIN', [], $lang)];
    }
}
