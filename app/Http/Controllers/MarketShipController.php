<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\Market\MarketError;
use App\Support\MarketDesk;
use App\Support\OrderPick;
use Illuminate\Http\Request;

/** Atur penghantaran marketplace: courier datang ambil, atau hantar sendiri. */
class MarketShipController extends Controller
{
    private const PICK = 'atur';

    public function pick(Request $r)
    {
        // Dari halaman Kedai: semua yang menunggu, tanpa pilih satu-satu.
        $semua = $r->boolean('waiting');
        $ids = $semua ? collect() : OrderPick::ids($r, 5000);
        $ok = Order::when(! $semua, fn ($q) => $q->whereIn('id', $ids))->toArrange()->orderBy('ship_by')->orderBy('id')->pluck('id');
        if ($ok->isEmpty()) {
            return back()->withErrors(['ids' => __('None of these are marketplace orders that can be arranged. They may already be arranged or need attention.')]);
        }
        $r->session()->put(self::PICK, ['ids' => $ok->take(MarketDesk::MAX)->all(), 'left' => max(0, $ok->count() - MarketDesk::MAX), 'skip' => $semua ? 0 : $ids->count() - $ok->count()]);

        return redirect()->route('market.ship');
    }

    public function create(Request $r)
    {
        if (! $p = $r->session()->get(self::PICK)) {
            return redirect()->route('orders', ['tab' => 'processing']);
        }
        $orders = Order::whereIn('id', $p['ids'])->toArrange()->with(['items.product', 'shop'])->orderBy('ship_by')->orderBy('id')->get();
        $done = Order::whereIn('id', $p['done'] ?? [])->whereNotNull('arranged_at')->orderBy('id')->get();
        if ($orders->isEmpty() && $done->isEmpty()) {
            return redirect()->route('orders', ['tab' => 'processing']);
        }
        $ways = [];
        $why = null;
        try {
            $ways = $orders->isEmpty() ? [] : MarketDesk::ways($orders);
        } catch (MarketError $e) {
            $why = $e->getMessage();
        }

        return view('market.ship', ['p' => $p, 'orders' => $orders, 'done' => $done, 'ways' => $ways, 'why' => $why, 'bad' => $p['bad'] ?? []]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['how' => 'required|in:pickup,drop', 'day' => 'nullable|date_format:Y-m-d', 'ids' => 'required|array|max:'.MarketDesk::MAX, 'ids.*' => 'integer'], ['ids.required' => __('Tick at least one order.')]);
        $orders = Order::whereIn('id', $d['ids'])->toArrange()->with('shop')->orderBy('id')->get();
        try {
            $bad = MarketDesk::arrange($orders, $d['how'], $d['day'] ?? null, $r->user());
        } catch (MarketError $e) {
            return back()->withInput()->withErrors(['market' => $e->getMessage()]);
        }
        $p = $r->session()->get(self::PICK, ['ids' => $orders->pluck('id')->all(), 'left' => 0, 'skip' => 0]);
        $done = $orders->pluck('id')->diff(array_keys($bad))->values()->all();
        $r->session()->put(self::PICK, ['bad' => $bad, 'done' => [...($p['done'] ?? []), ...$done], 'skip' => 0] + $p);

        return redirect()->route('market.ship');
    }

    public function answer(Request $r, Order $order)
    {
        abort_unless($order->wantsCancel(), 404);
        try {
            MarketDesk::answer($order, $r->boolean('yes'), $r->user());
        } catch (MarketError $e) {
            return back()->withErrors(['market' => $e->getMessage()]);
        }

        return back()->with('ok', $r->boolean('yes') ? __('Order #:n cancelled. The stock is free again.', ['n' => $order->number]) : __('The buyer has been told the order will still be sent.'));
    }

    /** Ambil keadaan terkini satu order. */
    public function refresh(Order $order)
    {
        abort_unless($order->fromMarket(), 404);
        try {
            $order->shop?->works() || throw new MarketError(__('This shop is no longer connected.'));
            MarketDesk::fetch($order->shop, [$order->ext]);
        } catch (MarketError $e) {
            return back()->withErrors(['market' => $e->getMessage()]);
        }

        return back()->with('ok', __('Up to date with :m.', ['m' => $order->channelInfo()['name']]));
    }
}
