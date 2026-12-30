<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Plan;
use App\Models\Platform;
use App\Models\SubBill;
use App\Support\BillDesk;
use App\Support\Pay\DemoGateway;
use App\Support\Pay\Gateway;
use App\Support\Sub;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Halaman langganan untuk admin kedai: pilih pelan, bayar dan ambil resit. */
class BillingController extends Controller
{
    /** Berapa kali halaman dibuka semula sendiri sementara menunggu bank. */
    private const TRIES = 8;

    public function index(Request $r)
    {
        $t = $r->user()->team;
        $s = Sub::here();
        $used = Sub::used($t);
        $n = (int) $r->session()->get('menunggu');
        $wait = $n && $n < self::TRIES ? (int) $r->session()->get('bil') : 0;
        $page = response()->view('billing.index', ['s' => $s, 't' => $t, 'used' => $used, 'plans' => $s->state === 'free' ? collect() : Plan::open()->get(), 'p' => Platform::mine(), 'tunggu' => (bool) $wait,
            'bills' => SubBill::where('status', 'paid')->where('how', '!=', 'gift')->with('plan')->orderByDesc('paid_at')->orderByDesc('id')->limit(36)->get()]);
        if ($wait) {
            $r->session()->keep(['menunggu']);
            $page->headers->set('Refresh', ($n < 4 ? 4 : 9).'; url='.route('billing.back', $wait));
        }

        return $page;
    }

    public function checkout(Request $r)
    {
        [$p, $m] = $this->pick($r);
        $t = $r->user()->team;
        $s = Sub::here();
        $l = BillDesk::offered();

        return view('billing.checkout', ['p' => $p, 'm' => $m, 's' => $s, 't' => $t, 'x' => BillDesk::plot($t, $p, $m, $p->price($m)), 'l' => $l, 'o' => Platform::mine()]);
    }

    public function pay(Request $r)
    {
        [$p, $m] = $this->pick($r);

        return redirect()->away(BillDesk::start($r->user()->team, $r->user(), $p, $m));
    }

    /** @return array{0:Plan,1:int} */
    private function pick(Request $r): array
    {
        abort_if(Sub::here()->state === 'free' || $r->user()->team->blocked_at, 404);
        $p = Plan::open()->findOrFail((int) $r->input('plan'));
        $m = (int) $r->input('months', 1);
        abort_unless(in_array($m, BillDesk::MONTHS, true) && $p->price($m), 404);
        if ($why = Sub::tooSmall($p, Sub::used($r->user()->team))) {
            throw ValidationException::withMessages(['plan' => $why])->redirectTo(route('billing'));
        }

        return [$p, $m];
    }

    /** Balik daripada halaman bayaran, dengan atau tanpa membayar. */
    public function back(Request $r, SubBill $bill)
    {
        $f = null;
        if ($bill->status !== 'paid') {
            $f = $bill->link?->secret ? Gateway::for($bill->link)->returned($r) : null;
            $f && $f->ref === $bill->ref ? BillDesk::settle($bill, $f) : $f = BillDesk::check($bill);
        }
        $bill->refresh();
        $to = redirect()->route('billing');

        return match (true) {
            $bill->status === 'paid' => $bill->isStuck() ? $to->withErrors(['pay' => __('We received your payment, but the amount is different. We will contact you.')]) : $to->with('ok', __('Payment received. The :p plan is active until :d.', ['p' => $bill->plan_name, 'd' => tarikh(Sub::last($bill->until_at))])),
            (bool) $f?->failed => $to->withErrors(['pay' => __('The payment did not go through and no money was taken. You can try again.')]),
            $bill->status === 'open' => $to->with('menunggu', (int) $r->session()->get('menunggu') + 1)->with('bil', $bill->id),
            default => $to,
        };
    }

    /** Bank contoh. Hanya wujud dalam mod cubaan. */
    public function demo(Request $r, SubBill $bill)
    {
        abort_unless($bill->link?->demo && Gateway::demoOn() && $bill->status === 'open', 404);
        if ($r->isMethod('post')) {
            $how = $r->input('how');
            (isset(Payment::methodNames()[$how]) || $how === 'no') && DemoGateway::answer($bill->ref, $how);
            $bill->update(['checked_at' => null]);

            return redirect()->route('billing.back', $bill->id);
        }

        return view('billing.demo', ['b' => $bill]);
    }

    public function receipt(SubBill $bill)
    {
        abort_unless($bill->number, 404);

        return view('billing.receipt', ['b' => $bill, 't' => $bill->team()->first(), 'o' => Platform::mine()]);
    }

    /** Halaman harga untuk orang yang belum mendaftar. */
    public function plans()
    {
        $o = Platform::mine();
        abort_unless($o->on, 404);

        return view('billing.plans', ['o' => $o, 'plans' => Plan::open()->get()]);
    }
}
