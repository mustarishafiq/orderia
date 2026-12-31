<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\Promo;
use App\Support\PriceDesk;
use App\Support\Trail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Kod diskaun, promosi ikut tarikh dan harga borong. */
class PromotionController extends Controller
{
    private const PRICE = ['numeric', 'min:0.01', 'max:99999'];

    public function index(Request $r)
    {
        $tab = in_array($r->input('tab'), ['sales', 'wholesale'], true) ? $r->input('tab') : 'codes';
        $day = today()->toDateString();
        // Yang masih berjalan di atas, yang dah tamat atau ditutup di bawah.
        $sort = fn ($q) => $q->orderByRaw('case when active = 1 and (ends_on is null or date(ends_on) >= ?) then 0 else 1 end', [$day])->orderByDesc('id');

        return view('promotions.index', [
            'tab' => $tab,
            'tabs' => ['codes' => [__('Codes'), Coupon::shared()->count()], 'sales' => [__('By date'), Promo::count()], 'wholesale' => [__('Wholesale'), PriceTier::distinct()->count('product_id')]],
            'list' => match ($tab) {
                'codes' => $sort(Coupon::shared())->withCount(['orders as used' => fn ($q) => $q->where('status', '!=', 'cancelled')])
                    ->withSum(['orders as sales' => fn ($q) => $q->whereNotIn('status', Order::VOID)], 'total')->withSum(['orders as given' => fn ($q) => $q->whereNotIn('status', Order::VOID)], 'coupon_off')->paginate(25)->withQueryString(),
                'sales' => $sort(Promo::query())->with('products')->paginate(25)->withQueryString(),
                default => Product::whereIn('id', PriceTier::select('product_id'))->orderBy('name')->orderBy('variant')->paginate(25)->withQueryString(),
            },
        ] + match ($tab) {
            'sales' => ['sold' => $this->sold('promo_id')],
            'wholesale' => ['sold' => $this->sold('product_id', 'tier'), 'tiers' => PriceTier::orderBy('min_qty')->get()->groupBy('product_id'), 'products' => $r->user()->isAdmin() ? Product::where('active', true)->with('parts.stocks')->orderBy('name')->orderBy('variant')->limit(1000)->get() : collect()],
            default => [],
        });
    }

    /** Unit dan nilai yang terjual dengan harga promosi atau harga borong. */
    private function sold(string $by, string $why = 'promo')
    {
        return Order::whereNotIn('orders.status', Order::VOID)->join('order_items as i', 'i.order_id', '=', 'orders.id')->where('i.why', $why)->whereNotNull("i.$by")->toBase()
            ->groupBy("i.$by")->selectRaw("i.$by as id, sum(i.qty) as units, sum(i.price * i.qty) as sales, count(distinct orders.id) as orders")->get()->keyBy('id');
    }

    /** Dipanggil oleh borang order sebelum disimpan. Order tetap disemak semula masa simpan. */
    public function check(Request $r)
    {
        $phone = telefon(is_string($r->input('phone')) ? $r->input('phone') : '');
        $c = PriceDesk::coupon($r->input('code'), null, preg_match('/^\d{8,15}$/', $phone) ? $phone : null, false) ?? throw ValidationException::withMessages(['coupon' => __('Type the code first.')]);

        return response()->json(['code' => $c->code, 'kind' => $c->off_kind, 'value' => $c->off_value, 'min' => $c->min_spend, 'max' => $c->max_off, 'phone' => $c->per_buyer || $c->customer_id, 'text' => __(':x off', ['x' => $c->offText()])]);
    }

    public function storeCode(Request $r)
    {
        $c = Coupon::create($this->code($r));

        return redirect()->route('promotions')->with('ok', __('Code :c is ready.', ['c' => $c->code]));
    }

    public function updateCode(Request $r, Coupon $coupon)
    {
        abort_if($coupon->customer_id !== null, 404);
        $coupon->update($r->has('flip') ? ['active' => $r->boolean('active')] : $this->code($r, $coupon));

        return back()->with('ok', __('Saved.'));
    }

    public function destroyCode(Coupon $coupon)
    {
        abort_if($coupon->customer_id !== null, 404);
        $coupon->delete();

        return redirect()->route('promotions')->with('ok', __('Code :c deleted. Orders that used it keep their discount.', ['c' => $coupon->code]));
    }

    private function code(Request $r, ?Coupon $c = null): array
    {
        $r->merge(['code' => Coupon::clean($r->input('code'))]);
        $d = $r->validate([
            'code' => ['required', 'regex:/^[A-Z0-9][A-Z0-9-]{2,19}$/', Rule::unique('coupons', 'code')->where('team_id', $r->user()->team_id)->ignore($c?->id)],
            'min_spend' => ['nullable', 'numeric', 'min:0', 'max:99999'], 'max_off' => ['nullable', ...self::PRICE],
            'max_uses' => 'nullable|integer|min:1|max:9999999', 'per_buyer' => 'nullable|integer|min:1|max:9999',
        ] + $this->shared($r, 100), ['code.regex' => __('Use 3 to 20 letters, numbers or dashes for the code.'), 'code.unique' => __('This code already exists.')]);

        return $this->value($d) + ['code' => $d['code'], 'min_spend' => sen($d['min_spend'] ?? 0), 'max_off' => isset($d['max_off']) && $d['off_kind'] === 'percent' ? sen($d['max_off']) : null,
            'max_uses' => $d['max_uses'] ?? null, 'per_buyer' => $d['per_buyer'] ?? null];
    }

    public function create()
    {
        return $this->form(new Promo(['off_kind' => 'percent', 'starts_on' => today()]));
    }

    public function edit(Promo $promo)
    {
        return $this->form($promo->load('products'));
    }

    private function form(Promo $p)
    {
        return view('promotions.form', ['p' => $p, 'products' => Product::where('active', true)->with('parts.stocks')->orderBy('name')->orderBy('variant')->limit(1000)->get()]);
    }

    public function store(Request $r)
    {
        return $this->save($r, new Promo);
    }

    public function update(Request $r, Promo $promo)
    {
        if ($r->has('flip')) {
            $promo->update(['active' => $r->boolean('active')]);

            return back()->with('ok', __('Saved.'));
        }

        return $this->save($r, $promo);
    }

    private function save(Request $r, Promo $p)
    {
        $d = $r->validate(['name' => 'required|string|max:60', 'everything' => 'required|boolean', 'products' => 'array|max:1000|required_if:everything,0', 'products.*' => 'integer'] + $this->shared($r, 99),
            ['products.required_if' => __('Choose at least one product.')]);
        $ids = $d['everything'] ? [] : Product::whereIn('id', $d['products'])->pluck('id')->all();
        $d['everything'] || $ids || throw ValidationException::withMessages(['products' => __('Choose at least one product.')]);
        DB::transaction(function () use ($p, $d, $ids) {
            $p->fill($this->value($d) + ['name' => $d['name'], 'everything' => (bool) $d['everything']])->save();
            $p->products()->sync($ids);
        });

        return redirect()->route('promotions', ['tab' => 'sales'])->with('ok', __(':p saved.', ['p' => $p->name]));
    }

    public function destroy(Promo $promo)
    {
        $promo->delete();

        return redirect()->route('promotions', ['tab' => 'sales'])->with('ok', __(':p deleted. Orders already made keep their price.', ['p' => $promo->name]));
    }

    public function tiers(Product $product)
    {
        return view('promotions.wholesale', ['p' => $product->load('parts.stocks'), 'tiers' => PriceTier::where('product_id', $product->id)->orderBy('min_qty')->get()]);
    }

    public function saveTiers(Request $r, Product $product)
    {
        $d = $r->validate(['tiers' => 'nullable|array|max:'.PriceTier::MAX, 'tiers.*.qty' => 'required|integer|min:2|max:9999', 'tiers.*.price' => ['required', ...self::PRICE]]);
        $rows = collect($d['tiers'] ?? [])->map(fn ($x) => ['min_qty' => (int) $x['qty'], 'price' => sen($x['price'])])->sortBy('min_qty')->values();
        $last = [1, $product->price];
        foreach ($rows as $x) {
            $x['min_qty'] === $last[0] && throw ValidationException::withMessages(['tiers' => __('Two steps start at the same quantity.')]);
            $x['price'] >= $last[1] && throw ValidationException::withMessages(['tiers' => __('The price from :n units must be lower than :rm.', ['n' => $x['min_qty'], 'rm' => rm($last[1])])]);
            $last = array_values($x);
        }
        DB::transaction(function () use ($product, $rows) {
            $pair = fn ($c) => $c->map(fn ($x) => [$x['min_qty'], $x['price']])->all();
            $old = $pair(PriceTier::where('product_id', $product->id)->orderBy('min_qty')->get());
            PriceTier::where('product_id', $product->id)->delete();
            $rows->each(fn ($x) => PriceTier::create(['product_id' => $product->id] + $x));
            $old === $pair($rows) || Trail::note('product', 'tier', 'updated', $product, changes: ['tiers' => [$old, $pair($rows)]]);
        });

        return redirect()->route('promotions', ['tab' => 'wholesale'])->with('ok', $rows->isEmpty() ? __(':p no longer has a wholesale price.', ['p' => $product->name]) : __(':p saved.', ['p' => $product->name]));
    }

    private function shared(Request $r, int $most): array
    {
        return ['off_kind' => ['required', Rule::in(['percent', 'rm'])], 'off_value' => ['required', 'numeric', 'min:0.01', 'max:'.($r->input('off_kind') === 'percent' ? $most : 99999)],
            'starts_on' => 'required|date_format:Y-m-d', 'ends_on' => 'nullable|date_format:Y-m-d|after_or_equal:starts_on'];
    }

    /** 10 peratus disimpan sebagai 1000, RM10 juga 1000. */
    private function value(array $d): array
    {
        return ['off_kind' => $d['off_kind'], 'off_value' => sen($d['off_value']), 'starts_on' => $d['starts_on'], 'ends_on' => $d['ends_on'] ?? null];
    }
}
