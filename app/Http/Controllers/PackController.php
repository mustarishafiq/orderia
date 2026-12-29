<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PickList;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\PickDesk;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Pack: imbas label, imbas setiap barang, siap. */
class PackController extends Controller
{
    public function index(Request $r)
    {
        $here = Warehouse::here($r);
        $at = fn ($q) => $q->when($here, fn ($x) => $x->where('orders.warehouse_id', $here->id));
        $open = PickList::open()->when($here, fn ($q) => $q->where('warehouse_id', $here->id))->with(['user', 'warehouse'])->withCount(['orders as todo' => fn ($q) => $q->where('status', 'processing')])->orderBy('id')->limit(30)->get();
        $by = $at(Order::where('packed_at', '>=', today()))->join('order_events', fn ($j) => $j->on('order_events.order_id', '=', 'orders.id')->where('order_events.kind', 'ready'))
            ->toBase()->selectRaw('order_events.user_id, count(*) as n')->groupBy('order_events.user_id')->orderByDesc('n')->pluck('n', 'user_id');

        return view('pack.index', [
            'lists' => $open, 'sum' => PickDesk::progress($open), 'waiting' => $at(PickDesk::waiting())->count(), 'todo' => $at(Order::where('status', 'processing'))->count(), 'gudang' => Warehouse::choices(), 'here' => $here,
            'by' => $by, 'people' => User::whereIn('id', $by->keys())->get()->keyBy('id'), 'last' => session('packed') ? Order::find(session('packed')) : null,
        ]);
    }

    public function find(Request $r)
    {
        $code = $r->validate(['code' => 'required|string|max:100'])['code'];
        $x = PickDesk::find($code);
        if ($x instanceof PickList) {
            return redirect()->route('picks.show', $x);
        }
        if (! $x) {
            throw ValidationException::withMessages(['code' => __('No order matches :c. Scan the label on the parcel, not the product.', ['c' => $code])])->redirectTo(route('pack'));
        }

        return redirect()->route('pack.show', $x);
    }

    public function show(Order $order)
    {
        if ($why = PickDesk::refuse($order)) {
            return redirect()->route('pack')->withErrors(['order' => $why])->with($order->status === 'ready' ? [] : ['stop' => $order->id]);
        }

        return view('pack.show', ['o' => $order->load(['items.product', 'items.parts.product.stocks', 'shipment', 'warehouse'])]);
    }

    public function store(Request $r, Order $order)
    {
        $d = $r->validate(['n' => 'required|array|max:500', 'n.*' => 'required|integer|min:0|max:9999999', 'hand' => 'nullable|integer|min:0|max:9999999']);
        try {
            PickDesk::pack($order, array_map('intval', $d['n']), (int) ($d['hand'] ?? 0), $r->user());
        } catch (ValidationException $e) {
            throw $e->redirectTo(route(isset($e->errors()['count']) ? 'pack.show' : 'pack', isset($e->errors()['count']) ? $order : []));
        }

        return redirect()->route('pack')->with('packed', $order->id);
    }
}
