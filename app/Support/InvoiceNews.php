<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Models\InvoiceRequest;
use App\Models\Message;
use App\Models\Order;
use App\Models\Team;

/** Beritahu pembeli bila e-Invoisnya siap atau perlu dibetulkan. Masalah mesej tak patut mengganggu e-Invois. */
class InvoiceNews
{
    /** LHDN dah terima. */
    public static function ready(Invoice $i): void
    {
        $o = $i->kind === 'invoice' ? $i->order : null;
        $o && rescue(fn () => BuyerDesk::news($o, 'taxready', "i$i->id", fn ($lang) => self::base($o, $lang, $i->link()) + ['invoice' => $i->number, 'total' => rm($i->total)], $i->buyer('email') ?: null));
    }

    /**
     * LHDN tolak selepas menyemak butiran. Pembeli hanya diberitahu kalau dia sendiri yang minta, sebab dia boleh
     * betulkan di halaman yang sama. Kalau staf yang menaip, staf yang nampak dan betulkan.
     */
    public static function rejected(Invoice $i): void
    {
        $q = $i->kind === 'invoice' ? InvoiceRequest::where('einvoice_id', $i->id)->where('status', 'sent')->with('order')->first() : null;
        $q && self::fix($q, "i$i->id", fn ($lang) => InvoiceAsk::mask((string) ($i->error[$lang] ?? $i->error['en'] ?? '')));
    }

    /** Kedai tolak, atau butirannya tak lepas semakan. */
    public static function declined(InvoiceRequest $q): bool
    {
        return self::fix($q, 'r'.$q->asked_at->timestamp, fn () => (string) $q->reason);
    }

    private static function fix(InvoiceRequest $q, string $ref, \Closure $why): bool
    {
        // Tanpa halaman permintaan, pembeli tak ada tempat untuk betulkan.
        $url = InvoiceAsk::url(InvoiceLink::live(), $q->order);

        return $url && (bool) rescue(fn () => BuyerDesk::news($q->order, 'taxfix', $ref, fn ($lang) => self::base($q->order, $lang, $url) + ['reason' => $why($lang) ?: __('Check the details and send again.', [], $lang)], $q->data['email'] ?: null), false);
    }

    /** @return array<string,string> */
    private static function base(Order $o, string $lang, ?string $link): array
    {
        return ['name' => $o->name, 'shop' => Team::find($o->team_id)->name, 'no' => "#$o->number", 'link' => $link ?? InvoiceAsk::url(InvoiceLink::live(), $o) ?? __('ask the shop', [], $lang)];
    }

    /** Berita lama masih benar, jadi boleh dihantar semula. */
    public static function still(Message $m): bool
    {
        if ($m->kind === 'taxready') {
            return Invoice::whereKey((int) substr($m->ref, 1))->where('status', 'valid')->exists();
        }
        $q = InvoiceRequest::where('order_id', $m->order_id)->first();

        return $q && ($m->ref[0] === 'r' ? $q->status === 'declined' && $m->ref === 'r'.$q->asked_at->timestamp : $q->status === 'sent' && $m->ref === "i$q->einvoice_id");
    }
}
