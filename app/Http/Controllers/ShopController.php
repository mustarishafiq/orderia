<?php

namespace App\Http\Controllers;

use App\Models\Basket;
use App\Models\InvoiceLink;
use App\Models\Order;
use App\Models\Review;
use App\Models\Shopfront;
use App\Models\Team;
use App\Models\User;
use App\Models\Wait;
use App\Support\AutoDesk;
use App\Support\BasketDesk;
use App\Support\InvoiceAsk;
use App\Support\OrderDesk;
use App\Support\PayDesk;
use App\Support\Photos;
use App\Support\PointDesk;
use App\Support\PriceDesk;
use App\Support\ReviewDesk;
use App\Support\ShopDesk;
use App\Support\Sub;
use App\Support\Tenant;
use App\Support\WaitDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Kedai online yang pembeli nampak. Tiada akaun, tiada log masuk. Lihat ShopDesk untuk kiraannya. */
class ShopController extends Controller
{
    private const PER = 24;

    public function index(Request $r, string $slug)
    {
        [$f, $t] = $this->enter($r, $slug);
        if (! $this->seen($r, $f)) {
            return $this->page('shop.closed', compact('f', 't'), 404);
        }
        $q = is_string($r->input('search')) ? Str::limit(trim($r->input('search')), 80, '') : '';
        $k = is_string($r->input('category')) ? $r->input('category') : '';
        $kategori = ShopDesk::shown()->whereNotNull('category')->distinct()->orderBy('category')->limit(30)->pluck('category');
        $products = ShopDesk::shown()->with(['parts.stocks', 'stocks'])->when($kategori->contains($k), fn ($x) => $x->where('category', $k))
            // Carian pembeli tak menyentuh SKU, barcode dan rak.
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->whereLike('name', "%$q%")->orWhereLike('variant', "%$q%")->orWhereLike('category', "%$q%")))
            ->orderBy('name')->orderBy('variant')->paginate(self::PER)->withQueryString();

        return $this->page('shop.index', $this->cartInfo($r) + compact('f', 't', 'products', 'q', 'k', 'kategori') + ['harga' => PriceDesk::steps($products->getCollection()), 'nilai' => $f->reviews ? ReviewDesk::scores($products->modelKeys()) : [], 'muka' => ShopDesk::shown()->whereNotNull('photo')->orderBy('id')->limit(3)->get()]);
    }

    public function item(Request $r, string $slug, string $item)
    {
        [$f, $t] = $this->enter($r, $slug);
        if (! $this->seen($r, $f)) {
            return $this->page('shop.closed', compact('f', 't'), 404);
        }
        $with = ['parts.stocks', 'stocks'];
        $p = ShopDesk::shown()->with($with)->findOrFail((int) $item);
        $lain = ShopDesk::shown()->with($with)->whereKeyNot($p->id)->when($p->category, fn ($q, $c) => $q->orderByRaw('case when category = ? then 0 else 1 end', [$c]))->orderBy('name')->limit(4)->get();

        return $this->page('shop.item', $this->cartInfo($r) + compact('f', 't', 'p', 'lain') + ['tunggu' => ($w = $r->session()->get(self::asked($f).$p->id)) ? Wait::waiting()->where('key', $w)->first() : null, 'harga' => PriceDesk::steps($lain->concat([$p])), 'nilai' => $f->reviews ? ReviewDesk::scores($lain->modelKeys()) : [], 'bintang' => $f->reviews ? ReviewDesk::spread($p->id) : ['n' => 0],
            'ulasan' => $f->reviews ? Review::shown()->where('product_id', $p->id)->latest('sent_at')->latest('id')->paginate(6)->fragment('reviews') : null]);
    }

    /** add menambah, qty menetapkan bilangan. */
    public function cart(Request $r, string $slug)
    {
        [$f] = $this->enter($r, $slug);
        abort_unless($this->seen($r, $f), 404);
        $was = ShopDesk::cart($r);
        $want = $was;
        foreach ($this->numbers($r->input('add')) as $id => $n) {
            $want[$id] = min(ShopDesk::UNITS, ($want[$id] ?? 0) + $n);
        }
        if (is_array($r->input('qty'))) {
            $want = $this->numbers($r->input('qty')) + $want;
        }
        $now = ShopDesk::keep($r, $want);
        // Pembeli patut tahu bila bilangan yang dia mahu tak sampai.
        $cut = collect($want)->filter(fn ($n, $id) => $n > ($now[$id] ?? 0))->keys()->first();
        $say = null;
        if ($cut) {
            $p = ShopDesk::shown()->with(['parts.stocks', 'stocks'])->find($cut);
            $say = match (true) {
                ! $p => __('That product is no longer sold here.'),
                ShopDesk::most($p) === 0 => __(':p is sold out.', ['p' => $p->name]),
                count($now) >= ShopDesk::LINES && ! isset($now[$cut]) => __('The cart is full. Send this order first.'),
                default => __('Only :n of :p left.', ['n' => ShopDesk::most($p), 'p' => $p->name]),
            };
        }
        if ($r->expectsJson()) {
            return response()->json(['n' => array_sum($now), 'total' => ShopDesk::sub($now), 'qty' => (object) $now, 'say' => $say]);
        }

        return $say ? back()->withErrors(['qty' => $say]) : back()->with('ok', __('Added to your cart.'));
    }

    public function checkout(Request $r, string $slug)
    {
        [$f, $t] = $this->enter($r, $slug);
        if (! $this->seen($r, $f)) {
            return $this->page('shop.closed', compact('f', 't'), 404);
        }
        $was = ShopDesk::cart($r);
        $qty = ShopDesk::keep($r, $was);
        $lines = ShopDesk::lines($qty);

        return $this->page('shop.checkout', compact('f', 't', 'qty', 'lines') + ['isi' => $r->session()->get(self::typed($f), []), 'ingat' => $f->baskets && $f->open && ! $this->staff($r, $f), 'harga' => PriceDesk::steps($lines), 'kod' => PriceDesk::hasCodes(), 'mata' => PointDesk::prefs($t), 'hantar' => ShopDesk::delivers($f, $t), 'ubah' => $was != $qty, 'n' => array_sum($qty), 'jumlah' => ShopDesk::sub($qty)]);
    }

    public function buy(Request $r, string $slug)
    {
        [$f, $t] = $this->enter($r, $slug);
        abort_unless($f->open, 404);
        // Medan ni disorok daripada orang. Hanya bot yang mengisinya.
        if ($r->filled('website')) {
            return redirect()->route('shop', $slug);
        }
        $qty = $this->numbers($r->input('qty'));
        ShopDesk::keep($r, $qty);
        $r->merge(['phone' => telefon(is_string($r->input('phone')) ? $r->input('phone') : ''), 'qty' => $qty]);
        $ways = array_keys(array_filter(['auto' => ShopDesk::delivers($f, $t), 'self' => $f->pickup]));
        $need = $r->input('courier') === 'self' ? 'nullable' : 'required';
        $d = $r->validate([
            'name' => 'required|string|max:100', 'phone' => ['required', 'regex:/^\d{8,15}$/'], 'email' => [$r->input('pay') === 'online' && PayDesk::offered()?->kind === 'chip' ? 'required' : 'nullable', 'email:rfc', 'max:190'], 'note' => 'nullable|string|max:300',
            'courier' => ['required', Rule::in($ways)], 'pay' => ['required', Rule::in($f->pays())],
            'address' => [$need, 'string', 'max:300'], 'postcode' => [$need, 'regex:/^\d{5}$/'], 'city' => [$need, 'string', 'max:60'], 'state' => [$need, Rule::in(config('orderia.states'))],
            'coupon' => 'nullable|string|max:40', 'expected' => 'required|integer|min:0', 'token' => ['required', 'regex:/^[A-Za-z0-9]{32,64}$/'], 'qty' => 'required|array|max:'.ShopDesk::LINES, 'qty.*' => 'integer|min:1|max:'.ShopDesk::UNITS,
        ], ['qty.required' => __('Your cart is empty.'), 'email.required' => __('Enter your email. The payment receipt is sent there.')]);
        if (ShopDesk::shown()->whereIn('id', array_keys($qty))->count() !== count($qty)) {
            throw ValidationException::withMessages(['qty' => __('One of the products is no longer sold. Check your cart again.')]);
        }
        $o = ShopDesk::buy(['expected' => (int) $d['expected']] + $d, $qty);
        ShopDesk::forget($r);
        $r->session()->forget(self::typed($f));

        if ($o->pay === 'online' && ! $o->paid_at) {
            try {
                return redirect()->away(PayDesk::start($o));
            } catch (ValidationException $e) {
                // Order dah selamat disimpan. Pembeli boleh cuba bayar semula dari halaman order.
                return redirect(ShopDesk::link($o, $f))->withErrors($e->errors());
            }
        }

        return redirect(ShopDesk::link($o, $f));
    }

    /**
     * Troli yang nombor telefonnya dah diisi. Tanpa sesi, supaya permintaan yang lambat tak menghidupkan
     * semula troli yang baru sahaja jadi order. Jawapannya sentiasa sama, jadi ia tak memberitahu apa-apa.
     */
    public function keep(Request $r, string $slug)
    {
        [$f] = $this->enter($r, $slug);
        $text = fn (string $k) => is_string($r->input($k)) ? $r->input($k) : '';
        $form = $text('token');
        if ($f->open && $f->baskets && preg_match('/^[A-Za-z0-9]{32,64}$/', $form) && ! $r->filled('website')) {
            $qty = array_slice($this->numbers($r->input('qty')), 0, ShopDesk::LINES, true);
            $r->boolean('remind') && $qty
                ? BasketDesk::keep($form, telefon(substr($text('phone'), 0, 25)), $text('name'), $qty, array_key_exists($text('lang'), config('app.locales')) ? $text('lang') : config('app.locale'))
                : BasketDesk::forget($form);
        }

        return response()->noContent();
    }

    /** Pautan dalam mesej peringatan: isi semula troli dan sambung di halaman bayar. */
    public function basket(Request $r, string $slug, string $key)
    {
        [$f] = $this->enter($r, $slug);
        $b = Basket::where('key', $key)->whereNull('order_id')->first();
        if (! $b || ! $f->open) {
            return redirect()->route('shop', $slug);
        }
        ShopDesk::keep($r, ShopDesk::cart($r) + $b->items);
        $r->session()->put(self::typed($f), ['name' => $b->name, 'phone' => $b->phone]);

        return redirect()->route('shop.checkout', $slug);
    }

    /** Minta diberitahu bila produk yang habis ada stok semula. */
    public function wait(Request $r, string $slug, string $item)
    {
        [$f, $t] = $this->enter($r, $slug);
        $p = ShopDesk::shown()->with('parts.stocks')->findOrFail((int) $item);
        abort_unless($f->open && $f->waits, 404);
        $back = redirect()->route('shop.item', [$slug, $p->id]);
        // Medan ni disorok daripada orang. Hanya bot yang mengisinya. Stok pula mungkin dah masuk sejak halaman dibuka.
        if ($r->filled('website') || ShopDesk::most($p) > 0) {
            return $back;
        }
        $r->merge(['phone' => telefon(is_string($r->input('phone')) ? $r->input('phone') : '')]);
        $d = $r->validate(['phone' => ['required', 'regex:/^\d{10,15}$/'], 'name' => 'nullable|string|max:100']);
        $w = WaitDesk::ask($p, $d['phone'], $d['name'] ?? null, app()->getLocale());
        if (! $w) {
            return $back->withErrors(['phone' => __('Too many requests today. Try again tomorrow.')]);
        }
        $r->session()->put(self::asked($f).$p->id, $w->key);

        return $back;
    }

    public function unwait(Request $r, string $slug, string $item)
    {
        [$f] = $this->enter($r, $slug);
        $k = $r->session()->pull(self::asked($f).(int) $item);
        $k && Wait::where('key', $k)->whereNull('order_id')->delete();

        return redirect()->route('shop.item', [$slug, (int) $item]);
    }

    private static function asked(Shopfront $f): string
    {
        return "tunggu.$f->team_id.";
    }

    private static function typed(Shopfront $f): string
    {
        return "isi.$f->team_id";
    }

    /** Caj pos untuk alamat yang sedang diisi. Nama peraturan kedai tak ditunjukkan. */
    public function shipping(Request $r, string $slug)
    {
        [$f, $t] = $this->enter($r, $slug);
        abort_unless($this->seen($r, $f) && ShopDesk::delivers($f, $t), 404);
        $state = in_array($r->input('state'), config('orderia.states'), true) ? $r->input('state') : null;
        $x = ShopDesk::fee($t, array_intersect_key($q = $this->numbers($r->input('qty')), ShopDesk::lines($q)->keyBy('id')->all()), $state, in_array($r->input('pay'), $f->pays(), true) ? $r->input('pay') : 'cod');

        return response()->json($x ? ['name' => __($t->couriers()[$x['courier']]['name']), 'fee' => $x['fee'], 'why' => ''] : ['name' => '', 'fee' => null, 'why' => '']);
    }

    public function code(Request $r, string $slug)
    {
        [$f] = $this->enter($r, $slug);
        abort_unless($this->seen($r, $f), 404);
        // Nombor telefon tak dibandingkan di sini, supaya orang tak boleh menyemak siapa yang pernah membeli.
        $c = PriceDesk::coupon($r->input('code'), null, null, false) ?? throw ValidationException::withMessages(['coupon' => __('Type the code first.')]);

        return response()->json(['code' => $c->code, 'kind' => $c->off_kind, 'value' => $c->off_value, 'min' => $c->min_spend, 'max' => $c->max_off, 'phone' => false, 'text' => __(':x off', ['x' => $c->offText()])]);
    }

    /** Kekal terbuka walaupun kedai ditutup, sebab pembeli masih perlu melihat order dia. */
    public function order(Request $r, string $slug, string $number, string $key)
    {
        [$f, $t] = $this->enter($r, $slug);
        $o = $this->find($number, $key)->load(['items.product', 'shipment', 'warehouse', 'reviews']);
        $l = InvoiceLink::live();
        $had = AutoDesk::prefs($t)['cancel'];

        return PayController::page($this->page('shop.order', compact('f', 't', 'o') + ['ulas' => ReviewDesk::open($o, $f), 'mata' => PointDesk::card($o, $t), 'k' => ShopDesk::says($o), 'invois' => $l?->ask && ! in_array($o->status, Order::VOID, true) ? InvoiceAsk::url($l, $o) : null,
            'sebelum' => $had['on'] && $o->status === 'new' && $o->pay === 'bank' && ! $o->paid_at && ! $o->proof ? $o->created_at->copy()->addDays($had['days']) : null]), $r, $o);
    }

    /** Resit pindahan bank daripada pembeli. */
    public function proof(Request $r, string $slug, string $number, string $key)
    {
        [$f] = $this->enter($r, $slug);
        $o = $this->find($number, $key);
        $r->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:max_width=6000,max_height=6000']], ['photo.required' => __('Choose a picture of the receipt first.')]);
        if (! $o->wantsProof()) {
            throw ValidationException::withMessages(['photo' => __('This order no longer needs a receipt.')]);
        }
        $new = Photos::store($r->file('photo'), 1600);
        $old = DB::transaction(function () use ($o, $new) {
            $o = Order::lockForUpdate()->find($o->id);
            $old = $o->proof;
            $o->update(['proof' => $new, 'proof_at' => now()]);
            OrderDesk::log($o->id, null, 'proof');

            return $old;
        });
        Photos::drop($old);

        return redirect(ShopDesk::link($o, $f))->with('ok', __('Receipt sent. The shop will check it.'));
    }

    /** Pembeli menukar mata kepada kod, atau memulangkan kod yang belum digunakan. */
    public function points(Request $r, string $slug, string $number, string $key)
    {
        [$f, $t] = $this->enter($r, $slug);
        $o = $this->find($number, $key);
        $m = PointDesk::card($o, $t);
        abort_unless($m && $m->done, 404);
        $back = redirect(ShopDesk::link($o, $f).'#points');
        try {
            if ($r->filled('undo')) {
                PointDesk::undo($m->codes->firstWhere('id', $r->integer('undo')) ?? abort(404));

                return $back->with('ok', __('The points are back.'));
            }
            $k = PointDesk::swap($m->c, $r->integer('rm'));
        } catch (ValidationException $e) {
            return $back->withErrors($e->errors());
        }

        return $back->with('ok', __('Code :c is ready.', ['c' => $k->code]));
    }

    public function review(Request $r, string $slug, string $number, string $key)
    {
        [$f] = $this->enter($r, $slug);
        $o = $this->find($number, $key)->load('items.product');
        $back = redirect(ShopDesk::link($o, $f).'#reviews');
        if (! ReviewDesk::open($o, $f)) {
            return $back->withErrors(['r' => __('This order can no longer be reviewed.')]);
        }
        $ids = ReviewDesk::items($o)->pluck('product_id');
        $rows = array_intersect_key(is_array($r->input('r')) ? $r->input('r') : [], $ids->flip()->all());
        $r->merge(['r' => $rows]);
        $v = validator($r->all(), ['r' => 'required|array', 'r.*' => 'array', 'r.*.stars' => 'nullable|integer|between:1,5', 'r.*.text' => 'nullable|string|max:600', 'r.*.drop' => 'nullable|boolean',
            'r.*.photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:max_width=6000,max_height=6000']], ['r.required' => __('Choose the stars first.'), 'r.*.text.max' => __('Keep the review under :n letters.', ['n' => 600])]);
        if ($v->fails()) {
            return $back->withErrors($v)->withInput();
        }
        $in = [];
        foreach ($rows as $id => $x) {
            $x += ['stars' => null, 'text' => null];
            $photo = $r->file("r.$id.photo");
            $text = trim((string) $x['text']) ?: null;
            if ($x['stars']) {
                $in[$id] = ['stars' => (int) $x['stars'], 'text' => $text, 'photo' => $photo, 'drop' => (bool) ($x['drop'] ?? false)];
            } elseif ($text || $photo) {
                return $back->withErrors(['r' => __('Choose the stars first.')])->withInput();
            }
        }
        if (! $in) {
            return $back->withErrors(['r' => __('Choose the stars first.')])->withInput();
        }

        return ReviewDesk::write($o, $in) ? $back->with('ok', __('Thank you. Your review appears in the shop after the shop checks it.')) : $back->with('ok', __('Nothing was changed.'));
    }

    public function photo(Request $r, string $slug, string $file)
    {
        [$f] = $this->enter($r, $slug);
        $path = "$f->team_id/$file";
        abort_unless($this->seen($r, $f) && ($f->banner === $path || ShopDesk::shown()->where('photo', $path)->exists() || ($f->reviews && Review::shown()->where('photo', $path)->exists())), 404);

        return Photos::respond($path, true);
    }

    /** @return array{Shopfront,Team} */
    private function enter(Request $r, string $slug): array
    {
        $f = Shopfront::withoutGlobalScope('team')->where('slug', $slug)->firstOrFail();
        app(Tenant::class)->id = $f->team_id;

        $t = Team::findOrFail($f->team_id);
        // Langganan kedai dah tamat. Halaman order pembeli masih boleh dibuka.
        Sub::of($t)->locked() && $f->open = false;

        return [$f, $t];
    }

    /** Kedai yang tutup masih boleh dilihat oleh stafnya sendiri sebelum dibuka. */
    private function seen(Request $r, Shopfront $f): bool
    {
        return $f->open || $this->staff($r, $f);
    }

    private function staff(Request $r, Shopfront $f): bool
    {
        $u = $r->user();

        return $u && $u->team_id === $f->team_id && $u->active && in_array($u->role, User::ROLES, true);
    }

    private function find(string $number, string $key): Order
    {
        $o = Order::whereNull('ext')->whereNull('pay_by')->where('number', (int) $number)->first();
        abort_unless($o && hash_equals($o->slip(), $key), 404);

        return $o;
    }

    /** @return array{n:int,jumlah:int,qty:array<int,int>} */
    private function cartInfo(Request $r): array
    {
        $qty = array_intersect_key($c = ShopDesk::cart($r), ShopDesk::lines($c)->keyBy('id')->all());

        return ['n' => array_sum($qty), 'jumlah' => ShopDesk::sub($qty), 'qty' => $qty];
    }

    /** @return array<int,int> id produk => bilangan */
    private function numbers(mixed $in): array
    {
        $out = [];
        foreach (is_array($in) ? array_slice($in, 0, 200, true) : [] as $id => $n) {
            if (is_int($id) && $id > 0 && is_scalar($n)) {
                $out[$id] = max(0, min(ShopDesk::UNITS, (int) $n));
            }
        }

        return array_filter($out) + (request()->routeIs('shop.cart') ? $out : []);
    }

    private function page(string $view, array $d, int $code = 200)
    {
        return response()->view($view, $d, $code)->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'same-origin'] + (in_array($view, ['shop.index', 'shop.item'], true) && $d['f']->open ? [] : ['X-Robots-Tag' => 'noindex, nofollow']));
    }
}
