<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Team;
use App\Support\Pay\DemoGateway;
use App\Support\Pay\Gateway;
use App\Support\PayDesk;
use App\Support\ShopDesk;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Halaman bayaran yang pembeli nampak. Kunci dalam alamat ialah tanda order, jadi tiada log masuk. */
class PayController extends Controller
{
    /** Berapa kali halaman dibuka semula sendiri sementara menunggu bank. */
    private const TRIES = 8;

    public function show(Request $r, string $key)
    {
        $o = $this->order($key);
        // Order kedai online ada halaman sendiri yang lebih lengkap.
        if ($o->from_shop && $u = ShopDesk::link($o)) {
            $r->session()->reflash();

            return redirect($u);
        }

        return self::page(response()->view('pay.show', ['o' => $o->load('items'), 't' => Team::find($o->team_id)]), $r, $o);
    }

    public function start(Request $r, string $key)
    {
        $o = $this->order($key);
        $l = PayDesk::offered();
        $need = $l && Gateway::for($l)->needsEmail($o);
        $d = $r->validate(['email' => [$need ? 'required' : 'nullable', 'email:rfc', 'max:190']], ['email.required' => __('Enter your email. The payment receipt is sent there.')]);

        return redirect()->away(PayDesk::start($o, $need ? $d['email'] : null));
    }

    /** Pembeli balik daripada halaman bayaran, dengan atau tanpa membayar. */
    public function back(Request $r, string $key, string $payment)
    {
        $o = $this->order($key);
        $p = $o->payments()->with('link')->findOrFail((int) $payment);
        $f = null;
        if ($p->status !== 'paid') {
            $f = $p->link->secret || $p->link->demo ? Gateway::for($p->link)->returned($r) : null;
            $f && $f->ref === $p->ref ? PayDesk::settle($p, $f) : $f = PayDesk::check($p);
        }
        $p->refresh();
        $n = (int) $r->session()->get('menunggu');
        $to = redirect()->route('pay.show', $key);
        // Halaman kedai dibuka terus, supaya mesej sekali guna tak hilang di tengah jalan.
        $o->from_shop && ($u = ShopDesk::link($o)) && $to = redirect($u);

        return match (true) {
            $p->status === 'paid' => $p->problem ? $to->withErrors(['pay' => __('We received your payment, but this order needs a look by the shop. They will contact you.')]) : $to->with('ok', __('Payment received. Thank you!')),
            (bool) $f?->failed => $to->withErrors(['pay' => __('The payment did not go through and no money was taken. You can try again.')]),
            $p->status === 'open' => $to->with('menunggu', $n + 1)->with('bayaran', $p->id),
            default => $to,
        };
    }

    /** Bank contoh. Hanya wujud dalam mod cubaan. */
    public function demo(Request $r, string $key, string $payment)
    {
        $o = $this->order($key);
        $p = $o->payments()->with('link')->findOrFail((int) $payment);
        abort_unless($p->link->demo && Gateway::demoOn(), 404);
        if ($r->isMethod('post')) {
            $how = $r->input('how');
            $p->status === 'open' && (isset(Payment::methodNames()[$how]) || $how === 'no') && DemoGateway::answer($p->ref, $how);
            $p->update(['checked_at' => null]);

            return redirect()->route('pay.back', [$key, $p->id]);
        }

        return response()->view('pay.demo', ['o' => $o, 'p' => $p, 't' => Team::find($o->team_id)])->withHeaders(self::HEAD);
    }

    private const HEAD = ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'same-origin', 'X-Robots-Tag' => 'noindex, nofollow'];

    /** Bank kadang-kadang lambat menjawab, jadi halaman tanya semula sendiri beberapa kali. */
    public static function page(Response $page, Request $r, Order $o): Response
    {
        $n = (int) $r->session()->get('menunggu');
        $id = (int) $r->session()->get('bayaran');
        if ($n && $n < self::TRIES && $id && ! $o->paid_at) {
            $r->session()->keep(['menunggu']);
            $page->headers->set('Refresh', ($n < 4 ? 4 : 9).'; url='.route('pay.back', [$o->pay_key, $id]));
        }

        return $page->withHeaders(self::HEAD);
    }

    private function order(string $key): Order
    {
        $o = Order::withoutGlobalScope('team')->where('pay_key', $key)->whereNull('ext')->firstOrFail();
        app(Tenant::class)->id = $o->team_id;

        return $o;
    }
}
