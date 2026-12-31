<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Review;
use App\Models\Shopfront;
use App\Support\ReviewDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Semakan ulasan pembeli sebelum ia keluar di kedai online. */
class ReviewController extends Controller
{
    private const TABS = ['wait' => null, 'shown' => true, 'hidden' => false];

    public function index(Request $r)
    {
        $f = Shopfront::mine();
        $q = is_string($r->input('search')) ? Str::limit(trim($r->input('search')), 80, '') : '';
        $stars = in_array($r->input('stars'), ['1', '2', '3', '4', '5'], true) ? (int) $r->input('stars') : null;
        $on = is_string($r->input('product')) && ctype_digit($r->input('product')) ? Product::find((int) $r->input('product')) : null;
        $n = Review::toBase()->selectRaw('shown, count(*) as n')->groupBy('shown')->get();
        $of = fn (?bool $v) => (int) $n->first(fn ($x) => $v === null ? $x->shown === null : $x->shown !== null && (bool) $x->shown === $v)?->n;
        $tabs = ['wait' => [__('To check'), $of(null)], 'shown' => [__('Shown'), $of(true)], 'hidden' => [__('Hidden'), $of(false)]];
        $tab = is_string($r->input('tab')) && isset($tabs[$r->input('tab')]) ? $r->input('tab') : ($on || (! $tabs['wait'][1] && $tabs['shown'][1]) ? 'shown' : 'wait');
        $rows = Review::with(['product', 'order'])->where('shown', self::TABS[$tab])->when($stars, fn ($x) => $x->where('stars', $stars))->when($on, fn ($x) => $x->where('product_id', $on->id))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereLike('text', "%$q%")->orWhereHas('product', fn ($p) => $p->whereLike('name', "%$q%")->orWhereLike('sku', "%$q%"))->orWhereHas('order', fn ($o) => $o->whereLike('name', "%$q%")->when(ctype_digit(ltrim($q, '#')), fn ($o) => $o->orWhere('number', (int) ltrim($q, '#'))))))
            // Yang paling lama menunggu disemak dulu.
            ->orderBy('sent_at', $tab === 'wait' ? 'asc' : 'desc')->orderBy('id', $tab === 'wait' ? 'asc' : 'desc')->paginate(20)->withQueryString();
        $low = Review::shown()->toBase()->selectRaw('product_id, avg(stars) as a, count(*) as n')->groupBy('product_id')->havingRaw('avg(stars) < 4')->orderByRaw('avg(stars)')->orderByDesc('n')->limit(5)->get();

        return view('reviews.index', compact('f', 'q', 'stars', 'on', 'tab', 'tabs', 'rows', 'low') + ['s' => ReviewDesk::spread(), 'barang' => Product::whereIn('id', $low->pluck('product_id'))->get()->keyBy('id')]);
    }

    public function update(Request $r, Review $review)
    {
        if ($r->has('reply')) {
            $d = $r->validate(['reply' => 'nullable|string|max:400']);
            $review->update(['reply' => trim((string) $d['reply']) ?: null]);

            return back()->with('ok', $review->reply ? __('Reply saved.') : __('Reply removed.'));
        }
        $r->validate(['shown' => 'required|boolean']);
        $review->update(['shown' => $r->boolean('shown')]);

        return back()->with('ok', $review->shown ? __('The review is now in the shop.') : __('The review is hidden.'));
    }

    /** Hanya ulasan yang ada di depan mata staf masa butang ditekan, dan belum diubah oleh pembeli selepas itu. */
    public function many(Request $r)
    {
        $d = $r->validate(['ids' => 'required|array|max:20', 'ids.*' => 'integer', 'until' => 'required|integer']);
        $all = Review::waiting()->whereIn('id', $d['ids'])->where('updated_at', '<=', now()->setTimestamp((int) $d['until']))->get();
        $all->each->update(['shown' => true]);

        return back()->with('ok', trans_choice('1 review is now in the shop.|:n reviews are now in the shop.', $all->count(), ['n' => number_format($all->count())]));
    }
}
