<?php

namespace App\Http\Controllers;

use App\Models\GatewayLink;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shopfront;
use App\Support\Pay\Gateway;
use App\Support\Pay\GatewayError;
use App\Support\PayDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Senarai bayaran online untuk staf, dan sambungan akaun Billplz atau CHIP. */
class PaymentController extends Controller
{
    public function index(Request $r)
    {
        $tab = in_array($r->input('tab'), ['stuck', 'open'], true) ? $r->input('tab') : 'paid';
        $q = is_string($r->input('search')) ? Str::limit(trim($r->input('search')), 60, '') : '';
        $sum = fn ($from) => (int) Payment::where('status', 'paid')->where('test', false)->where('paid_at', '>=', $from)->sum('amount');
        $demo = GatewayLink::mine()?->test && ! Payment::where('test', false)->exists();

        return view('payments.index', ['tab' => $tab, 'search' => $q, 'l' => GatewayLink::mine(), 'cuba' => $demo,
            'n' => ['stuck' => Payment::stuck()->count(), 'open' => $this->tab('open')->count()],
            'jum' => $demo ? array_map(fn ($d) => (int) Payment::where('status', 'paid')->where('paid_at', '>=', $d)->sum('amount'), [today(), today()->subDays(29)]) : [$sum(today()), $sum(today()->subDays(29))],
            'list' => $this->list($tab, $q)->with(['order', 'link'])->paginate(40)->withQueryString()]);
    }

    private function tab(string $tab)
    {
        return match ($tab) {
            'stuck' => Payment::stuck(),
            'open' => Payment::where('status', 'open')->whereNotNull('ref'),
            default => Payment::where('status', 'paid'),
        };
    }

    private function list(string $tab, string $q)
    {
        return $this->tab($tab)->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('ref', $q)->orWhereHas('order', fn ($o) => preg_match('/^#?(\d{1,9})$/', $q, $m) ? $o->where('number', (int) $m[1]) : $o->whereLike('name', "%$q%"))))
            ->orderByDesc($tab === 'open' ? 'id' : 'paid_at')->orderByDesc('id');
    }

    public function csv(Request $r)
    {
        $q = $this->list('paid', '')->with(['order', 'link'])->where('paid_at', '>=', today()->subDays(89));

        return response()->streamDownload(function () use ($q) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\u{FEFF}");
            fputcsv($f, [__('Paid on'), __('Order'), __('Name'), __('Amount (RM)'), __('Paid with'), __('Account'), __('Reference'), __('Test'), __('Status')], escape: '');
            // Sel yang bermula dengan tanda formula tak patut dijalankan oleh Excel.
            $safe = fn (string $s) => preg_match('/^[=+\-@\t\r]/', $s) ? "'$s" : $s;
            foreach ($q->reorder()->lazyById(500) as $p) {
                fputcsv($f, [$p->paid_at->format('Y-m-d H:i'), $p->order->number, $safe($p->order->name), number_format($p->amount / 100, 2, '.', ''), $p->methodName(), $p->link->name(), $safe((string) $p->ref), $p->test ? __('Yes') : '', $p->isStuck() ? $p->trouble()[0] : ''], escape: '');
            }
            fclose($f);
        }, 'payments-'.today()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Tanya Billplz atau CHIP sekarang tentang order ni. */
    public function ask(Order $order)
    {
        $f = null;
        foreach ($order->payments()->whereIn('status', ['open', 'closing'])->with('link')->get() as $p) {
            $f = PayDesk::check($p, 5) ?? $f;
        }

        return match (true) {
            (bool) $order->refresh()->paid_at => back()->with('ok', __('Payment for order #:n confirmed.', ['n' => $order->number])),
            (bool) $f => back()->with('ok', __('Checked just now. The buyer has not paid yet.')),
            default => back()->withErrors(['pay' => __('Could not check right now. Try again in a while.')]),
        };
    }

    public function solve(Request $r, Payment $payment)
    {
        PayDesk::solve($payment, $r->user());

        return back()->with('ok', __('Marked as settled.'));
    }

    // ---------- sambungan ----------

    public function settings()
    {
        $l = GatewayLink::mine();

        return view('payments.settings', ['l' => $l, 'demo' => Gateway::demoOn(), 'f' => Shopfront::mine(), 'hook' => $l && Gateway::hook($l), 'tunggu' => $l ? $l->payments()->where('status', 'open')->whereNotNull('ref')->count() : 0]);
    }

    public function connect(Request $r)
    {
        $l = new GatewayLink(['user_id' => $r->user()->id, 'hook' => Str::lower(Str::random(40)), 'hours' => GatewayLink::mine()?->hours ?? 24]);
        if ($r->input('kind') === 'demo' && Gateway::demoOn()) {
            $l->fill(['kind' => 'billplz', 'demo' => true, 'test' => true, 'secret' => 'demo']);
        } else {
            $d = array_map('trim', $r->validate(['kind' => ['required', Rule::in(array_keys(GatewayLink::KINDS))], 'mode' => ['required', Rule::in(['live', 'test'])], 'secret' => 'required|string|max:300', 'account' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'], 'sign' => 'nullable|required_if:kind,billplz|string|max:300'],
                ['account.regex' => __('This ID does not look right. Copy it again.'), 'sign.required_if' => __('Enter the X Signature key too.')]));
            $l->fill(['kind' => $d['kind'], 'test' => $d['mode'] === 'test', 'secret' => $d['secret'], 'account' => $d['account'], 'sign' => $d['kind'] === 'billplz' ? $d['sign'] : null]);
            try {
                Gateway::for($l)->check();
            } catch (GatewayError $e) {
                return back()->withErrors(['secret' => $e->getMessage()])->withInput($r->except('secret', 'sign'));
            }
        }
        ($old = GatewayLink::mine()) && PayDesk::end($old);
        $l->save();
        $f = Shopfront::mine();
        $f?->update(['online' => true]);

        return back()->with('ok', $l->demo ? __('Trial mode is on. No money moves.') : ($l->test ? __(':g connected in test mode. Only you and your staff can see it.', ['g' => $l->name()]) : __(':g connected. Buyers can pay online now.', ['g' => $l->name()])));
    }

    public function save(Request $r)
    {
        $l = GatewayLink::mine() ?? abort(404);
        $l->update($r->validate(['hours' => ['required', 'integer', Rule::in(GatewayLink::HOURS)]]));
        Shopfront::mine()?->update(['online' => $r->boolean('online')]);

        return back()->with('ok', __('Saved.'));
    }

    public function disconnect()
    {
        ($l = GatewayLink::mine()) && PayDesk::end($l);

        return back()->with('ok', __('Disconnected. Buyers can no longer pay online.'));
    }
}
