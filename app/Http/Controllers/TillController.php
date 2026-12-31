<?php

namespace App\Http\Controllers;

use App\Models\InvoiceLink;
use App\Models\Order;
use App\Models\PointMove;
use App\Models\Seller;
use App\Models\TillShift;
use App\Models\Warehouse;
use App\Support\InvoiceAsk;
use App\Support\OrderDesk;
use App\Support\PriceDesk;
use App\Support\TillDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Kaunter: jualan terus kepada pelanggan yang datang ke kedai. */
class TillController extends Controller
{
    private const RM = ['numeric', 'min:0', 'max:999999'];

    public function index(Request $r)
    {
        $s = $r->boolean('choose') ? null : TillDesk::here($r);
        if (! $s) {
            $open = TillShift::open()->with(['warehouse', 'user'])->get()->keyBy('warehouse_id');

            return view('counter.open', ['places' => Warehouse::open()->get(), 'open' => $open, 'last' => TillShift::whereNull('live')->with(['warehouse', 'user', 'closer'])->withCount('orders')->withSum('orders as sold', DB::raw('total + rounding'))->orderByDesc('id')->limit(5)->get()]);
        }
        $sold = $r->session()->get('sold');
        $products = TillDesk::products();

        return view('counter.sell', ['s' => $s, 'products' => $products, 'harga' => PriceDesk::steps($products), 'kod' => PriceDesk::hasCodes(), 'many' => Warehouse::choices()->isNotEmpty(),
            'sold' => $sold ? Order::with('items')->where('till_shift_id', $s->id)->find($sold) : null, 'team' => $r->user()->team]);
    }

    public function open(Request $r)
    {
        $d = $r->validate(['warehouse' => ['required', 'integer', Rule::in(Warehouse::open()->pluck('id'))], 'opening' => ['required', ...self::RM]]);
        TillDesk::use($r, TillDesk::open((int) $d['warehouse'], sen($d['opening']), $r->user()));

        return redirect()->route('counter');
    }

    public function sell(Request $r, TillShift $shift)
    {
        $r->merge(['phone' => telefon(is_string($r->input('phone')) ? $r->input('phone') : '') ?: null]);
        $d = $r->validate([
            'token' => 'required|string|max:64|not_regex:/:/', 'expected' => 'required|integer|min:0', 'discount' => 'required|integer|min:0|max:99999999', 'coupon' => 'nullable|string|max:40',
            'pay_by' => ['required', Rule::in(array_keys(TillDesk::PAY))], 'pay_ref' => 'nullable|string|max:60', 'tendered' => ['nullable', ...self::RM],
            'name' => 'nullable|string|max:100', 'phone' => ['nullable', 'regex:/^\d{8,15}$/'],
            'qty' => 'required|array|max:100', 'qty.*' => 'required|integer|min:1|max:9999',
        ], ['qty.required' => __('Choose at least one product.')]);
        $me = $r->user();
        $o = OrderDesk::sell($shift, ['expected' => (int) $d['expected'], 'discount' => (int) $d['discount'], 'pay_ref' => $d['pay_ref'] ?? null, 'tendered' => isset($d['tendered']) ? sen($d['tendered']) : null,
            'name' => $d['name'] ?? null, 'phone' => $d['phone'] ?? null, 'seller_id' => Seller::mine($me)?->id] + $d, array_map('intval', $d['qty']), $me);
        TillDesk::use($r, $shift);

        return redirect()->route('counter')->with('sold', $o->id);
    }

    public function shifts()
    {
        return view('counter.shifts', ['shifts' => TillShift::with(['warehouse', 'user', 'closer'])->withCount('orders')->withSum('orders as sold', DB::raw('total + rounding'))->orderByDesc('id')->paginate(25), 'many' => Warehouse::choices()->isNotEmpty()]);
    }

    public function show(TillShift $shift)
    {
        return view('counter.shift', ['s' => $shift->load(['warehouse', 'user', 'closer', 'moves.user', 'moves.ret.order']), 'sum' => TillDesk::sums($shift), 'orders' => $shift->orders()->with('items.product')->paginate(15), 'many' => Warehouse::choices()->isNotEmpty()]);
    }

    public function cash(Request $r, TillShift $shift)
    {
        $d = $r->validate(['kind' => ['required', Rule::in(['in', 'out'])], 'amount' => ['required', 'numeric', 'min:0.01', 'max:999999'], 'note' => 'required|string|max:200', 'token' => 'required|string|max:64'], ['note.required' => __('Write what the money is for.')]);
        TillDesk::move($shift, $d['kind'], sen($d['amount']), $d['note'], $d['token'], $r->user());

        return back()->with('ok', $d['kind'] === 'in' ? __(':rm put in the till.', ['rm' => rm(sen($d['amount']))]) : __(':rm taken out of the till.', ['rm' => rm(sen($d['amount']))]));
    }

    public function close(Request $r, TillShift $shift)
    {
        $d = $r->validate(['counted' => ['required', ...self::RM], 'note' => 'nullable|string|max:300']);
        TillDesk::close($shift, sen($d['counted']), $d['note'] ?? null, $r->user());

        return redirect()->route('counter.shift', $shift)->with('ok', __('Shift closed.'));
    }

    public function sheet(Request $r, TillShift $shift)
    {
        return view('counter.sheet', ['s' => $shift->load(['warehouse', 'user', 'closer']), 'sum' => TillDesk::sums($shift), 'team' => $r->user()->team]);
    }

    public function receipt(Request $r, Order $order)
    {
        abort_unless($order->atCounter(), 404);

        return view('counter.receipt', ['o' => $order->load(['items', 'user', 'warehouse', 'customer']), 'mata' => (int) PointMove::where('order_id', $order->id)->sum('points'), 'team' => $r->user()->team, 'url' => InvoiceAsk::url(InvoiceLink::live(), $order)]);
    }
}
