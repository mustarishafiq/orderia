<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Product;
use App\Support\Market\MarketError;
use App\Support\Market\Shopee;
use App\Support\MarketDesk;
use App\Support\OrderDesk;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Kedai marketplace yang disambung, dan padanan iklannya dengan produk. */
class MarketController extends Controller
{
    private const STATE = 'shopee';

    public function index()
    {
        $shops = MarketShop::on()->withCount(['listings as live' => fn ($q) => $q->where('live', true), 'listings as loose' => fn ($q) => $q->where('live', true)->whereNull('product_id'), 'listings as failed' => fn ($q) => $q->where('live', true)->whereNotNull('error')])->orderBy('id')->get();
        // Apa yang akan berubah kalau stok mula dihantar.
        $push = $shops->where('push_stock', false)->mapWithKeys(function ($s) {
            $rows = $s->listings()->stale()->with('product')->get();

            return [$s->id => ['n' => $rows->count(), 'zero' => $rows->filter(fn ($l) => $l->product->free() <= 0)->count()]];
        });

        return view('market.shops', ['shops' => $shops, 'push' => $push, 'loose' => self::loose()]);
    }

    public function connect(Request $r)
    {
        abort_unless(Shopee::configured(), 404);
        if (Shopee::demo()) {
            $s = $this->keep($r, 'demo-'.$r->user()->team_id, ['name' => $r->user()->team->name, 'access_token' => 'demo', 'demo' => true]);

            return $this->pull($s, __('Trial mode is on. The orders are made up.'));
        }
        $r->session()->put(self::STATE, $state = Str::random(40));

        return redirect()->away(Shopee::loginUrl($state));
    }

    /** Shopee hantar admin balik ke sini. $state pastikan admin ni sendiri yang mula. */
    public function callback(Request $r)
    {
        $state = $r->session()->pull(self::STATE);
        $code = $r->query('code');
        $id = $r->query('shop_id');
        $fail = fn (string $why) => redirect()->route('market')->withErrors(['market' => $why]);
        if (! $state || ! is_string($r->query('state')) || ! hash_equals($state, $r->query('state')) || ! is_string($code) || strlen($code) > 2000) {
            return $fail(__('The connection was not finished. Try connecting again.'));
        }
        if (! is_string($id) || ! preg_match('/^\d{1,20}$/', $id)) {
            return $fail(__('Connect with the seller account of one shop, not a main account.'));
        }
        if (MarketShop::withoutGlobalScope('team')->where('claim', "shopee:$id")->where('team_id', '!=', $r->user()->team_id)->exists()) {
            return $fail(__('This Shopee shop is already connected to another company in Orderia.'));
        }
        try {
            $s = $this->keep($r, $id, Shopee::exchange($code, (int) $id) + ['name' => "Shopee $id", 'demo' => false]);
            $s->update(['name' => Str::limit((new Shopee($s))->name(), 110) ?: $s->name]);
        } catch (MarketError $e) {
            return $fail($e->getMessage());
        }
        // Kedai besar ambil masa, jadi pusingan pertama jalan selepas halaman dihantar.
        app()->terminating(function () use ($s) {
            app(Tenant::class)->id = $s->team_id;
            try {
                set_time_limit(600);
                MarketDesk::sync($s, true);
            } catch (MarketError) {
                // Sebabnya disimpan pada kedai dan ditunjuk di halaman.
            }
        });

        return redirect()->route('market')->with('ok', __(':n is connected. Orders and products are on their way in.', ['n' => $s->name]));
    }

    public function sync(MarketShop $shop)
    {
        return $this->pull($shop);
    }

    public function stock(Request $r, MarketShop $shop)
    {
        $shop->update(['push_stock' => $r->boolean('on')]);

        return $r->boolean('on') ? $this->pull($shop, __('Orderia now keeps the stock at :n up to date.', ['n' => $shop->name])) : back()->with('ok', __('Orderia no longer changes the stock at :n.', ['n' => $shop->name]));
    }

    public function disconnect(MarketShop $shop)
    {
        MarketDesk::off($shop);

        return redirect()->route('market')->with('ok', __(':n is disconnected. Its orders stay in Orderia.', ['n' => $shop->name]));
    }

    public function listings(Request $r)
    {
        $show = in_array($r->input('show'), ['loose', 'linked', 'error'], true) ? $r->input('show') : 'all';
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';
        $shop = $r->integer('shop') ?: null;
        $rows = Listing::shown()->with(['product', 'shop'])->when($shop, fn ($x) => $x->where('market_shop_id', $shop))
            ->when($show === 'loose', fn ($x) => $x->whereNull('product_id'))->when($show === 'linked', fn ($x) => $x->whereNotNull('product_id'))->when($show === 'error', fn ($x) => $x->whereNotNull('error'))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereLike('name', "%$q%")->orWhereLike('sku', "%$q%")->orWhereLike('variant', "%$q%")))
            ->orderByRaw('product_id is not null')->orderBy('name')->orderBy('model_id')->paginate(30)->withQueryString();

        return view('market.listings', ['rows' => $rows, 'show' => $show, 'search' => $q, 'shop' => $shop, 'shops' => MarketShop::on()->orderBy('id')->get(), 'loose' => self::loose(),
            'products' => Product::where('active', true)->orderBy('name')->orderBy('variant')->limit(1000)->get()]);
    }

    public function link(Request $r, Listing $listing)
    {
        $d = $r->validate(['product' => 'nullable|integer']);
        $p = empty($d['product']) ? null : Product::findOrFail($d['product']);
        $n = MarketDesk::link($listing, $p);

        return back()->with('ok', ! $p ? __('No longer matched. New orders for it will wait until you match it again.') : (__('Matched with :p.', ['p' => trim("$p->name $p->variant")]).($n ? ' '.trans_choice(':n waiting order can move on.|:n waiting orders can move on.', $n, ['n' => number_format($n)]) : '')));
    }

    /** Cipta produk daripada iklan yang belum dipadan. Tanpa id bermaksud semua. */
    public function make(Request $r)
    {
        $d = $r->validate(['id' => 'nullable|integer']);
        $made = 0;
        foreach (Listing::shown()->with('shop')->whereNull('product_id')->when($d['id'] ?? null, fn ($q, $id) => $q->whereKey($id))->orderBy('id')->limit(500)->get() as $l) {
            $sku = Str::upper(Str::squish(Str::limit((string) $l->sku, 57, ''))) ?: 'SP-'.($l->model_id ?: $l->item_id);
            $p = Product::firstWhere('sku', $sku);
            $p ??= DB::transaction(function () use ($l, $sku, $r) {
                $p = Product::create(['name' => Str::limit($l->name, 117), 'variant' => $l->variant ? Str::limit($l->variant, 57) : null, 'sku' => $sku, 'price' => $l->price, 'cost' => 0, 'low_at' => 0, 'grams' => min(30000, $l->grams)]);
                // Marketplace dah tolak unit untuk order yang masih menunggu, jadi tambah balik supaya baki di sini sama.
                $wait = (int) DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('listing_id', $l->id)->whereNull('product_id')->where('orders.status', 'new')->sum('qty');
                $l->stock + $wait && OrderDesk::adjust($p, $l->stock + $wait, false, $r->user(), __('Opening stock from :n', ['n' => $l->shop->name]));

                return $p;
            });
            MarketDesk::link($l, $p);
            $made++;
        }

        return back()->with('ok', trans_choice(':n product created.|:n products created.', $made, ['n' => number_format($made)]).' '.__('Add the cost and photo in Products.'));
    }

    /** Iklan yang masih menunggu dipadan. */
    public static function loose(): int
    {
        return Listing::shown()->whereNull('product_id')->count();
    }

    private function pull(MarketShop $s, string $say = '')
    {
        set_time_limit(300);
        try {
            $n = MarketDesk::sync($s, true);
        } catch (MarketError $e) {
            return redirect()->route('market')->withErrors(['market' => $e->getMessage()]);
        }

        return redirect()->route('market')->with('ok', trim($say.' '.($n ? trans_choice(':n order updated.|:n orders updated.', $n, ['n' => number_format($n)]) : __('Everything is up to date.'))));
    }

    private function keep(Request $r, string $ext, array $d): MarketShop
    {
        $s = MarketShop::firstOrNew(['market' => 'shopee', 'ext' => $ext]);
        $s->fill($d + ['user_id' => $r->user()->id, 'claim' => "shopee:$ext", 'broken_at' => null, 'error' => null]);
        $s->since ??= now();
        $s->save();

        return $s;
    }
}
