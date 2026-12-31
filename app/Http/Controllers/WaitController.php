<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Shopfront;
use App\Models\Wait;
use App\Support\WaitDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Pembeli yang menunggu stok, untuk diberitahu melalui WhatsApp. */
class WaitController extends Controller
{
    public function index(Request $r)
    {
        $f = Shopfront::mine() ?? abort(404);
        $ready = WaitDesk::ready();
        $scope = [
            'ready' => fn () => Wait::waiting()->whereIn('product_id', $ready), 'short' => fn () => Wait::waiting()->whereNotIn('product_id', $ready),
            'told' => fn () => Wait::told(), 'won' => fn () => Wait::won(),
        ];
        $names = ['ready' => __('In stock'), 'short' => __('Sold out'), 'told' => __('Told'), 'won' => __('Bought')];
        $tabs = array_map(fn ($k) => [$names[$k], $scope[$k]()->count()], array_combine(array_keys($names), array_keys($names)));
        $tab = is_string($r->input('tab')) && isset($tabs[$r->input('tab')]) ? $r->input('tab') : ($ready || ! $tabs['short'][1] ? 'ready' : 'short');
        $q = is_string($r->input('search')) ? Str::limit(trim($r->input('search')), 80, '') : '';
        // Yang belum ada stok ditunjuk ikut produk, supaya nampak apa yang paling ramai tunggu.
        if ($tab === 'short') {
            $rows = $scope['short']()->selectRaw('product_id, count(*) as n, min(asked_at) as first')->when($q !== '', fn ($x) => $x->whereHas('product', fn ($p) => $p->search($q)))
                ->groupBy('product_id')->orderByDesc('n')->orderBy('first')->with('product')->paginate(20)->withQueryString();
        } else {
            $n = telefon($q);
            $rows = $scope[$tab]()->with(['product.parts.stocks', 'user', 'order'])->when($q !== '' && $tab !== 'won', fn ($x) => $x->where(fn ($w) => $w->whereLike('name', "%$q%")->orWhereHas('product', fn ($p) => $p->search($q))->when(strlen($n) > 3, fn ($p) => $p->orWhereLike('phone', "%$n%"))));
            $rows = ($tab === 'ready' ? $rows->orderBy(Product::select('name')->whereColumn('products.id', 'waits.product_id'))->orderBy('product_id')->orderBy('asked_at')->orderBy('id') : $rows->latest($tab === 'told' ? 'told_at' : 'updated_at')->latest('id'))->paginate(20)->withQueryString();
        }
        $many = $tab === 'ready' ? $scope['ready']()->toBase()->selectRaw('product_id, count(*) as n')->groupBy('product_id')->pluck('n', 'product_id') : [];

        return view('waits.index', compact('f', 'tabs', 'tab', 'q', 'rows', 'many'));
    }

    /** Dibuka dalam tab baru: tandakan dulu, kemudian WhatsApp dengan mesej yang dah siap ditulis. */
    public function tell(Request $r, Wait $wait)
    {
        $f = Shopfront::mine() ?? abort(404);
        // Pembeli mungkin dah order sejak senarai dibuka.
        if (! $wait->phone || $wait->order_id) {
            return redirect()->route('waits')->with('ok', __('This buyer has already ordered.'));
        }
        if ($wait->told_at === null && ! in_array($wait->product_id, WaitDesk::ready(), true)) {
            return redirect()->route('waits')->withErrors(['wait' => __('This product is sold out again, so nobody was told.')]);
        }
        WaitDesk::mark($wait, $r->user());

        return redirect()->away("https://wa.me/$wait->phone?text=".rawurlencode(WaitDesk::message($wait, $f, $r->user()->team)));
    }

    public function destroy(Wait $wait)
    {
        $wait->order_id || $wait->delete();

        return back()->with('ok', __('Removed.'));
    }
}
