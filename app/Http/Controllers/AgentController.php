<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Support\AutoDesk;
use App\Support\BuyerDesk;
use App\Support\Commission;
use App\Support\OrderDesk;
use App\Support\PayDesk;
use App\Support\PriceDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Halaman ejen luar. Semua yang dibaca di sini bermula daripada rekod penjual ejen tu sendiri. */
class AgentController extends Controller
{
    private const TABS = ['all' => null, 'open' => ['new', 'processing', 'ready', 'shipped'], 'done' => ['done'], 'off' => Order::VOID];

    public function home()
    {
        $s = $this->me();
        $m = Commission::month(null);

        return view('my.home', ['s' => $s, 'n' => $this->counts(), 'team' => request()->user()->team, 'f' => Commission::figures($m, $m->copy()->addMonth(), $s->id)[$s->id] ?? (object) ['n' => 0, 'sales' => 0, 'commission' => 0, 'ready' => 0, 'waiting' => 0],
            'fix' => $this->orders()->where('status', 'new')->where('hold', 'address')->count(), 'orders' => $this->orders()->with('items.product')->orderByDesc('id')->limit(6)->get(),
            'payouts' => $s->payouts()->orderByDesc('paid_on')->orderByDesc('id')->limit(4)->get()]);
    }

    /** Bilangan order bagi setiap tab. */
    private function counts(): array
    {
        $by = $this->orders()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return array_map(fn ($in) => $in ? (int) $by->only($in)->sum() : (int) $by->sum(), self::TABS);
    }

    public function index(Request $r)
    {
        $tab = is_string($r->input('tab')) && array_key_exists($r->input('tab'), self::TABS) ? $r->input('tab') : 'all';
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';
        $fix = fn ($w) => $w->where('status', 'new')->where('hold', 'address');
        $n = $this->counts() + ['fix' => $fix($this->orders())->count()];
        $tab = $r->input('tab') === 'fix' && $n['fix'] ? 'fix' : $tab;

        return view('my.orders', ['tab' => $tab, 'search' => $q, 'n' => $n,
            'orders' => $this->orders()->when($tab === 'fix', $fix)->when(self::TABS[$tab] ?? null, fn ($w, $in) => $w->whereIn('status', $in))->filter(['search' => $q])->with('items.product')->orderByDesc('id')->paginate(25)->withQueryString()]);
    }

    public function show(Order $order)
    {
        $this->own($order);

        return view('my.show', ['gerbang' => PayDesk::offered(), 'o' => $order->load('items.product', 'items.parts.product', 'shipment', 'returns'), 'team' => request()->user()->team]);
    }

    public function create(Request $r)
    {
        $t = $r->user()->team;
        $products = $this->goods()->limit(1000)->get();

        return view('my.create', ['gerbang' => PayDesk::offered(), 's' => $this->me(), 'team' => $t, 'plan' => BuyerDesk::plan($t), 'products' => $products, 'harga' => PriceDesk::steps($products), 'kod' => PriceDesk::hasCodes(), 'channels' => $this->channels(), 'couriers' => $t->couriers(), 'auto' => AutoDesk::rules($t)->isNotEmpty()]);
    }

    /** Harga, kos pos dan diskaun datang daripada kedai. Apa-apa yang dihantar oleh ejen untuk medan tu tak dibaca. */
    public function store(Request $r)
    {
        $r->merge(['phone' => telefon($r->input('phone')), 'qty' => array_filter((array) $r->input('qty'), fn ($n) => (string) $n !== '' && (string) $n !== '0')]);
        $couriers = $r->user()->team->couriers();
        $d = $r->validate($this->contact() + [
            'courier' => ['required', Rule::in(array_keys($couriers + ['auto' => 1]))], 'channel' => ['required', Rule::in(array_keys($this->channels()))],
            // "Dah bayar" hanya boleh disahkan oleh kedai, sebab komisen dibayar selepas duit masuk.
            'pay' => ['required', Rule::in(PayDesk::offered() ? ['cod', ...Order::OWES] : ['cod', 'bank'])], 'token' => 'required|string|max:64|not_regex:/:/', 'coupon' => 'nullable|string|max:40', 'qty' => 'required|array|max:100', 'qty.*' => 'integer|min:1|max:9999',
        ], ['qty.required' => __('Choose at least one product.')]);
        $d = ['seller_id' => $this->me()->id, 'warehouse_id' => null, 'discount' => 0, 'shipping' => $couriers[$d['courier']]['fee'] ?? null, 'notify' => $r->boolean('notify', true)] + $d;
        $o = OrderDesk::create($d, array_map('intval', $d['qty']), $r->user());
        $this->own($o);

        return redirect()->route('my.show', $o)->with('ok', $o->hold === 'address' ? __('Order #:n saved. Complete the address so the shop can send it.', ['n' => $o->number]) : __('Order #:n sent to the shop.', ['n' => $o->number]));
    }

    public function update(Request $r, Order $order)
    {
        $this->own($order);
        $r->merge(['phone' => telefon($r->input('phone'))]);
        OrderDesk::edit($order, $r->validate($this->contact()), $r->user());

        return back()->with('ok', __('Saved.'));
    }

    public function cancel(Request $r, Order $order)
    {
        $this->own($order);
        OrderDesk::cancel($order, $r->user(), $r->validate(['why' => 'nullable|string|max:300'])['why'] ?? null);

        return back()->with('ok', __('Order #:n cancelled.', ['n' => $order->number]));
    }

    public function products(Request $r)
    {
        $q = is_string($r->input('search')) ? Str::limit(trim($r->input('search')), 80, '') : '';

        $list = $this->goods()->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereLike('name', "%$q%")->orWhereLike('variant', "%$q%")->orWhereLike('sku', "%$q%")))->paginate(48)->withQueryString();

        return view('my.products', ['s' => $this->me(), 'team' => $r->user()->team, 'search' => $q,
            'products' => $list, 'harga' => PriceDesk::steps($list->getCollection())]);
    }

    private ?Seller $seller = null;

    private function me(): Seller
    {
        return $this->seller ??= Seller::mine(request()->user()) ?? abort(404);
    }

    private function orders()
    {
        return Order::where('seller_id', $this->me()->id);
    }

    private function own(Order $o): void
    {
        abort_unless($o->seller_id === $this->me()->id, 404);
    }

    private function goods()
    {
        return Product::where('active', true)->with('parts.stocks')->orderBy('name')->orderBy('variant');
    }

    private function channels(): array
    {
        // Kaunter kedai tak berkaitan dengan ejen luar.
        return array_filter(config('orderia.channels'), fn ($x, $k) => $x['manual'] && $k !== 'walkin', ARRAY_FILTER_USE_BOTH);
    }

    private function contact(): array
    {
        return [
            'name' => 'required|string|max:100', 'phone' => ['required', 'regex:/^\d{8,15}$/'], 'email' => 'nullable|email:rfc|max:190', 'note' => 'nullable|string|max:500',
            'address' => 'nullable|string|max:300', 'postcode' => ['nullable', 'regex:/^\d{5}$/'], 'city' => 'nullable|string|max:60', 'state' => ['nullable', Rule::in(config('orderia.states'))],
        ];
    }
}
