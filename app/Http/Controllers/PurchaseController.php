<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\PurchaseDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PurchaseController extends Controller
{
    private const MONEY = 'numeric|min:0|max:999999';

    /** Cadangan yang dipaparkan sekali. Lebih daripada ni muncul selepas yang teratas dipesan. */
    private const SHOW = 200;

    public function index(Request $r)
    {
        $admin = $r->user()->isAdmin();
        $tabs = $admin ? ['need', 'draft', 'coming', 'done', 'all'] : ['coming', 'done'];
        $tab = in_array($r->input('tab'), $tabs, true) ? $r->input('tab') : $tabs[0];
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';
        $needs = $admin ? PurchaseDesk::needs() : collect();
        $n = Purchase::toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $bil = ['need' => $needs->count(), 'draft' => $n['draft'] ?? 0, 'coming' => ($n['ordered'] ?? 0) + ($n['partial'] ?? 0), 'done' => $n['done'] ?? 0, 'all' => $n->sum()];
        $names = ['need' => __('To buy'), 'draft' => __('Drafts'), 'coming' => __('On the way'), 'done' => __('Finished'), 'all' => __('All')];
        $x = ['tab' => $tab, 'search' => $q, 'tabs' => array_map(fn ($k) => [$names[$k], $bil[$k]], array_combine($tabs, $tabs)), 'admin' => $admin];
        if ($tab === 'need') {
            return view('purchases.need', $x + ['groups' => $needs->take(self::SHOW)->groupBy(fn ($x) => $x->p->supplier_id ?? 0), 'more' => max(0, $needs->count() - self::SHOW), 'suppliers' => Supplier::where('active', true)->orderBy('name')->get()->keyBy('id')]);
        }
        $list = Purchase::with(['supplier', 'items.product'])->tab($tab)->search($q);
        $tab === 'coming' ? $list->orderBy('expect_on')->orderBy('id') : $list->orderByDesc('id');

        return view('purchases.index', $x + ['list' => $list->paginate(25)->withQueryString()]);
    }

    /** Dari cadangan beli terus jadi draf, supaya boleh disemak sebelum dipesan. */
    public function pick(Request $r)
    {
        $d = $r->validate(['supplier_id' => 'nullable|integer', 'ids' => 'required|array|max:'.self::SHOW, 'ids.*' => 'integer', 'qty' => 'array'], ['ids.required' => __('Choose at least one product.')]);
        $costs = PurchaseDesk::lastCosts($d['ids']);
        $lines = Product::physical()->where('active', true)->whereIn('id', $d['ids'])->get()->mapWithKeys(fn ($p) => [$p->id => ['qty' => min(999999, max(1, (int) ($d['qty'][$p->id] ?? 1))), 'cost' => $costs[$p->id] ?? $p->cost]])->all();
        $p = PurchaseDesk::save(null, ['supplier_id' => $d['supplier_id'] ?? null], $lines, $r->user());

        return redirect()->route('purchases.edit', $p)->with('ok', __('Draft :n saved. Check the prices, then order.', ['n' => $p->code()]));
    }

    public function create(Request $r)
    {
        return $this->form(new Purchase(['supplier_id' => $r->integer('supplier') ?: null]));
    }

    public function edit(Purchase $purchase)
    {
        return $purchase->canEdit() ? $this->form($purchase->load('items')) : redirect()->route('purchases.show', $purchase);
    }

    public function store(Request $r)
    {
        return $this->put($r, null);
    }

    public function update(Request $r, Purchase $purchase)
    {
        return $this->put($r, $purchase);
    }

    public function show(Purchase $purchase)
    {
        return view('purchases.show', ['p' => $purchase->load(['supplier', 'user', 'items.product', 'receipts.user', 'receipts.warehouse', 'warehouse']), 'gudang' => Warehouse::choices(), 'admin' => request()->user()->isAdmin()]);
    }

    public function sheet(Purchase $purchase)
    {
        return view('purchases.print', ['p' => $purchase->load(['supplier', 'items.product', 'warehouse']), 'team' => request()->user()->team]);
    }

    public function order(Purchase $purchase)
    {
        PurchaseDesk::order($purchase);

        return redirect()->route('purchases.show', $purchase)->with('ok', __(':n marked as ordered. Receive the goods here when they arrive.', ['n' => $purchase->code()]));
    }

    public function receive(Request $r, Purchase $purchase)
    {
        $d = $r->validate(['token' => 'required|string|max:64', 'warehouse' => 'nullable|integer', 'note' => 'nullable|string|max:200', 'good' => 'required|array', 'good.*' => 'nullable|integer|min:0|max:999999', 'damaged' => 'array', 'damaged.*' => 'nullable|integer|min:0|max:999999']);
        $seen = [];
        foreach ($d['good'] as $id => $n) {
            $seen[(int) $id] = ['good' => (int) $n, 'damaged' => (int) ($d['damaged'][$id] ?? 0)];
        }
        $freed = PurchaseDesk::receive($purchase, $seen, $d['token'], $d['note'] ?? null, $r->user(), $r->integer('warehouse') ?: null);
        $say = $purchase->fresh()->status === 'done' ? __('Everything arrived. The stock is updated.') : __('Goods received. The stock is updated.');

        return redirect()->route('purchases.show', $purchase)->with('ok', $freed ? $say.' '.__(':n waiting orders now have enough stock.', ['n' => number_format($freed)]) : $say);
    }

    public function close(Purchase $purchase)
    {
        PurchaseDesk::close($purchase);

        return back()->with('ok', __(':n closed.', ['n' => $purchase->code()]));
    }

    public function cancel(Purchase $purchase)
    {
        PurchaseDesk::cancel($purchase);

        return back()->with('ok', __(':n cancelled.', ['n' => $purchase->code()]));
    }

    public function pay(Request $r, Purchase $purchase)
    {
        $d = $r->validate(['amount' => 'required|numeric|min:0|max:99999999', 'ref' => 'nullable|string|max:100']);
        PurchaseDesk::pay($purchase, sen($d['amount']), $d['ref'] ?? null);

        return back()->with('ok', __('Payment saved.'));
    }

    public function unpay(Purchase $purchase)
    {
        PurchaseDesk::pay($purchase, null);

        return back()->with('ok', __('Payment undone.'));
    }

    private function form(Purchase $p)
    {
        $last = PurchaseDesk::lastCosts();
        $products = Product::physical()->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $p->items->pluck('product_id')))->orderBy('name')->orderBy('variant')->limit(2000)->get();

        return view('purchases.form', ['p' => $p, 'products' => $products->each(fn ($x) => $x->buy = $last[$x->id] ?? $x->cost), 'suppliers' => Supplier::where('active', true)->orWhere('id', $p->supplier_id)->orderBy('name')->get(), 'gudang' => Warehouse::choices()]);
    }

    private function put(Request $r, ?Purchase $p)
    {
        $go = $r->input('then') === 'order' && $p?->status !== 'ordered';
        $d = $r->validate([
            'supplier_id' => [$go || $p?->status === 'ordered' ? 'required' : 'nullable', 'integer'], 'expect_on' => 'nullable|date_format:Y-m-d|after:2000-01-01|before:2100-01-01', 'shipping' => 'nullable|'.self::MONEY,
            'warehouse' => ['nullable', 'integer', Rule::in(Warehouse::choices()->keys())], 'note' => 'nullable|string|max:500', 'token' => 'required|string|max:64', 'items' => 'required|array|max:300', 'items.*.qty' => 'required|integer|min:1|max:999999', 'items.*.cost' => 'required|'.self::MONEY,
        ], ['supplier_id.required' => __('Choose a supplier.'), 'items.required' => __('Choose at least one product.'), 'items.*.qty.min' => __('Enter at least 1 unit for every product.')]);
        $lines = [];
        foreach ($d['items'] as $id => $l) {
            $lines[(int) $id] = ['qty' => (int) $l['qty'], 'cost' => sen($l['cost'])];
        }
        $p = PurchaseDesk::save($p, ['warehouse_id' => $d['warehouse'] ?? $p?->warehouse_id, 'shipping' => sen($d['shipping'] ?? 0), 'recost' => $r->boolean('recost'), 'expect_on' => $d['expect_on'] ?? null] + ($p ? array_diff_key($d, ['token' => 1]) : $d), $lines, $r->user());
        if ($go && $p->status === 'draft') {
            return $this->order($p);
        }

        return redirect()->route('purchases.show', $p)->with('ok', __('Saved.'));
    }
}
