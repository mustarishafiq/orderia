<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Warehouse;
use App\Support\Dashboard;
use App\Support\InvoiceDesk;
use App\Support\PickDesk;
use App\Support\ReturnDesk;
use App\Support\TillDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReturnController extends Controller
{
    public function index(Request $r)
    {
        $tab = in_array($r->input('tab'), ['refund', 'done', 'cancelled', 'all'], true) ? $r->input('tab') : 'waiting';
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';

        return view('returns.index', ['tab' => $tab, 'search' => $q, 'n' => Dashboard::returns(),
            'returns' => OrderReturn::with(['order', 'items.item.product'])->when($tab !== 'all', fn ($w) => $w->where('status', $tab))->search($q)->orderByDesc('id')->paginate(25)->withQueryString()]);
    }

    /** Taip atau scan nombor order atau tracking pada parcel yang balik. */
    public function find(Request $r)
    {
        $s = trim((string) $r->validate(['order' => 'required|string|max:200'])['order']);
        // QR pada label dan resit membawa alamat halaman e-Invois. Nombor ordernya ada di hujung.
        $s = PickDesk::number($s) ?? ltrim($s, '#');
        $o = Order::where(fn ($q) => $q->where('tracking', $s)->when(ctype_digit($s) && strlen($s) < 10, fn ($w) => $w->orWhere('number', (int) $s)))->orderByDesc('id')->first();
        if (! $o) {
            throw ValidationException::withMessages(['order' => __('No order has that number or tracking.')]);
        }
        if ($open = $o->returns()->where('status', 'waiting')->first()) {
            return redirect()->route('returns.show', $open);
        }
        if (! $o->canReturn()) {
            throw ValidationException::withMessages(['order' => __('Order #:n cannot be returned. Its status is :s.', ['n' => $o->number, 's' => Str::lcfirst($o->statusName())])]);
        }

        return redirect()->route('returns.create', $o);
    }

    public function create(Order $order)
    {
        $left = array_filter(ReturnDesk::left($order));
        if (! $order->canReturn() || ! $left) {
            return redirect()->route('orders.show', $order);
        }

        return view('returns.create', ['till' => $order->atCounter() && Gate::allows('sales') ? TillDesk::here(request()) : null, 'o' => $order->load('items.product'), 'left' => $left, 'max' => ReturnDesk::refundable($order)]);
    }

    public function store(Request $r, Order $order)
    {
        $r->merge(['qty' => array_filter((array) $r->input('qty'), fn ($n) => (string) $n !== '' && (string) $n !== '0')]);
        $d = $r->validate([
            'token' => 'required|string|max:64', 'reason' => ['required', Rule::in(array_keys(OrderReturn::REASONS))], 'parcel' => 'required|boolean',
            'refund' => 'nullable|numeric|min:0|max:999999', 'tracking' => 'nullable|string|max:60', 'note' => 'nullable|string|max:500',
            'qty' => 'required|array|max:100', 'qty.*' => 'integer|min:1|max:9999',
        ], ['qty.required' => __('Choose at least one product to return.')]);
        // Orang stor boleh buka pulangan, tapi jumlah duit dikira sistem dan disahkan bahagian jualan.
        $d['refund'] = Gate::allows('sales') && isset($d['refund']) ? sen($d['refund']) : null;
        $d['parcel'] = $r->boolean('parcel') || ! Gate::allows('sales');
        if ($order->atCounter() && Gate::allows('sales')) {
            $till = $r->input('back') === 'cash' ? TillDesk::here($r) : null;
            if ($r->input('back') === 'cash' && ! $till) {
                throw ValidationException::withMessages(['back' => __('Open the counter first, or refund another way.')]);
            }
            $x = ReturnDesk::counter($order, $d + ['ref' => $r->validate(['ref' => 'nullable|string|max:100'])['ref'] ?? ($till ? __('Cash from the till') : null)], array_map('intval', $d['qty']), $r->boolean('good'), $till, $r->user());

            return redirect()->route('returns.show', $x)->with('ok', $x->refunded_at ? __('Return done. Give the customer :rm.', ['rm' => rm($till ? TillDesk::cash($x->refund) : $x->refund)]) : __('Return done.'));
        }
        $x = ReturnDesk::open($order, $d, array_map('intval', $d['qty']), $r->user());

        return redirect()->route('returns.show', $x)->with('ok', $x->parcel ? __('Return saved. Check the parcel in when it arrives.') : __('Return saved. Send the money, then confirm it here.'));
    }

    public function show(OrderReturn $ret)
    {
        return view('returns.show', ['till' => Gate::allows('sales') && $ret->status === 'refund' ? TillDesk::here(request()) : null, 'ei' => Gate::allows('sales') ? InvoiceDesk::card($ret->order) : null, 'r' => $ret->load(['order', 'items.item.product', 'user', 'warehouse']), 'gudang' => Warehouse::choices(), 'max' => ReturnDesk::refundable($ret->order, $ret)]);
    }

    public function receive(Request $r, OrderReturn $ret)
    {
        $d = $r->validate(['warehouse' => 'nullable|integer', 'good' => 'array', 'good.*' => 'nullable|integer|min:0|max:9999', 'damaged' => 'array', 'damaged.*' => 'nullable|integer|min:0|max:9999']);
        $seen = [];
        foreach (['good', 'damaged'] as $k) {
            foreach ($d[$k] ?? [] as $id => $n) {
                $seen[$id][$k] = (int) $n;
            }
        }
        $freed = ReturnDesk::receive($ret, $seen, $r->user(), $r->integer('warehouse') ?: null);
        $say = __('Parcel checked in. Good units are back in stock.');

        return back()->with('ok', $freed ? $say.' '.__(':n waiting orders now have enough stock.', ['n' => number_format($freed)]) : $say);
    }

    public function refund(Request $r, OrderReturn $ret)
    {
        $d = $r->validate(['refund' => 'required|numeric|min:0|max:999999', 'ref' => 'nullable|string|max:100']);
        $till = $r->boolean('till') ? TillDesk::here($r) : null;
        if ($r->boolean('till') && ! $till) {
            throw ValidationException::withMessages(['till' => __('Open the counter first, or refund another way.')]);
        }
        ReturnDesk::refund($ret, sen($d['refund']), $d['ref'] ?? ($till ? __('Cash from the till') : null), $r->user(), $till);

        return back()->with('ok', sen($d['refund']) ? __('Refund of :rm recorded.', ['rm' => rm(sen($d['refund']))]) : __('Closed without a refund.'));
    }

    public function cancel(Request $r, OrderReturn $ret)
    {
        ReturnDesk::cancel($ret, $r->user());

        return redirect()->route('orders.show', $ret->order_id)->with('ok', __('The return is cancelled.'));
    }
}
