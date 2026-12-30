<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMove;
use App\Models\TransferItem;
use App\Models\Warehouse;
use App\Support\OrderDesk;
use App\Support\Photos;
use App\Support\StockDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $r)
    {
        return view('products.index', $this->rows($r));
    }

    public function stock(Request $r)
    {
        $here = Warehouse::here($r);

        return view('products.stock', $this->rows($r, true, $here) + ['gudang' => Warehouse::choices(), 'here' => $here]);
    }

    private function rows(Request $r, bool $rak = false, ?Warehouse $here = null): array
    {
        $tab = in_array($r->input('tab'), ['low', 'out', 'bundle', 'off'], true) ? $r->input('tab') : 'all';
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';
        $from = fn () => $here ? Product::at($here->id) : Product::query();
        $live = fn () => $from()->where('active', true)->when($rak, fn ($x) => $x->physical());
        $sets = $rak ? 0 : $live()->where('bundle', true)->count();

        return [
            'tab' => $tab, 'search' => $q,
            'products' => $from()->with($here ? [] : ['parts.stocks', 'stocks'])->where('active', $tab !== 'off')->when($rak, fn ($x) => $x->physical())->when($tab === 'bundle', fn ($x) => $x->where('bundle', true))->level($tab)->search($q)->orderBy('name')->orderBy('variant')->paginate(30)->withQueryString(), 'pilihan' => Warehouse::choices(),
            'tabs' => ['all' => [__('All'), $live()->count()], 'low' => [__('Low stock'), $live()->level('low')->count()], 'out' => [__('Out of stock'), $live()->level('out')->count()]]
                + ($sets || $tab === 'bundle' ? ['bundle' => [__('Bundles'), $sets]] : [])
                + ($r->user()->isAdmin() ? ['off' => [__('Not sold'), Product::where('active', false)->count()]] : []),
        ];
    }

    public function history(Request $r)
    {
        $p = $r->integer('product') ? Product::find($r->integer('product')) : null;

        return view('products.history', ['p' => $p, 'gudang' => Warehouse::count() > 1, 'moves' => StockMove::with(['product', 'user', 'order', 'purchase', 'warehouse', 'transfer'])->when($p, fn ($q) => $q->where('product_id', $p->id))->orderByDesc('id')->simplePaginate(40)->withQueryString()]);
    }

    /** Satu produk di setiap gudang. */
    public function place(Product $product)
    {
        abort_if($product->bundle, 404);
        $product->load('stocks');

        return view('products.place', ['p' => $product, 'gudang' => Warehouse::open()->get(), 'jalan' => TransferItem::where('product_id', $product->id)->join('transfers as t', 't.id', '=', 'transfer_id')->where('t.status', 'sent')->groupBy('t.to_id')->selectRaw('t.to_id, sum(qty) as n')->toBase()->pluck('n', 't.to_id'),
            'moves' => StockMove::with(['user', 'order', 'purchase', 'warehouse', 'transfer'])->where('product_id', $product->id)->orderByDesc('id')->limit(10)->get()]);
    }

    public function shelf(Request $r, Product $product)
    {
        abort_if($product->bundle, 404);
        $r->merge(['shelf' => Str::squish((string) $r->input('shelf')) ?: null]);
        $d = $r->validate(['warehouse' => 'required|integer', 'shelf' => 'nullable|string|max:30']);
        StockDesk::shelf($product, Warehouse::findOrFail($d['warehouse'])->id, $d['shelf']);

        return back()->with('ok', __('Saved.'));
    }

    public function store(Request $r)
    {
        $d = self::fields($r) + $r->validate(['on_hand' => 'nullable|integer|min:0|max:9999999', 'warehouse' => 'nullable|integer']);
        $w = Warehouse::pick($r->integer('warehouse') ?: null)->id;
        $shelf = $d['shelf'] ?? null;
        $n = (int) ($d['on_hand'] ?? 0);
        unset($d['on_hand'], $d['warehouse'], $d['shelf']);
        $d['photo'] = Photos::store($r->file('photo'), 640);
        $p = DB::transaction(function () use ($d, $n, $r, $w, $shelf) {
            $p = Product::create($d);
            $shelf && StockDesk::shelf($p, $w, $shelf);
            $n && OrderDesk::adjust($p, $n, false, $r->user(), __('Opening stock'), $w);

            return $p;
        });

        return redirect()->route('products')->with('ok', __(':p added.', ['p' => $p->name]));
    }

    public function update(Request $r, Product $product)
    {
        abort_if($product->bundle, 404);
        $d = self::fields($r, $product) + ['active' => $r->boolean('active')];
        $shelf = $d['shelf'] ?? null;
        unset($d['photo'], $d['shelf']);
        $old = $product->photo;
        if ($new = Photos::store($r->file('photo'), 640)) {
            $d['photo'] = $new;
        }
        $product->update($d);
        // Dengan banyak gudang, rak ditulis pada skrin stok.
        $r->has('shelf') && Warehouse::choices()->isEmpty() && StockDesk::shelf($product, Warehouse::main()->id, $shelf);
        $new && Photos::drop($old);

        return back()->with('ok', __('Saved.'));
    }

    public function adjust(Request $r, Product $product)
    {
        abort_if($product->bundle, 404);
        $d = $r->validate(['kind' => 'required|in:in,out,count', 'qty' => ['required', 'integer', $r->input('kind') === 'count' ? 'min:0' : 'min:1', 'max:9999999'], 'note' => 'nullable|string|max:200', 'warehouse' => 'nullable|integer']);
        $w = Warehouse::pick($r->integer('warehouse') ?: null);
        $n = (int) $d['qty'];
        $freed = OrderDesk::adjust($product, $d['kind'] === 'out' ? -$n : $n, $d['kind'] === 'count', $r->user(), $d['note'] ?? null, $w->id);
        $say = __('Stock for :p is now :n.', ['p' => $product->name, 'n' => number_format($product->stocks()->where('warehouse_id', $w->id)->value('on_hand') ?? 0)]);

        return back()->with('ok', $freed ? $say.' '.__(':n waiting orders now have enough stock.', ['n' => number_format($freed)]) : $say);
    }

    public static function fields(Request $r, ?Product $p = null): array
    {
        $r->merge(['sku' => Str::upper(Str::squish((string) $r->input('sku')))]);
        $r->merge(array_map(fn ($v) => Str::squish((string) $v) ?: null, ['barcode' => Str::upper((string) $r->input('barcode')), 'shelf' => $r->input('shelf')] + ($r->has('category') ? ['category' => $r->input('category')] : [])));
        // Kod yang sama pada dua produk akan mengelirukan masa pack.
        $other = fn (string $col) => Rule::unique('products', $col)->where('team_id', $r->user()->team_id)->ignore($p?->id);
        $d = $r->validate([
            'name' => 'required|string|max:120', 'variant' => 'nullable|string|max:60',
            'sku' => ['required', 'string', 'max:60', $other('sku'), $other('barcode')],
            'barcode' => ['nullable', 'string', 'max:60', $other('barcode'), $other('sku')], 'shelf' => 'nullable|string|max:30',
            'price' => 'required|numeric|min:0|max:999999', 'cost' => 'nullable|numeric|min:0|max:999999',
            'low_at' => 'nullable|integer|min:0|max:9999999', 'grams' => 'nullable|integer|min:0|max:30000', 'photo' => Photos::RULES,
            'category' => 'nullable|string|max:40', 'about' => 'nullable|string|max:1000',
        ], ['sku.unique' => __('This SKU is already used by another product.'), 'barcode.unique' => __('This barcode is already used by another product.')]);

        return ($r->has('shop') ? ['shop' => $r->boolean('shop')] : []) + ['price' => sen($d['price']), 'cost' => sen($d['cost'] ?? 0), 'low_at' => (int) ($d['low_at'] ?? 0), 'grams' => (int) ($d['grams'] ?? 0)] + $d;
    }
}
