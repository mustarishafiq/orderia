<?php

namespace App\Support;

use App\Models\Chat;
use App\Models\MarketShop;
use App\Models\Team;
use App\Models\WhatsAppLink;

/**
 * Balasan automatik bila pembeli menulis waktu kedai tutup.
 *
 * Sekali sahaja setiap kali kedai tutup, dan pembeli tetap dikira menunggu sehingga staf menjawab.
 */
final class Away
{
    /** Minit. Mesej yang lebih lama tak dibalas lagi, dan staf yang baru menjawab dikira masih ada. */
    private const NEAR = 60;

    public const FILL = '/\{(name|nama|shop|kedai|open|buka)\}/i';

    /** @return array{wa:bool,market:bool,text:?string} */
    public static function prefs(Team $t): array
    {
        return ($t->settings['hours']['away'] ?? []) + ['wa' => false, 'market' => false, 'text' => null];
    }

    /** Balas semua yang menulis sejak kedai tutup. Chat contoh dibuat berasingan, bila halamannya dibuka. */
    public static function run(Team $t, bool $demo = false): int
    {
        $h = Hours::of($t);
        $p = self::prefs($t);
        if ($h->open() || (! $p['wa'] && ! $p['market'])) {
            return 0;
        }
        $shut = $h->since() ?? now()->subDay();
        $near = now()->subMinutes(self::NEAR);
        $rows = Chat::waiting()->where('open', true)
            ->where(fn ($q) => $q->when($p['wa'], fn ($w) => $w->orWhereIn('chats.wa', WhatsAppLink::where('demo', $demo)->select('phone_id')))
                ->when($p['market'], fn ($w) => $w->orWhereIn('chats.market_shop_id', MarketShop::where('demo', $demo)->select('id'))))
            ->whereHas('messages', fn ($q) => $q->where('from', 'buyer')->where('kind', '!=', 'gone')->where('sent_at', '>=', $shut->max($near)))
            // Marketplace yang ada balasan automatik sendiri dah menjawab, jadi pembeli tak dapat dua.
            ->whereDoesntHave('messages', fn ($q) => $q->where(fn ($m) => $m->where(fn ($w) => $w->where('from', 'auto')->where('sent_at', '>=', $shut))->orWhere(fn ($w) => $w->where('from', 'shop')->where('sent_at', '>=', $near))))
            ->with(['shop', 'link'])->orderBy('waiting_at')->limit(200)->get();
        $n = 0;
        foreach ($rows as $c) {
            // Yang ditolak marketplace tak dicuba lagi sehingga kedai tutup kali seterusnya.
            if ($c->can() && ChatDesk::away($c, self::text($t, $h, $c), "away-$shut->timestamp")) {
                $n++;
            }
        }

        return $n;
    }

    public static function usual(string $lang): string
    {
        return __('Thank you for your message. {shop} is closed now and opens again {open}. We will answer you then.', [], $lang);
    }

    private static function text(Team $t, Hours $h, Chat $c): string
    {
        $lang = BuyerDesk::prefs($t)['lang'];

        return preg_replace_callback(self::FILL, fn ($m) => match (strtolower($m[1])) {
            'name', 'nama' => $c->name,
            'shop', 'kedai' => $t->name,
            default => ($n = $h->next()) ? Hours::when($n, $lang) : __('soon', [], $lang),
        }, self::prefs($t)['text'] ?: self::usual($lang));
    }
}
