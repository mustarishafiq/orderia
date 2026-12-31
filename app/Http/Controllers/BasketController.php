<?php

namespace App\Http\Controllers;

use App\Models\Basket;
use App\Models\Shopfront;
use App\Support\BasketDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Senarai troli yang ditinggalkan, untuk diingatkan melalui WhatsApp. */
class BasketController extends Controller
{
    public function index(Request $r)
    {
        $f = Shopfront::mine() ?? abort(404);
        $tabs = ['wait' => [__('To remind'), Basket::waiting()->count()], 'sent' => [__('Reminded'), Basket::reminded()->count()], 'won' => [__('Bought'), Basket::won()->count()]];
        $tab = is_string($r->input('tab')) && isset($tabs[$r->input('tab')]) ? $r->input('tab') : 'wait';
        $q = is_string($r->input('search')) ? Str::limit(trim($r->input('search')), 80, '') : '';
        $n = telefon($q);
        $rows = match ($tab) {
            'wait' => Basket::waiting()->latest('seen_at'), 'sent' => Basket::reminded()->latest('reminded_at'), 'won' => Basket::won()->latest('updated_at')
        };
        $rows = $rows->with(['user', 'order'])->when($q !== '' && $tab !== 'won', fn ($x) => $x->where(fn ($w) => $w->whereLike('name', "%$q%")->when(strlen($n) > 3, fn ($p) => $p->orWhereLike('phone', "%$n%"))))->latest('id')->paginate(20)->withQueryString();

        return view('baskets.index', compact('f', 'tabs', 'tab', 'q', 'rows') + ['barang' => BasketDesk::goods($rows->getCollection()), 's' => BasketDesk::sums()]);
    }

    /** Dibuka dalam tab baru: tandakan dulu, kemudian WhatsApp dengan mesej yang dah siap ditulis. */
    public function remind(Request $r, Basket $basket)
    {
        $f = Shopfront::mine() ?? abort(404);
        // Pembeli mungkin dah order sejak senarai dibuka.
        if (! $basket->phone || $basket->order_id) {
            return redirect()->route('baskets')->with('ok', __('This buyer has already ordered.'));
        }
        BasketDesk::mark($basket, $r->user());

        return redirect()->away("https://wa.me/$basket->phone?text=".rawurlencode(BasketDesk::message($basket, $f, $r->user()->team)));
    }

    public function destroy(Basket $basket)
    {
        $basket->order_id || $basket->delete();

        return back()->with('ok', __('Removed.'));
    }
}
