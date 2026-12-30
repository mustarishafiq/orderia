<?php

namespace App\Support;

use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Models\InvoiceRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Permintaan e-Invois daripada pembeli.
 *
 * Halaman pembeli dibuka dengan nombor order dan telefon, dan kedua-duanya tertera pada label parcel. Jadi halaman tu
 * tak boleh menunjukkan apa-apa yang tiada pada label: bukan nombor pengenalan, TIN atau nama syarikat yang dah diisi.
 */
class InvoiceAsk
{
    /** Permintaan yang dihantar dalam satu pusingan jadual. LHDN hadkan semakan TIN setiap minit. */
    private const BATCH = 40;

    public static function code(InvoiceLink $l): string
    {
        while (! $l->code) {
            // Tanpa huruf yang mengelirukan, sebab orang mungkin menaipnya.
            $c = Str::lower(Str::random(40));
            $c = substr(preg_replace('/[^a-hjkmnp-z2-9]/', '', $c), 0, 8);
            strlen($c) === 8 && ! InvoiceLink::withoutGlobalScope('team')->where('code', $c)->exists() && $l->update(['code' => $c]);
        }

        return $l->code;
    }

    public static function url(?InvoiceLink $l, ?Order $o = null): ?string
    {
        return $l?->mode && $l->ask && $l->code && ! $o?->fromMarket() ? ($o ? route('ask.order', [$l->code, $o->number] + ($o->atCounter() ? ['r' => $o->slip()] : [])) : route('ask', $l->code)) : null;
    }

    /** Jualan dah jadi: duit masuk atau parcel sampai. */
    public static function sold(Order $o): bool
    {
        return $o->paid_at || $o->done_at;
    }

    public static function of(Order $o, InvoiceLink $l): ?InvoiceRequest
    {
        return InvoiceRequest::where('order_id', $o->id)->where('mode', $l->mode)->first();
    }

    /**
     * Apa yang pembeli patut nampak. form benar bermaksud butiran boleh diisi atau ditukar.
     *
     * @return object{kind:string,form:bool,doc:?Invoice,req:?InvoiceRequest,say:?string}
     */
    public static function state(Order $o, InvoiceLink $l): object
    {
        $req = self::of($o, $l);
        $doc = InvoiceDesk::of($o, $l);
        $as = fn (string $kind, bool $form = false, ?string $say = null) => (object) ['kind' => $kind, 'form' => $form, 'say' => $say, 'req' => $req, 'doc' => $doc];
        if ($doc) {
            return $as($doc->kind === 'group' ? 'late' : 'doc');
        }
        if (InvoiceDesk::refuse($o, $l) !== null) {
            return $as('none');
        }
        if ($req && in_array($req->status, InvoiceRequest::PENDING, true)) {
            return $as('wait', true);
        }
        if ($req?->status === 'declined') {
            return $as('again', true, $req->reason);
        }
        $bad = $req?->einvoice_id ? Invoice::whereKey($req->einvoice_id)->where('status', 'invalid')->first() : null;

        return $bad ? $as('again', true, self::mask($bad->why()) ?: null) : $as('new', true);
    }

    /** Ayat LHDN mungkin menyebut nombor yang diisi, jadi nombornya ditutup. */
    public static function mask(string $why): string
    {
        return (string) preg_replace('/\b(?=\w*\d)\w{6,}\b/', '•••', $why);
    }

    /** Simpan permintaan. Kalau kedai benarkan dan duit dah masuk, terus hantar. @param array<string,string> $buyer */
    public static function ask(Order $o, InvoiceLink $l, array $buyer): void
    {
        self::state($o, $l)->form || self::no(__('An e-Invoice can no longer be requested for this order.'));
        // Nombor yang salah ditegur sekarang, semasa pembeli masih di depan borang.
        InvoiceDesk::check($l, $buyer);
        $req = DB::transaction(function () use ($o, $l, $buyer) {
            // Kunci yang sama dengan pembuatan invois, supaya permintaan tak masuk selepas order digabungkan.
            $l = InvoiceLink::whereKey($l->id)->lockForUpdate()->first();
            $s = self::state($o->refresh(), $l);
            $s->form || self::no(__('An e-Invoice can no longer be requested for this order.'));
            $new = $s->kind !== 'wait';
            $req = InvoiceRequest::updateOrCreate(['order_id' => $o->id], ['mode' => $l->mode, 'status' => $l->ask_auto ? 'ready' : 'open', 'data' => $buyer, 'einvoice_id' => null, 'reason' => null] + ($new ? ['asked_at' => now()] : []));
            $new && OrderDesk::log($o->id, null, 'wanted');

            return $req;
        }, 3);
        InvoiceDesk::fresh($o->team_id);
        if ($req->status === 'ready' && self::sold($o) && $l->ready()) {
            InvoiceDesk::push(self::make($req->setRelation('order', $o), null));
        }
    }

    public static function make(InvoiceRequest $q, ?User $by): Invoice
    {
        return InvoiceDesk::invoice($q->order, $q->data, $by);
    }

    /** Kedai setuju dengan semua yang menunggu. Dihantar oleh jadual, sedikit demi sedikit. */
    public static function approve(InvoiceLink $l): int
    {
        $n = InvoiceRequest::pending($l)->where('status', 'open')->update(['status' => 'ready']);
        InvoiceDesk::fresh($l->team_id);

        return $n;
    }

    /** @return bool pembeli diberitahu melalui mesej */
    public static function decline(InvoiceRequest $q, string $why): bool
    {
        // Hanya yang belum dihantar. Kalau dah jadi e-Invois, ia mesti dibatalkan dengan LHDN.
        InvoiceRequest::whereKey($q->id)->whereIn('status', InvoiceRequest::PENDING)->update(['status' => 'declined', 'reason' => $why]) || self::no(__('This request was already answered.'));
        InvoiceDesk::fresh($q->team_id);

        return InvoiceNews::declined($q->refresh());
    }

    /** Hantar permintaan yang dah dibenarkan dan duitnya dah masuk. */
    public static function run(InvoiceLink $l): int
    {
        if (! $l->mode || $l->broken_at || ! $l->ready()) {
            return 0;
        }
        $n = 0;
        foreach (InvoiceRequest::pending($l)->where('status', 'ready')->whereHas('order', fn ($o) => $o->where(fn ($w) => $w->whereNotNull('paid_at')->orWhereNotNull('done_at')))->with('order')->orderBy('id')->limit(self::BATCH)->get() as $q) {
            try {
                self::make($q, null);
                $n++;
            } catch (ValidationException $e) {
                // Pembeli nampak sebabnya dan boleh betulkan.
                InvoiceRequest::whereKey($q->id)->where('status', 'ready')->update(['status' => 'declined', 'reason' => Str::limit(collect($e->errors())->flatten()->first(), 290)]) && InvoiceNews::declined($q->refresh());
                InvoiceDesk::fresh($l->team_id);
            }
        }

        return $n;
    }

    /** @return Collection<int,InvoiceRequest> */
    public static function queue(InvoiceLink $l, int $limit): Collection
    {
        return InvoiceRequest::pending($l)->with('order')->orderByRaw("case status when 'open' then 0 else 1 end")->orderBy('asked_at')->limit($limit)->get();
    }

    private static function no(string $why): never
    {
        throw ValidationException::withMessages(['order' => $why]);
    }
}
