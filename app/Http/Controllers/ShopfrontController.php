<?php

namespace App\Http\Controllers;

use App\Models\GatewayLink;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shopfront;
use App\Support\Hours;
use App\Support\Photos;
use App\Support\ShopDesk;
use App\Support\Trail;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Tetapan kedai online, dari dalam Orderia. */
class ShopfrontController extends Controller
{
    public function show(Request $r)
    {
        $t = $r->user()->team;
        $f = Shopfront::mine() ?? new Shopfront(['slug' => ShopDesk::suggest($t->name)]);
        $sold = Order::where('from_shop', true)->where('status', '!=', 'cancelled')->where('created_at', '>=', today()->subDays(29));

        return view('shopfront.show', ['jam' => Hours::of($t), 'gerbang' => GatewayLink::mine(), 'f' => $f, 't' => $t, 'kurang' => ShopDesk::lacks($f, $t), 'hantar' => array_diff_key($t->couriers(), ['self' => 1]) !== [],
            'order' => (clone $sold)->count(), 'jual' => (int) $sold->sum('total'), 'resit' => Order::where('status', 'new')->whereNotNull('proof')->whereNull('paid_at')->count(),
            'ada' => ShopDesk::shown()->count(), 'semua' => Product::where('active', true)->count(), 'contoh' => ShopDesk::shown()->orderBy('name')->limit(5)->get()]);
    }

    public function save(Request $r)
    {
        $f = Shopfront::mine() ?? new Shopfront;
        $r->merge(['slug' => Str::lower(trim((string) $r->input('slug'))), 'bank_account' => preg_replace('/[\s-]+/', '', (string) $r->input('bank_account')) ?: null]);
        $d = $r->validate([
            'slug' => ['required', 'string', 'min:3', 'max:30', 'regex:/^'.Shopfront::SLUG.'$/', Rule::unique('shopfronts', 'slug')->ignore($f->id)],
            'intro' => 'nullable|string|max:200', 'banner' => Photos::RULES,
            'bank_name' => 'nullable|required_with:bank|string|max:60', 'bank_account' => ['nullable', 'required_with:bank', 'regex:/^\d{6,20}$/'], 'bank_holder' => 'nullable|required_with:bank|string|max:100',
        ], ['slug.regex' => __('Use small letters, numbers and dashes only, for example kedai-saya.'), 'slug.unique' => __('This address is already taken. Try another one.'),
            'bank_name.required_with' => __('Fill in the bank account buyers should pay to.'), 'bank_account.required_with' => __('Fill in the bank account buyers should pay to.'), 'bank_holder.required_with' => __('Fill in the bank account buyers should pay to.')]);
        $old = $f->banner;
        $new = Photos::store($r->file('banner'), 1600);
        unset($d['banner']);
        $f->fill($d + array_combine($k = ['cod', 'bank', 'online', 'deliver', 'pickup', 'reviews', 'baskets', 'waits'], array_map($r->boolean(...), $k)));
        if ($new || $r->boolean('no_banner')) {
            $f->banner = $new;
        }
        $f->save();
        // Suis yang tak boleh ditekan tak dihantar, jadi pilihan lama dikekalkan.
        if (($h = Hours::of($t = $r->user()->team))->on && $h->shop !== $r->boolean('hours')) {
            Hours::save($t, ['shop' => $r->boolean('hours')]);
        }
        $f->banner !== $old && Photos::drop($old);
        // Tetapan baru mungkin menyebabkan kedai tak boleh terima order lagi.
        if ($f->open && $why = ShopDesk::lacks($f, $r->user()->team)) {
            $f->update(['open' => false]);

            return back()->withErrors(['open' => __('Saved, but the shop is now closed. :why', ['why' => $why])]);
        }

        return back()->with('ok', __('Saved.'));
    }

    public function flip(Request $r)
    {
        $f = Shopfront::mine() ?? abort(404);
        $on = $r->boolean('open');
        if ($on && $why = ShopDesk::lacks($f, $r->user()->team)) {
            return back()->withErrors(['open' => $why]);
        }
        $f->update(['open' => $on]);

        return back()->with('ok', $on ? __('Your shop is open. Share the link with your buyers.') : __('Your shop is closed. Buyers can still see the orders they made.'));
    }

    public function products(Request $r)
    {
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';
        $tab = in_array($r->input('tab'), ['shown', 'hidden'], true) ? $r->input('tab') : 'all';
        $all = fn () => Product::where('active', true);

        return view('shopfront.products', ['search' => $q, 'tab' => $tab, 'f' => Shopfront::mine(), 'kategori' => $all()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'products' => $all()->with(['parts.stocks', 'stocks'])->when($tab !== 'all', fn ($x) => $x->where('shop', $tab === 'shown'))->search($q)->orderBy('name')->orderBy('variant')->paginate(30)->withQueryString(),
            'tabs' => ['all' => [__('All'), $all()->count()], 'shown' => [__('In the shop'), $all()->where('shop', true)->count()], 'hidden' => [__('Hidden'), $all()->where('shop', false)->count()]]]);
    }

    public function one(Request $r, Product $product)
    {
        if ($r->boolean('flip')) {
            $product->update(['shop' => $r->boolean('shop')]);

            return back()->with('ok', $product->shop ? __(':p is now in the shop.', ['p' => $product->name]) : __(':p is hidden from the shop.', ['p' => $product->name]));
        }
        $r->merge(['category' => Str::squish((string) $r->input('category')) ?: null]);
        $product->update($r->validate(['category' => 'nullable|string|max:40', 'about' => 'nullable|string|max:1000']));

        return back()->with('ok', __('Saved.'));
    }

    public function all(Request $r)
    {
        $on = $r->boolean('shop');
        Product::where('active', true)->update(['shop' => $on]);
        Trail::note('product', 'product', $on ? 'shown' : 'hidden');

        return back()->with('ok', $on ? __('All products are now in the shop.') : __('All products are hidden from the shop.'));
    }

    public function poster(Request $r)
    {
        $f = Shopfront::mine() ?? abort(404);

        return view('shopfront.poster', ['f' => $f, 'team' => $r->user()->team]);
    }
}
