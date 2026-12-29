<?php

namespace App\Http\Controllers;

use App\Models\CourierBatch;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Support\Courier\CourierError;
use App\Support\Courier\EasyParcel;
use App\Support\Courier\LabelPdf;
use App\Support\MarketDesk;
use App\Support\OrderPick;
use App\Support\ShipDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ShipmentController extends Controller
{
    private const PICK = 'kurier';

    public function pick(Request $r)
    {
        $ids = OrderPick::ids($r, 5000);
        $ok = ShipDesk::ready($ids)->orderBy('id')->pluck('id');
        if ($ok->isEmpty()) {
            return back()->withErrors(['ids' => __('None of these orders can be booked. They may already be booked, need attention, or be for self pickup.')]);
        }
        $r->session()->put(self::PICK, ['ids' => $ok->take(ShipDesk::MAX)->all(), 'left' => max(0, $ok->count() - ShipDesk::MAX), 'skip' => $ids->count() - $ok->count(), 'token' => Str::random(32)]);

        return redirect()->route('shipments.create');
    }

    public function create(Request $r)
    {
        if (! $p = $r->session()->get(self::PICK)) {
            return redirect()->route('orders', ['tab' => 'processing']);
        }
        $orders = ShipDesk::ready($p['ids'])->with(['items.product', 'warehouse'])->orderBy('id')->get();
        if ($orders->isEmpty()) {
            return redirect()->route('orders', ['tab' => 'processing']);
        }
        $quotes = $places = [];
        $balance = $why = null;
        try {
            $quotes = ShipDesk::quotes($orders, $r->user()->team);
            $places = ShipDesk::places($orders, $r->user()->team);
            $balance = EasyParcel::mine()->balance();
        } catch (CourierError $e) {
            $why = $quotes ? null : $e->getMessage();
        }

        return view('shipments.create', ['p' => $p, 'orders' => $orders, 'quotes' => $quotes, 'balance' => $balance, 'why' => $why, 'places' => $places, 'gudang' => Warehouse::choices()->isNotEmpty(), 'day' => self::nextPickup()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['token' => 'required|string|max:64', 'seen' => 'required|integer|min:0', 'pickup_on' => 'required|date|after_or_equal:today|before:+14 days',
            'service' => 'required|array|max:'.ShipDesk::MAX, 'service.*' => 'nullable|string|max:20']);
        $pick = array_filter($d['service']);
        if (! $pick) {
            return back()->withInput()->withErrors(['service' => __('Choose a courier for at least one order.')]);
        }
        try {
            $b = ShipDesk::book($pick, Carbon::parse($d['pickup_on']), (int) $d['seen'], $d['token'], $r->user());
        } catch (CourierError $e) {
            return back()->withInput()->withErrors(['ship' => $e->getMessage()]);
        }
        $r->session()->forget(self::PICK);

        return redirect()->route('shipments.show', $b);
    }

    public function show(CourierBatch $batch)
    {
        return view('shipments.show', ['b' => $batch->load('user'), 'rows' => $batch->shipments()->with('order')->get()]);
    }

    /** Selepas jawapan EasyParcel tak sampai. */
    public function resend(CourierBatch $batch)
    {
        if ($batch->canResend()) {
            ShipDesk::send($batch);
        }

        return redirect()->route('shipments.show', $batch);
    }

    public function giveUp(CourierBatch $batch)
    {
        ShipDesk::giveUp($batch);

        return redirect()->route('shipments.show', $batch);
    }

    public function refresh(Request $r)
    {
        $d = $r->validate(['ids' => 'required|array|max:'.ShipDesk::MAX, 'ids.*' => 'integer']);
        try {
            $n = ShipDesk::sync(array_map('intval', $d['ids']));
        } catch (CourierError $e) {
            return back()->withErrors(['ship' => $e->getMessage()]);
        }

        return back()->with('ok', $n ? __(':n parcels have news.', ['n' => number_format($n)]) : __('No news from the courier yet.'));
    }

    public function cancel(Request $r, Shipment $shipment)
    {
        try {
            ShipDesk::cancel($shipment, $r->user());
        } catch (CourierError $e) {
            return back()->withErrors(['ship' => $e->getMessage()]);
        }

        return back()->with('ok', __('Courier booking cancelled. EasyParcel puts the money back in your wallet.'));
    }

    /** Label rasmi courier. GET untuk satu order, POST untuk banyak. */
    public function labels(Request $r)
    {
        $ids = $r->integer('batch') ? collect() : OrderPick::ids($r, OrderController::LABELS);
        $s = Shipment::with('order')->where('status', 'booked')->whereNotNull('awb')->whereNotNull('label_url')
            ->when($r->integer('batch'), fn ($q, $b) => $q->where('courier_batch_id', $b), fn ($q) => $q->whereIn('order_id', $ids))
            ->orderBy('order_id')->limit(OrderController::LABELS)->get();
        $m = Order::whereIn('id', $ids)->whereNotNull('ext')->with(['items', 'shop'])->orderBy('id')->get()->filter->hasLabel();
        abort_if($s->isEmpty() && $m->isEmpty(), 404);
        try {
            $pdf = LabelPdf::make($s, ...MarketDesk::labels($m));
        } catch (CourierError $e) {
            abort(503, $e->getMessage());
        }
        Order::whereIn('id', $s->pluck('order_id')->concat($m->pluck('id')))->whereNull('printed_at')->update(['printed_at' => now()]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="label-courier.pdf"', 'Cache-Control' => 'private, no-store']);
    }

    /** Selepas 11 pagi, courier biasanya datang esok. Ahad tiada kutipan. */
    private static function nextPickup(): Carbon
    {
        $d = now()->hour < 11 ? today() : today()->addDay();

        return $d->isSunday() ? $d->addDay() : $d;
    }
}
