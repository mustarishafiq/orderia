<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Support\OrderDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    private const TABS = ['new', 'processing', 'ready', 'shipped', 'done', 'returned', 'hold', 'cancelled', 'all'];

    /** Had sekali tekan. Lebih daripada ni kena tekan sekali lagi. */
    private const BULK = 2000;

    public const LABELS = 300;

    public function index(Request $r)
    {
        [$tab, $hold, $f] = $this->where($r);
        $orders = $this->find($tab, $hold, $f)->with('items.product')->paginate(25)->withQueryString();
        if ($orders->isEmpty() && $orders->currentPage() > 1) {
            return redirect($orders->url($orders->lastPage()));
        }

        return view('orders.index', ['orders' => $orders, 'tab' => $tab, 'hold' => $hold, 'f' => $f, 'couriers' => config('orderia.couriers')]);
    }

    public function show(Order $order)
    {
        return view('orders.show', ['o' => $order->load(['items.product', 'events.user', 'customer', 'returns', 'payout']), 'couriers' => $this->couriers($order)]);
    }

    public function create(Request $r)
    {
        $c = $r->integer('customer') ? Customer::find($r->integer('customer')) : null;

        return view('orders.create', [
            'c' => $c, 'products' => Product::where('active', true)->orderBy('name')->orderBy('variant')->limit(1000)->get(),
            'channels' => array_filter(config('orderia.channels'), fn ($x) => $x['manual']), 'couriers' => $r->user()->team->couriers(),
        ]);
    }

    public function store(Request $r)
    {
        $r->merge(['phone' => telefon($r->input('phone')), 'qty' => array_filter((array) $r->input('qty'), fn ($n) => (string) $n !== '' && (string) $n !== '0')]);
        $couriers = $r->user()->team->couriers();
        $d = $r->validate($this->contact($couriers) + [
            'channel' => ['required', Rule::in(array_keys(array_filter(config('orderia.channels'), fn ($x) => $x['manual'])))],
            'pay' => ['required', Rule::in(Order::PAY)], 'token' => 'required|string|max:64',
            'shipping' => $this->money(), 'discount' => $this->money(), 'note' => 'nullable|string|max:500',
            'qty' => 'required|array|max:100', 'qty.*' => 'integer|min:1|max:9999',
        ], ['qty.required' => __('Choose at least one product.')]);
        $d['shipping'] = isset($d['shipping']) ? sen($d['shipping']) : $couriers[$d['courier']]['fee'];
        $d['discount'] = sen($d['discount'] ?? 0);
        $o = OrderDesk::create($d, array_map('intval', $d['qty']), $r->user());

        return redirect()->route('orders.show', $o)->with('ok', $o->hold
            ? __('Order #:n saved. It needs attention: :why.', ['n' => $o->number, 'why' => Str::lcfirst(Order::holdNames()[$o->hold])])
            : __('Order #:n saved and ready to process.', ['n' => $o->number]));
    }

    public function update(Request $r, Order $order)
    {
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

    public function paid(Request $r, Order $order)
    {
        OrderDesk::confirmPaid($order, $r->user());

        return back()->with('ok', __('Payment for order #:n confirmed.', ['n' => $order->number]));
    }

    public function cancel(Request $r, Order $order)
    {
        OrderDesk::cancel($order, $r->user(), $r->validate(['why' => 'nullable|string|max:300'])['why'] ?? null);

        return back()->with('ok', __('Order #:n cancelled. The stock is free again.', ['n' => $order->number]));
    }

    /** Satu order, order yang ditanda, atau semua yang sepadan dengan tapisan sekarang. */
    public function move(Request $r)
    {
        $r->validate(['from' => ['required', Rule::in(array_keys(Order::NEXT))]]);
        $ids = $this->chosen($r, self::BULK);
        $n = OrderDesk::advance($ids, $r->input('from'), $r->user());
        $say = [
            'new' => __(':n orders moved to processing.', ['n' => number_format($n)]), 'processing' => __(':n orders packed and waiting for pickup.', ['n' => number_format($n)]),
            'ready' => __(':n orders handed to the courier.', ['n' => number_format($n)]), 'shipped' => __(':n orders marked as delivered.', ['n' => number_format($n)]),
        ][$r->input('from')];
        $skip = $ids->count() - $n;

        return back()->with('ok', $skip ? $say.' '.__(':n skipped because someone already moved them or they need attention.', ['n' => number_format($skip)]) : $say);
    }

    public function labels(Request $r)
    {
        $ids = $this->chosen($r, self::LABELS);
        $orders = Order::whereIn('id', $ids)->whereNotIn('status', Order::VOID)->with('items')->orderBy('id')->get();
        abort_if($orders->isEmpty(), 404);
        Order::whereIn('id', $orders->pluck('id'))->whereNull('printed_at')->update(['printed_at' => now()]);

        return view('orders.labels', ['orders' => $orders, 'team' => $r->user()->team]);
    }

    public function csv(Request $r)
    {
        [$tab, $hold, $f] = $this->where($r);
        $head = [__('Order'), __('Date'), __('Channel'), __('Status'), __('Name'), __('Phone'), __('Address'), __('Postcode'), __('City'), __('State'), __('Products'), __('Courier'), __('Tracking'), __('Payment'), __('Paid'), __('Products total (RM)'), __('Shipping (RM)'), __('Discount (RM)'), __('Total (RM)'), __('Refunded (RM)')];

        return response()->streamDownload(function () use ($tab, $hold, $f, $head) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            // Excel jalankan sel yang bermula dengan = + - @ sebagai formula.
            $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
            fputcsv($out, $head, ',', '"', '');
            $m = fn ($sen) => number_format($sen / 100, 2, '.', '');
            $this->find($tab, $hold, $f)->with('items')->withSum(['returns as refunded' => fn ($q) => $q->whereNotNull('refunded_at')], 'refund')->lazyByIdDesc(500)->each(fn ($o) => fputcsv($out, array_map($safe, [
                $o->number, $o->created_at->format('Y-m-d H:i'), $o->channelInfo()['name'], $o->statusName(), $o->name, nomborTelefon($o->phone), (string) $o->address, (string) $o->postcode, (string) $o->city, (string) $o->state,
                $o->items->map(fn ($i) => "$i->qty x $i->name".($i->variant ? " $i->variant" : ''))->implode('; '), __($o->courierInfo()['name']), (string) $o->tracking, Order::payNames()[$o->pay],
                $o->paid_at?->format('Y-m-d H:i') ?? '', $m($o->subtotal), $m($o->shipping), $m($o->discount), $m($o->total), $m((int) $o->refunded),
            ]), ',', '"', ''));
        }, 'orderia-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function chosen(Request $r, int $max)
    {
        if ($r->integer('one')) {
            return collect([$r->integer('one')]);
        }
        if ($r->boolean('all')) {
            [$tab, $hold, $f] = $this->where($r);

            return $this->find($tab, $hold, $f)->reorder('id')->limit($max)->pluck('id');
        }
        $r->validate(['ids' => 'required|array|max:'.$max, 'ids.*' => 'integer'], ['ids.required' => __('Tick at least one order.')]);

        return collect($r->input('ids'))->map(fn ($i) => (int) $i)->unique()->values();
    }

    private function where(Request $r): array
    {
        $tab = in_array($r->input('tab'), self::TABS, true) ? $r->input('tab') : 'new';
        $hold = $tab === 'hold' && isset(Order::holdNames()[$r->input('hold')]) ? $r->input('hold') : null;
        $f = ['search' => Str::limit(is_string($r->input('search')) ? $r->input('search') : '', 80, '')];
        foreach (['channel' => config('orderia.channels'), 'courier' => config('orderia.couriers'), 'pay' => Order::payNames()] as $k => $ok) {
            $f[$k] = is_string($r->input($k)) && isset($ok[$r->input($k)]) ? $r->input($k) : null;
        }

        return [$tab, $hold, $f];
    }

    private function find(string $tab, ?string $hold, array $f)
    {
        return Order::tab($tab, $hold)->filter($f)->orderByDesc('id');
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
            'name' => 'required|string|max:100', 'phone' => ['required', 'regex:/^\d{8,15}$/'],
            'address' => 'nullable|string|max:300', 'postcode' => ['nullable', 'regex:/^\d{5}$/'], 'city' => 'nullable|string|max:60',
            'state' => ['nullable', Rule::in(config('orderia.states'))], 'courier' => ['required', Rule::in(array_keys($couriers))],
        ];
    }
}
