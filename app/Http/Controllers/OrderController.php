<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Models\CourierLink;
use App\Models\Customer;
use App\Models\InvoiceLink;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\PastOrder;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Warehouse;
use App\Support\AutoDesk;
use App\Support\BuyerDesk;
use App\Support\Commission;
use App\Support\InvoiceDesk;
use App\Support\Market\MarketError;
use App\Support\MarketDesk;
use App\Support\OrderDesk;
use App\Support\OrderPick;
use App\Support\PayDesk;
use App\Support\PriceDesk;
use App\Support\ShopDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    /** Had sekali tekan. Lebih daripada ni kena tekan sekali lagi. */
    private const BULK = 2000;

    public const LABELS = 300;

    public function index(Request $r)
    {
        [$tab, $hold, $f] = OrderPick::where($r);
        $orders = OrderPick::find($tab, $hold, $f)->with(['items.product', 'shipment', 'warehouse', 'store'])->paginate(25)->withQueryString();
        if ($orders->isEmpty() && $orders->currentPage() > 1) {
            return redirect($orders->url($orders->lastPage()));
        }

        $lama = trim((string) $f['search']) !== '' && Gate::allows('sales') ? PastOrder::search($f['search'])->count() : 0;

        return view('orders.index', ['orders' => $orders, 'lama' => $lama, 'tab' => $tab, 'hold' => $hold, 'f' => $f, 'couriers' => config('orderia.couriers'), 'linked' => CourierLink::works(), 'sellers' => Seller::choices(), 'market' => MarketShop::open()->distinct()->pluck('market')->all(), 'gudang' => Warehouse::choices()]);
    }

    public function show(Order $order)
    {
        $order->load(['items.product', 'items.parts.product.stocks', 'events.user', 'customer', 'returns', 'payout', 'shipment.batch', 'shipments', 'shop', 'store.shop', 'messages', 'warehouse', 'seller.user', 'payments.link']);

        // Untuk order yang menunggu, kira gudang mana yang ada semua barangnya.
        $gudang = Warehouse::choices();
        $parts = $order->items->flatMap(fn ($i) => $i->parts->map(fn ($p) => ['p' => $p->product, 'n' => $i->qty * $p->each]))->groupBy('p.id');
        $cukup = $gudang->map(fn ($w) => $parts->every(fn ($g) => $g->sum('n') <= $g[0]['p']->freeAt($w->id)));

        return view('orders.show', ['o' => $order, 'ei' => Gate::allows('sales') ? InvoiceDesk::card($order) : null, 'gudang' => $gudang, 'cukup' => $cukup, 'split' => $gudang->isNotEmpty() && ! $order->warehouse_id && ! $cukup->contains(true) && $parts->every(fn ($g) => $g->sum('n') <= $g[0]['p']->free()), 'plan' => BuyerDesk::plan(request()->user()->team), 'couriers' => $this->couriers($order), 'linked' => CourierLink::works(), 'sellers' => Seller::choices(), 'kedai' => $order->from_shop ? ShopDesk::link($order) : null, 'gerbang' => PayDesk::offered()]);
    }

    public function create(Request $r)
    {
        $c = $r->integer('customer') ? Customer::find($r->integer('customer')) : null;
        // Dari inbox WhatsApp: nama dan nombor pembeli dah diketahui.
        $chat = $r->integer('chat') ? Chat::whereNotNull('wa')->find($r->integer('chat')) : null;
        $chat && $c = ($chat->phone ? Customer::firstWhere('phone', $chat->phone) : null) ?? new Customer(['name' => ltrim($chat->name, '@'), 'phone' => $chat->phone]);
        $products = Product::where('active', true)->with('parts.stocks')->orderBy('name')->orderBy('variant')->limit(1000)->get();

        return view('orders.create', [
            'c' => $c, 'chat' => $chat?->id, 'gerbang' => PayDesk::offered(), 'plan' => BuyerDesk::plan($r->user()->team), 'products' => $products, 'harga' => PriceDesk::steps($products), 'kod' => PriceDesk::hasCodes(),
            'channels' => array_filter(config('orderia.channels'), fn ($x) => $x['manual']), 'couriers' => $r->user()->team->couriers(), 'auto' => AutoDesk::rules($r->user()->team)->isNotEmpty(), 'gudang' => Warehouse::choices(), 'sellers' => Seller::choices(), 'me' => Seller::mine($r->user())?->id,
        ]);
    }

    public function store(Request $r)
    {
        $r->merge(['phone' => telefon($r->input('phone')), 'qty' => array_filter((array) $r->input('qty'), fn ($n) => (string) $n !== '' && (string) $n !== '0')]);
        $couriers = $r->user()->team->couriers();
        $d = $r->validate($this->contact($couriers + ['auto' => 1]) + [
            'channel' => ['required', Rule::in(array_keys(array_filter(config('orderia.channels'), fn ($x) => $x['manual'])))],
            'pay' => ['required', Rule::in(PayDesk::offered() ? Order::PAY : array_diff(Order::PAY, ['online']))], 'token' => 'required|string|max:64|not_regex:/:/', 'warehouse' => ['nullable', 'integer', Rule::in(Warehouse::choices()->keys())],
            'seller' => ['nullable', 'integer', Rule::in(Seller::choices()->keys())],
            'shipping' => $this->money(), 'discount' => $this->money(), 'coupon' => 'nullable|string|max:40', 'note' => 'nullable|string|max:500',
            'qty' => 'required|array|max:100', 'qty.*' => 'integer|min:1|max:9999',
        ], ['qty.required' => __('Choose at least one product.')]);
        $d['warehouse_id'] = isset($d['warehouse']) ? (int) $d['warehouse'] : null;
        $d['seller_id'] = isset($d['seller']) ? (int) $d['seller'] : null;
        $d['notify'] = $r->boolean('notify', true);
        $d['shipping'] = isset($d['shipping']) ? sen($d['shipping']) : ($couriers[$d['courier']]['fee'] ?? null);
        $d['discount'] = sen($d['discount'] ?? 0);
        $o = OrderDesk::create($d, array_map('intval', $d['qty']), $r->user());
        // Pembeli tanpa nombor telefon dalam WhatsApp tak boleh dipadankan sendiri.
        $r->integer('chat') && Chat::whereNotNull('wa')->whereKey($r->integer('chat'))->update(['order_id' => $o->id]);

        return redirect()->route('orders.show', $o)->with('ok', $o->hold
            ? __('Order #:n saved. It needs attention: :why.', ['n' => $o->number, 'why' => Str::lcfirst(Order::holdNames()[$o->hold])])
            : ($o->status === 'processing' ? __('Order #:n saved and moved to processing.', ['n' => $o->number]) : __('Order #:n saved and ready to process.', ['n' => $o->number])));
    }

    public function update(Request $r, Order $order)
    {
        if ($order->fromMarket()) {
            OrderDesk::edit($order, $r->validate(['note' => 'nullable|string|max:500']), $r->user());

            return back()->with('ok', __('Saved.'));
        }
        $r->merge(['phone' => telefon($r->input('phone'))]);
        $d = $r->validate($this->contact($this->couriers($order)) + ['tracking' => 'nullable|string|max:60', 'note' => 'nullable|string|max:500']);
        OrderDesk::edit($order, $d, $r->user());

        return back()->with('ok', __('Saved.'));
    }

    public function tracking(Request $r, Order $order)
    {
        OrderDesk::edit($order, $r->validate(['tracking' => 'nullable|string|max:60']), $r->user());

        return back()->with('ok', __('Saved.'));
    }

    public function seller(Request $r, Order $order)
    {
        $s = $r->validate(['seller' => ['nullable', 'integer', Rule::in(Seller::choices()->keys())]])['seller'] ?? null;
        Commission::assign($order, $s ? Seller::find($s) : null, $r->user());

        return back()->with('ok', __('Saved.'));
    }

    public function rehome(Request $r, Order $order)
    {
        OrderDesk::rehome($order, $r->integer('warehouse') ?: null, $r->user());
        $o = $order->fresh('warehouse');

        return back()->with('ok', $o->warehouse ? __('Order #:n is sent from :w.', ['n' => $o->number, 'w' => $o->warehouse->name]) : __('Orderia chooses the warehouse once there is enough stock.'));
    }

    public function paid(Request $r, Order $order)
    {
        OrderDesk::confirmPaid($order, $r->user());

        return back()->with('ok', __('Payment for order #:n confirmed.', ['n' => $order->number]));
    }

    public function cancel(Request $r, Order $order)
    {
        if ($order->fromMarket() && $order->ext_status !== 'CANCELLED') {
            $why = $r->validate(['why' => ['required', Rule::in(array_keys(MarketDesk::reasons($order)))]])['why'];
            try {
                MarketDesk::cancel($order, $why, $r->user());
            } catch (MarketError $e) {
                return back()->withErrors(['market' => $e->getMessage()]);
            }

            return back()->with('ok', __('Order #:n cancelled. The stock is free again.', ['n' => $order->number]));
        }
        OrderDesk::cancel($order, $r->user(), $r->validate(['why' => 'nullable|string|max:300'])['why'] ?? null);

        return back()->with('ok', __('Order #:n cancelled. The stock is free again.', ['n' => $order->number]));
    }

    /** Satu order, order yang ditanda, atau semua yang sepadan dengan tapisan sekarang. */
    public function move(Request $r)
    {
        $r->validate(['from' => ['required', Rule::in(array_keys(Order::NEXT))]]);
        $ids = OrderPick::ids($r, self::BULK);
        $n = OrderDesk::advance($ids, $r->input('from'), $r->user());
        $say = [
            'new' => trans_choice(':n order moved to processing.|:n orders moved to processing.', $n, ['n' => number_format($n)]), 'processing' => trans_choice(':n order packed and waiting for pickup.|:n orders packed and waiting for pickup.', $n, ['n' => number_format($n)]),
            'ready' => trans_choice(':n order handed to the courier.|:n orders handed to the courier.', $n, ['n' => number_format($n)]), 'shipped' => trans_choice(':n order marked as delivered.|:n orders marked as delivered.', $n, ['n' => number_format($n)]),
        ][$r->input('from')];
        $skip = $ids->count() - $n;

        return back()->with('ok', $skip ? $say.' '.__(':n skipped because someone already moved them or they need attention.', ['n' => number_format($skip)]) : $say);
    }

    public function labels(Request $r)
    {
        $ids = OrderPick::ids($r, self::LABELS);
        $orders = Order::whereIn('id', $ids)->whereNotIn('status', Order::VOID)->with(['items.product', 'items.parts.product', 'shipment', 'warehouse'])->orderBy('id')->get();
        abort_if($orders->isEmpty(), 404);
        // Parcel yang dah ditempah mesti guna label rasmi courier.
        [$courier, $orders] = $orders->partition(fn ($o) => $o->hasLabel());
        if ($orders->isEmpty()) {
            return $courier->count() === 1 ? redirect()->route('shipments.labels', ['one' => $courier->first()->id]) : app(ShipmentController::class)->labels($r);
        }
        Order::whereIn('id', $orders->pluck('id'))->whereNull('printed_at')->update(['printed_at' => now()]);

        return view('orders.labels', ['orders' => $orders, 'courier' => $courier, 'team' => $r->user()->team, 'ei' => InvoiceLink::live()]);
    }

    public function csv(Request $r)
    {
        [$tab, $hold, $f] = OrderPick::where($r);
        $head = [__('Order'), __('Date'), __('Channel'), __('Status'), __('Name'), __('Phone'), __('Address'), __('Postcode'), __('City'), __('State'), __('Products'), __('Courier'), __('Tracking'), __('Payment'), __('Paid'), __('Products total (RM)'), __('Shipping (RM)'), __('Discount (RM)'), __('Discount code'), __('Total (RM)'), __('Refunded (RM)'), __('Warehouse'), __('Seller'), ...(Gate::check('admin') ? [__('Commission (RM)')] : [])];
        $admin = Gate::check('admin');

        return response()->streamDownload(function () use ($tab, $hold, $f, $head, $admin) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            // Excel jalankan sel yang bermula dengan = + - @ sebagai formula.
            $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
            fputcsv($out, $head, ',', '"', '');
            $m = fn ($sen) => number_format($sen / 100, 2, '.', '');
            OrderPick::find($tab, $hold, $f)->with(['items', 'warehouse', 'seller'])->withSum(['returns as refunded' => fn ($q) => $q->whereNotNull('refunded_at')], 'refund')->lazyByIdDesc(500)->each(fn ($o) => fputcsv($out, array_map($safe, [
                $o->number, $o->created_at->format('Y-m-d H:i'), $o->channelInfo()['name'], $o->statusName(), $o->name, nomborTelefon($o->phone), (string) $o->address, (string) $o->postcode, (string) $o->city, (string) $o->state,
                $o->items->map(fn ($i) => "$i->qty x $i->name".($i->variant ? " $i->variant" : ''))->implode('; '), __($o->courierInfo()['name']), (string) $o->tracking, $o->payName(),
                $o->paid_at?->format('Y-m-d H:i') ?? '', $m($o->subtotal), $m($o->shipping), $m($o->discount), (string) $o->coupon, $m($o->total), $m((int) $o->refunded), (string) $o->warehouse?->name, (string) $o->seller?->name, ...($admin ? [$m($o->commissionNow())] : []),
            ]), ',', '"', ''));
        }, 'orderia-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Courier kedai, tambah courier asal order ni walaupun kedai dah berhenti guna. */
    private function couriers(Order $o): array
    {
        return request()->user()->team->couriers() + [$o->courier => $o->courierInfo()];
    }

    private function money(): array
    {
        return ['nullable', 'numeric', 'min:0', 'max:99999'];
    }

    private function contact(array $couriers): array
    {
        return [
            'name' => 'required|string|max:100', 'phone' => ['required', 'regex:/^\d{8,15}$/'], 'email' => 'nullable|email:rfc|max:190', 'notify' => 'sometimes|boolean',
            'address' => 'nullable|string|max:300', 'postcode' => ['nullable', 'regex:/^\d{5}$/'], 'city' => 'nullable|string|max:60',
            'state' => ['nullable', Rule::in(config('orderia.states'))], 'courier' => ['required', Rule::in(array_keys($couriers))],
        ];
    }
}
