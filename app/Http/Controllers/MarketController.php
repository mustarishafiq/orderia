<?php

namespace App\Http\Controllers;

use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\Product;
use App\Models\Warehouse;
use App\Support\Market\Client;
use App\Support\Market\MarketError;
use App\Support\Market\ShopifyDemo;
use App\Support\MarketDesk;
use App\Support\OrderDesk;
use App\Support\StoreDesk;
use App\Support\Sub;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Kedai marketplace yang disambung, dan padanan iklannya dengan produk. */
class MarketController extends Controller
{
    private const STATE = 'marketplace';

    public function index()
    {
        $shops = MarketShop::open()->withCount(['listings as live' => fn ($q) => $q->where('live', true), 'listings as loose' => fn ($q) => $q->where('live', true)->whereNull('product_id'), 'listings as failed' => fn ($q) => $q->where('live', true)->whereNotNull('error')])->orderBy('id')->get()
            ->sortBy(fn ($s) => $s->broken_at ? 0 : ($s->error || $s->ending() ? 1 : 2))->values();
        // Apa yang akan berubah kalau stok mula dihantar.
        $push = $shops->where('push_stock', false)->mapWithKeys(function ($s) {
            $rows = $s->listings()->stale()->with(['shop', 'product.stocks', 'product.parts.stocks'])->get();

            return [$s->id => ['n' => $rows->count(), 'zero' => $rows->filter(fn ($l) => $l->target() === 0)->count()]];
        });

        // Jualan 7 hari setiap kedai, hari ini paling hujung.
        $days = collect(range(6, 0))->mapWithKeys(fn ($n) => [today()->subDays($n)->toDateString() => 0]);
        $sales = Order::whereNotNull('market_shop_id')->whereNotIn('status', Order::VOID)->where('created_at', '>=', today()->subDays(6))->toBase()
            ->selectRaw('market_shop_id as shop, date(created_at) as day, count(*) as n, sum(total) as rm')->groupBy('shop', 'day')->get()->groupBy('shop')
            ->map(fn ($rows) => ['n' => (int) $rows->sum('n'), 'rm' => (int) $rows->sum('rm'), 'days' => $days->merge($rows->pluck('n', 'day'))->map(fn ($n) => (int) $n)->all()]);
        $arrange = Order::toArrange()->toBase()->selectRaw('market_shop_id as shop, count(*) as n')->groupBy('shop')->pluck('n', 'shop');
        // Kedai Shopify tiada langkah atur, jadi kira order yang belum diserah kepada courier.
        $own = $shops->filter->own()->modelKeys();
        $send = $own ? Order::whereIn('market_shop_id', $own)->whereIn('status', ['new', 'processing', 'ready'])->toBase()->selectRaw('market_shop_id as shop, count(*) as n')->groupBy('shop')->pluck('n', 'shop') : collect();

        return view('market.shops', ['shops' => $shops, 'push' => $push, 'loose' => self::loose(), 'sales' => $sales, 'arrange' => $arrange, 'send' => $send, 'gudang' => Warehouse::choices(), 'none' => ['n' => 0, 'rm' => 0, 'days' => $days->all()]]);
    }

    public function connect(Request $r)
    {
        $m = $r->validate(['market' => ['required', Rule::in(array_keys(Client::ALL))]])['market'];
        $api = Client::ALL[$m];
        abort_unless($api::configured(), 404);
        if ($api::demo()) {
            if ($why = $this->room($r, $m, 'demo-'.$r->user()->team_id)) {
                return back()->withErrors(['market' => $why]);
            }
            $s = $this->keep($r, $m, 'demo-'.$r->user()->team_id, ['name' => $r->user()->team->name, 'access_token' => 'demo', 'demo' => true] + ($api::OWN ? ShopifyDemo::PLACE : []));

            return $this->pull($s, __('Trial mode is on. The orders are made up.'));
        }
        // Kedai Shopify log masuk di alamatnya sendiri, jadi alamat tu kena tahu dulu.
        $at = null;
        if ($api::OWN && ! $at = $api::domain($r->validate(['domain' => 'required|string|max:200'])['domain'])) {
            throw ValidationException::withMessages(['domain' => __('Use the address that ends with myshopify.com. In Shopify, open Settings, then Domains to find it.')]);
        }
        $r->session()->put(self::STATE, [$m, $state = Str::random(40)]);

        return redirect()->away($at ? $api::loginUrl($state, $at) : $api::loginUrl($state));
    }

    /** Pelan kedai dah penuh? Menyambung semula kedai yang sama sentiasa boleh. */
    private function room(Request $r, string $market, string $id, int &$new = 0): ?string
    {
        return MarketShop::where('claim', "$market:$id")->exists() ? null : Sub::full($r->user()->team, 'shops', ++$new);
    }

    /** Marketplace hantar admin balik ke sini. $state pastikan admin ni sendiri yang mula. */
    public function callback(Request $r)
    {
        [$m, $state] = $r->session()->pull(self::STATE) ?? [null, null];
        $code = $r->query('code');
        $fail = fn (string $why) => redirect()->route('market')->withErrors(['market' => $why]);
        if (! $state || ! is_string($r->query('state')) || ! hash_equals($state, $r->query('state')) || ! is_string($code) || in_array($code, ['', 'null'], true) || strlen($code) > 2000) {
            return $fail(__('The connection was not finished. Try connecting again.'));
        }
        $new = 0;
        $free = function (string $id) use ($m, $r, &$new) {
            if (MarketShop::withoutGlobalScope('team')->where('claim', "$m:$id")->where('team_id', '!=', $r->user()->team_id)->exists()) {
                throw new MarketError(__('This :m shop is already connected to another company in Orderia.', ['m' => Client::ALL[$m]::title()]));
            }
            if ($why = $this->room($r, $m, $id, $new)) {
                throw new MarketError($why);
            }
        };
        try {
            // Satu log masuk TikTok Shop boleh membuka beberapa kedai.
            $shops = collect(Client::ALL[$m]::connect($code, $r->query(), $free))->map(fn ($d, $id) => $this->keep($r, $m, (string) $id, $d + ['demo' => false]))->values();
        } catch (MarketError $e) {
            return $fail($e->getMessage());
        }
        // Kedai besar ambil masa, jadi pusingan pertama jalan selepas halaman dihantar.
        app()->terminating(function () use ($shops) {
            app(Tenant::class)->id = $shops[0]->team_id;
            set_time_limit(600);
            foreach ($shops as $s) {
                try {
                    $s->api()->listen();
                    MarketDesk::sync($s, true);
                } catch (MarketError) {
                    // Sebabnya disimpan pada kedai dan ditunjuk di halaman.
                }
            }
        });

        return redirect()->route('market')->with('ok', __(':n is connected. Orders and products are on their way in.', ['n' => $shops->pluck('name')->join(', ')]));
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

    /** Gudang yang menghantar order kedai ni. Stok yang ditawarkan pun ikut gudang tu. */
    public function warehouse(Request $r, MarketShop $shop)
    {
        $shop->update(['warehouse_id' => Warehouse::choices()[$r->integer('warehouse')]->id ?? null]);

        return back()->with('ok', __('Saved. New orders from :n follow this choice.', ['n' => $shop->name]));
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
        $rows = Listing::shown()->with(['product.stocks', 'product.parts.stocks', 'shop'])->when($shop, fn ($x) => $x->where('market_shop_id', $shop))
            ->when($show === 'loose', fn ($x) => $x->whereNull('product_id'))->when($show === 'linked', fn ($x) => $x->whereNotNull('product_id'))->when($show === 'error', fn ($x) => $x->whereNotNull('error'))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereLike('name', "%$q%")->orWhereLike('sku', "%$q%")->orWhereLike('variant', "%$q%")))
            ->orderByRaw('product_id is not null')->orderBy('name')->orderBy('model_id')->paginate(30)->withQueryString();

        return view('market.listings', ['rows' => $rows, 'show' => $show, 'search' => $q, 'shop' => $shop, 'shops' => MarketShop::open()->orderBy('id')->get(), 'loose' => self::loose(),
            'products' => Product::where('active', true)->with('parts.stocks')->orderBy('name')->orderBy('variant')->limit(1000)->get()]);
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
            $sku = Str::upper(Str::squish(Str::limit((string) $l->sku, 57, ''))) ?: ['shopee' => 'SP-', 'tiktok' => 'TT-', 'lazada' => 'LZ-', 'shopify' => 'SF-'][$l->shop->market].($l->model_id ?: $l->item_id);
            $p = Product::firstWhere('sku', $sku);
            $p ??= DB::transaction(function () use ($l, $sku, $r) {
                $p = Product::create(['name' => Str::limit($l->name, 117), 'variant' => $l->variant ? Str::limit($l->variant, 57) : null, 'sku' => $sku, 'price' => $l->price, 'cost' => 0, 'low_at' => 0, 'grams' => min(30000, $l->grams)]);
                // Marketplace dah tolak unit untuk order yang masih menunggu, jadi tambah balik supaya baki di sini sama.
                $wait = (int) DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('listing_id', $l->id)->whereNull('product_id')->where('orders.status', 'new')->sum('qty');
                $l->stock + $wait && OrderDesk::adjust($p, $l->stock + $wait, false, $r->user(), __('Opening stock from :n', ['n' => $l->shop->name]), $l->shop->warehouse_id);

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

    private function keep(Request $r, string $market, string $ext, array $d): MarketShop
    {
        $s = MarketShop::firstOrNew(['market' => $market, 'ext' => $ext]);
        // Lokasi yang kedai dah pilih kekal bila disambung semula.
        if (isset($d['places'][$s->place])) {
            unset($d['place']);
        }
        $s->fill($d + ['relogin_at' => null, 'user_id' => $r->user()->id, 'claim' => "$market:$ext", 'broken_at' => null, 'error' => null]);
        $s->since ??= now();
        $s->save();
        $s->own() && StoreDesk::resume($s);

        return $s;
    }
}
