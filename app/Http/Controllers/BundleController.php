<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Warehouse;
use App\Support\Photos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Bundle ialah produk yang dijual sekali harga, tapi stoknya datang daripada barang di dalamnya. */
class BundleController extends Controller
{
    /** Jenis barang paling banyak dalam satu bundle. */
    private const MAX = 30;

    public function create()
    {
        return $this->form(new Product(['bundle' => true]));
    }

    public function store(Request $r)
    {
        $d = ProductController::fields($r);
        unset($d['shelf']);
        $parts = $this->parts($r);
        $d['photo'] = Photos::store($r->file('photo'), 640);
        $p = DB::transaction(function () use ($d, $parts) {
            $p = Product::create(['bundle' => true, 'cost' => 0] + $d);
            $p->parts()->sync($parts);

            return $p;
        });

        return redirect()->route('products', ['tab' => 'bundle'])->with('ok', __(':p added.', ['p' => $p->name]));
    }

    public function edit(Product $product)
    {
        abort_unless($product->bundle, 404);

        return $this->form($product->load('parts.stocks'));
    }

    public function update(Request $r, Product $product)
    {
        abort_unless($product->bundle, 404);
        $d = ProductController::fields($r, $product) + ['active' => $r->boolean('active')];
        $parts = $this->parts($r);
        unset($d['photo'], $d['cost'], $d['shelf']);
        $old = $product->photo;
        if ($new = Photos::store($r->file('photo'), 640)) {
            $d['photo'] = $new;
        }
        DB::transaction(function () use ($product, $d, $parts) {
            $product->update($d);
            $product->parts()->sync($parts);
        });
        $new && Photos::drop($old);

        return redirect()->route('products', ['tab' => 'bundle'])->with('ok', __('Saved.'));
    }

    private function form(Product $p)
    {
        return view('products.bundle', ['p' => $p, 'products' => Product::physical()->where(fn ($q) => $q->where('active', true)->orWhereIn('id', $p->exists ? $p->parts->modelKeys() : []))->with('stocks')->orderBy('name')->orderBy('variant')->limit(2000)->get(), 'gudang' => Warehouse::open()->pluck('id')]);
    }

    /** @return array<int,array{qty:int}> */
    private function parts(Request $r): array
    {
        $d = $r->validate(['parts' => 'required|array|max:'.self::MAX, 'parts.*' => 'required|integer|min:1|max:999'],
            ['parts.required' => __('Choose what goes into the bundle.'), 'parts.max' => __('A bundle can hold up to :n different products.', ['n' => self::MAX])])['parts'];
        // Satu unit satu jenis barang bukan bundle. Bundle dalam bundle pun tak dibenarkan.
        if (array_sum($d) < 2) {
            throw ValidationException::withMessages(['parts' => __('A bundle needs at least two units.')]);
        }
        if (Product::physical()->whereIn('id', array_keys($d))->count() !== count($d)) {
            throw ValidationException::withMessages(['parts' => __('One of the products is no longer sold. Choose again.')]);
        }

        return array_map(fn ($n) => ['qty' => (int) $n], $d);
    }
}
