<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMove;
use App\Support\OrderDesk;
use App\Support\Photos;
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
        return view('products.stock', $this->rows($r, true));
    }

    private function rows(Request $r, bool $rak = false): array
    {
        $tab = in_array($r->input('tab'), ['low', 'out', 'bundle', 'off'], true) ? $r->input('tab') : 'all';
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';
        $live = fn () => Product::where('active', true)->when($rak, fn ($x) => $x->physical());
        $sets = $rak ? 0 : $live()->where('bundle', true)->count();

        return [
            'tab' => $tab, 'search' => $q,
            'products' => Product::with('parts')->where('active', $tab !== 'off')->when($rak, fn ($x) => $x->physical())->when($tab === 'bundle', fn ($x) => $x->where('bundle', true))->level($tab)->search($q)->orderBy('name')->orderBy('variant')->paginate(30)->withQueryString(),
            'tabs' => ['all' => [__('All'), $live()->count()], 'low' => [__('Low stock'), $live()->level('low')->count()], 'out' => [__('Out of stock'), $live()->level('out')->count()]]
                + ($sets || $tab === 'bundle' ? ['bundle' => [__('Bundles'), $sets]] : [])
                + ($r->user()->isAdmin() ? ['off' => [__('Not sold'), Product::where('active', false)->count()]] : []),
        ];
    }

    public function history(Request $r)
    {
        $p = $r->integer('product') ? Product::find($r->integer('product')) : null;

        return view('products.history', ['p' => $p, 'moves' => StockMove::with(['product', 'user', 'order', 'purchase'])->when($p, fn ($q) => $q->where('product_id', $p->id))->orderByDesc('id')->simplePaginate(40)->withQueryString()]);
    }

    public function store(Request $r)
    {
        $d = self::fields($r) + $r->validate(['on_hand' => 'nullable|integer|min:0|max:9999999']);
        $n = (int) ($d['on_hand'] ?? 0);
        unset($d['on_hand']);
        $d['photo'] = Photos::store($r->file('photo'), 640);
        $p = DB::transaction(function () use ($d, $n, $r) {
            $p = Product::create($d);
            $n && OrderDesk::adjust($p, $n, false, $r->user(), __('Opening stock'));

            return $p;
        });

        return redirect()->route('products')->with('ok', __(':p added.', ['p' => $p->name]));
    }

    public function update(Request $r, Product $product)
    {
        abort_if($product->bundle, 404);
        $d = self::fields($r, $product) + ['active' => $r->boolean('active')];
        unset($d['photo']);
        $old = $product->photo;
        if ($new = Photos::store($r->file('photo'), 640)) {
            $d['photo'] = $new;
        }
        $product->update($d);
        $new && Photos::drop($old);

        return back()->with('ok', __('Saved.'));
    }

    public function adjust(Request $r, Product $product)
    {
        abort_if($product->bundle, 404);
        $d = $r->validate(['kind' => 'required|in:in,out,count', 'qty' => ['required', 'integer', $r->input('kind') === 'count' ? 'min:0' : 'min:1', 'max:9999999'], 'note' => 'nullable|string|max:200']);
        $n = (int) $d['qty'];
        $freed = OrderDesk::adjust($product, $d['kind'] === 'out' ? -$n : $n, $d['kind'] === 'count', $r->user(), $d['note'] ?? null);
        $say = __('Stock for :p is now :n.', ['p' => $product->name, 'n' => number_format($product->fresh()->on_hand)]);

        return back()->with('ok', $freed ? $say.' '.__(':n waiting orders now have enough stock.', ['n' => number_format($freed)]) : $say);
    }

    public static function fields(Request $r, ?Product $p = null): array
    {
        $r->merge(['sku' => Str::upper(Str::squish((string) $r->input('sku')))]);
        $r->merge(array_map(fn ($v) => Str::squish((string) $v) ?: null, ['barcode' => Str::upper((string) $r->input('barcode')), 'shelf' => $r->input('shelf')]));
        // Kod yang sama pada dua produk akan mengelirukan masa pack.
        $other = fn (string $col) => Rule::unique('products', $col)->where('team_id', $r->user()->team_id)->ignore($p?->id);
        $d = $r->validate([
            'name' => 'required|string|max:120', 'variant' => 'nullable|string|max:60',
            'sku' => ['required', 'string', 'max:60', $other('sku'), $other('barcode')],
            'barcode' => ['nullable', 'string', 'max:60', $other('barcode'), $other('sku')], 'shelf' => 'nullable|string|max:30',
            'price' => 'required|numeric|min:0|max:999999', 'cost' => 'nullable|numeric|min:0|max:999999',
            'low_at' => 'nullable|integer|min:0|max:9999999', 'grams' => 'nullable|integer|min:0|max:30000', 'photo' => Photos::RULES,
        ], ['sku.unique' => __('This SKU is already used by another product.'), 'barcode.unique' => __('This barcode is already used by another product.')]);

        return ['price' => sen($d['price']), 'cost' => sen($d['cost'] ?? 0), 'low_at' => (int) ($d['low_at'] ?? 0), 'grams' => (int) ($d['grams'] ?? 0)] + $d;
    }
}
