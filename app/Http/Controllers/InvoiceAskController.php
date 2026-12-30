<?php

namespace App\Http\Controllers;

use App\Models\InvoiceLink;
use App\Models\Message;
use App\Models\Order;
use App\Models\Team;
use App\Support\BuyerDesk;
use App\Support\Invoice\Buyer;
use App\Support\InvoiceAsk;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Halaman awam: pembeli minta e-Invois tanpa akaun. Lihat had maklumat dalam InvoiceAsk. */
class InvoiceAskController extends Controller
{
    /** Berapa lama order kekal terbuka selepas telefon disahkan. */
    private const MINUTES = 60;

    public function index(string $code)
    {
        [$l, $t] = $this->shop($code);

        return $this->page('ask.find', ['l' => $l, 't' => $t, 'number' => null]);
    }

    public function find(Request $r, string $code)
    {
        [$l] = $this->shop($code);
        abort_unless($this->on($l), 404);
        $d = $r->validate(['number' => 'required|string|max:20', 'phone' => 'required|string|max:25']);
        $n = ltrim(trim($d['number']), '#');
        $p = telefon($d['phone']);
        $o = ctype_digit($n) && strlen($n) < 10 && strlen($p) >= 8 ? Order::whereNull('ext')->where('number', (int) $n)->where('phone', $p)->first() : null;
        // Satu ayat sahaja untuk semua sebab, supaya orang tak tahu nombor mana yang betul.
        $o || throw ValidationException::withMessages(['number' => __('No order matches this number and phone. Check both, or ask the shop.')]);
        $this->allow($r, $o);

        return redirect()->route('ask.order', [$code, $o->number]);
    }

    public function show(Request $r, string $code, string $number)
    {
        [$l, $t] = $this->shop($code);
        // QR pada resit kaunter membawa tanda sendiri. Resitnya yang jadi bukti, bukan nombor telefon.
        if (is_string($r->query('r')) && $this->on($l) && ($o = Order::whereNotNull('pay_by')->where('number', (int) $number)->first()) && hash_equals($o->slip(), $r->query('r'))) {
            $this->allow($r, $o);

            return redirect()->route('ask.order', [$code, $o->number]);
        }
        $o = $this->order($r, $l, $number);
        if (! $o) {
            return $this->page('ask.find', ['l' => $l, 't' => $t, 'number' => (int) $number]);
        }

        $s = InvoiceAsk::state($o, $l);
        $tell = $s->kind === 'wait' ? array_map(fn ($ch) => Message::CHANNELS[$ch]['name'], array_keys(BuyerDesk::ways($o, $t, 'taxready', $s->req->data['email'] ?: null))) : [];

        return $this->page('ask.order', ['l' => $l, 't' => $t, 'o' => $o->load('items'), 's' => $s, 'tell' => $tell, 'sold' => InvoiceAsk::sold($o), 'edit' => $r->boolean('edit')]);
    }

    public function store(Request $r, string $code, string $number)
    {
        [$l] = $this->shop($code);
        $o = $this->order($r, $l, $number);
        if (! $o) {
            return redirect()->route('ask.order', [$code, (int) $number])->withErrors(['number' => __('This page was open too long. Confirm your phone number again.')]);
        }
        InvoiceAsk::ask($o, $l, Buyer::from($r, $o->phone ?: null));

        return redirect()->route('ask.order', [$code, $o->number]);
    }

    /** @return array{InvoiceLink,Team} */
    private function shop(string $code): array
    {
        $l = InvoiceLink::withoutGlobalScope('team')->where('code', $code)->firstOrFail();
        app(Tenant::class)->id = $l->team_id;

        return [$l, Team::findOrFail($l->team_id)];
    }

    private function allow(Request $r, Order $o): void
    {
        $r->session()->put($this->key($o), ['phone' => $o->phone, 'until' => now()->addMinutes(self::MINUTES)->timestamp]);
    }

    private function on(InvoiceLink $l): bool
    {
        return $l->mode && $l->ask;
    }

    /** Order yang telefonnya dah disahkan dalam browser ni. */
    private function order(Request $r, InvoiceLink $l, string $number): ?Order
    {
        $o = $this->on($l) ? Order::whereNull('ext')->where('number', (int) $number)->first() : null;
        $k = $o ? $r->session()->get($this->key($o)) : null;

        return $k && $k['until'] > now()->timestamp && $k['phone'] === $o->phone ? $o : null;
    }

    private function key(Order $o): string
    {
        return "ask.$o->id";
    }

    private function page(string $view, array $d)
    {
        $ok = $this->on($d['l']);

        return response()->view($ok ? $view : 'ask.closed', $d, $ok ? 200 : 404)->withHeaders(['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'same-origin']);
    }
}
