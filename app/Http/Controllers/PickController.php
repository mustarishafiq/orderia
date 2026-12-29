<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderPart;
use App\Models\PickList;
use App\Models\Warehouse;
use App\Support\OrderPick;
use App\Support\PickDesk;
use Illuminate\Http\Request;

/** Senarai ambil: barang untuk banyak order, disusun ikut rak. */
class PickController extends Controller
{
    /** Order yang ditanda dalam senarai order, atau beberapa yang paling lama menunggu. */
    public function store(Request $r)
    {
        if ($n = $r->integer('take')) {
            $ids = PickDesk::waiting()->when(Warehouse::here($r), fn ($q, $w) => $q->where('warehouse_id', $w->id))->orderByRaw('ship_by is null')->orderBy('ship_by')->orderBy('id')->limit(max(1, min($n, PickDesk::MAX)))->pluck('id');
        } else {
            $ids = OrderPick::ids($r, 2000);
        }
        $lists = PickDesk::make($ids, $r->user());
        $l = $lists->first();
        $n = Order::whereIn('pick_list_id', $lists->modelKeys())->count();
        $say = $lists->count() > 1 ? __(':k pick lists are ready with :n orders, one for each warehouse.', ['k' => $lists->count(), 'n' => number_format($n)])
            : trans_choice('Pick list :c is ready with :n order.|Pick list :c is ready with :n orders.', $n, ['c' => $l->code(), 'n' => number_format($n)]);
        $skip = $ids->count() - $n;

        return ($lists->count() > 1 ? redirect()->route('pack', ['warehouse' => '']) : redirect()->route('picks.show', $l))->with('ok', $skip ? $say.' '.__(':n left out because they are in another list, need attention, or are over the limit of :max.', ['n' => number_format($skip), 'max' => PickDesk::MAX]) : $say);
    }

    public function show(PickList $pick)
    {
        return view('pack.pick', ['l' => $pick->load(['user', 'warehouse']), 'gudang' => Warehouse::choices()->isNotEmpty(), 'lines' => PickDesk::lines($pick), 'orders' => $pick->orders()->toBase()->selectRaw("count(*) as n, sum(case when status = 'processing' then 1 else 0 end) as todo")->first()]);
    }

    public function tick(Request $r, PickList $pick)
    {
        $d = $r->validate(['product' => 'required|integer', 'qty' => 'required|integer|min:0|max:9999999']);
        PickDesk::tick($pick, (int) $d['product'], (int) $d['qty'], $r->user());
        if (! $r->expectsJson()) {
            return back();
        }
        $x = PickDesk::lines($pick);

        return response()->json(['done' => $pick->fresh()->done_at !== null, 'lines' => $x->map(fn ($i) => [$i->product->id, $i->need, $i->got])]);
    }

    public function finish(PickList $pick)
    {
        PickDesk::finish($pick);

        return redirect()->route('pack')->with('ok', __('Pick list :c is finished. Scan the labels to pack.', ['c' => $pick->code()]));
    }

    public function destroy(Request $r, PickList $pick)
    {
        $n = PickDesk::drop($pick, $r->user());

        return redirect()->route('pack')->with('ok', __('Pick list :c is removed. :n orders can go into another list.', ['c' => $pick->code(), 'n' => number_format($n)]));
    }

    public function sheet(Request $r, PickList $pick)
    {
        // Pecahan order hanya ditulis untuk produk yang ada dalam beberapa order.
        $by = OrderPart::rows()->where('orders.pick_list_id', $pick->id)->whereNotIn('orders.status', Order::VOID)
            ->orderBy('orders.number')->groupBy('order_parts.product_id', 'orders.number')->selectRaw('order_parts.product_id, orders.number, sum('.OrderPart::UNITS.') as qty')->get()->groupBy('product_id');

        return view('pack.sheet', ['l' => $pick->load(['user', 'warehouse']), 'gudang' => Warehouse::choices()->isNotEmpty(), 'lines' => PickDesk::lines($pick)->filter(fn ($x) => $x->need), 'by' => $by, 'team' => $r->user()->team, 'orders' => $pick->orders()->whereNotIn('status', Order::VOID)->count()]);
    }
}
