<?php

namespace App\Http\Controllers;

use App\Models\ApiKey;
use App\Models\Hook;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shopfront;
use App\Models\Team;
use App\Models\Warehouse;
use App\Support\ApiShape;
use App\Support\HookDesk;
use App\Support\HookUrl;
use App\Support\ImportDesk;
use App\Support\OrderDesk;
use App\Support\PriceDesk;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** API untuk laman web kedai dan sistem lain. Semua perubahan melalui kelas yang sama dengan skrin. */
class ApiController extends Controller
{
    private const PER_PAGE = 50;

    /** Lebih daripada ni untuk satu baris barang selalunya silap taip. */
    private const MOST = 9999;

    private const WOO = ['JHR' => 'Johor', 'KDH' => 'Kedah', 'KTN' => 'Kelantan', 'KUL' => 'Kuala Lumpur', 'LBN' => 'Labuan', 'MLK' => 'Melaka', 'NSN' => 'Negeri Sembilan', 'PHG' => 'Pahang', 'PRK' => 'Perak', 'PLS' => 'Perlis', 'PNG' => 'Pulau Pinang', 'PJY' => 'Putrajaya', 'SBH' => 'Sabah', 'SWK' => 'Sarawak', 'SGR' => 'Selangor', 'TRG' => 'Terengganu'];

    public function shop(Request $r): JsonResponse
    {
        $t = $this->team($r);

        return response()->json(['data' => [
            'name' => $t->name, 'can_write' => $this->key($r)->write, 'currency' => 'MYR', 'timezone' => config('app.timezone'),
            'couriers' => array_values(array_map(fn ($k, $c) => ['code' => $k, 'name' => $c['name'], 'fee' => ApiShape::rm($c['fee'])], array_keys($c = $t->couriers()), $c)),
            'states' => config('orderia.states'),
        ]]);
    }

    public function products(Request $r): JsonResponse
    {
        $d = $r->validate(['search' => 'nullable|string|max:100', 'updated_since' => 'nullable|date'] + $this->paging());
        $page = Product::where('active', true)->with(ApiShape::PRODUCT_WITH)
            ->when($d['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->whereLike('name', "%$s%")->orWhereLike('sku', "%$s%")))
            ->when($d['updated_since'] ?? null, fn ($q, $t) => $q->where('updated_at', '>=', $this->time($t)))
            ->orderBy('id')->simplePaginate((int) ($d['per_page'] ?? self::PER_PAGE));
        $steps = PriceDesk::steps($page->items());

        return $this->page($page, fn ($p) => ApiShape::product($p, $steps[$p->id][0][1]));
    }

    public function product(string $sku): JsonResponse
    {
        return $this->showProduct($this->find($sku));
    }

    /** Kiraan sebenar di rak, daripada sistem yang memegang stok. */
    public function stock(Request $r, string $sku): JsonResponse
    {
        $d = $r->validate(['quantity' => 'required|integer|min:0|max:9999999', 'warehouse' => 'nullable|string|max:60']);
        $p = $this->find($sku);
        if ($p->bundle) {
            throw ValidationException::withMessages(['sku' => __('A bundle has no stock of its own. Set the stock of the products inside it.')]);
        }
        $w = isset($d['warehouse']) ? Warehouse::open()->where('name', $d['warehouse'])->first() ?? throw ValidationException::withMessages(['warehouse' => __('There is no warehouse named :w.', ['w' => $d['warehouse']])]) : null;
        OrderDesk::adjust($p, (int) $d['quantity'], true, null, 'API: '.$this->key($r)->name, $w?->id);

        return $this->showProduct($p->fresh());
    }

    public function orders(Request $r): JsonResponse
    {
        $d = $r->validate([
            'status' => ['nullable', Rule::in(ApiShape::STATUS)], 'reference' => 'nullable|string|max:60', 'channel' => ['nullable', Rule::in(array_keys(config('orderia.channels')))],
            'created_since' => 'nullable|date', 'updated_since' => 'nullable|date', 'from_api' => 'nullable|boolean',
        ] + $this->paging());
        $page = Order::with(ApiShape::ORDER_WITH)
            ->when($d['status'] ?? null, fn ($q, $s) => $q->where('status', array_search($s, ApiShape::STATUS, true)))
            ->when($d['reference'] ?? null, fn ($q, $s) => $q->where('token', ApiShape::TOKEN.$s))
            ->when($d['channel'] ?? null, fn ($q, $s) => $q->where('channel', $s))
            ->when($r->boolean('from_api'), fn ($q) => $q->whereNotNull('api_key_id'))
            ->when($d['created_since'] ?? null, fn ($q, $t) => $q->where('created_at', '>=', $this->time($t)))
            ->when($d['updated_since'] ?? null, fn ($q, $t) => $q->where('updated_at', '>=', $this->time($t)))
            ->orderByDesc('id')->simplePaginate((int) ($d['per_page'] ?? self::PER_PAGE));
        $f = Shopfront::first();

        return $this->page($page, fn ($o) => ApiShape::order($o, $f));
    }

    public function order(int $number): JsonResponse
    {
        return $this->showOrder($this->number($number));
    }

    /** Rujukan yang sama tak buat dua order, jadi laman web boleh hantar semula bila sambungan terputus. */
    public function store(Request $r): JsonResponse
    {
        $team = $this->team($r);
        $couriers = $team->couriers();
        $r->merge(['phone' => telefon(is_scalar($r->input('phone')) ? (string) $r->input('phone') : ''), 'state' => $this->state($r->input('state'))]);
        $rm = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999'];
        $d = $r->validate([
            'reference' => 'nullable|string|max:60',
            'name' => 'required|string|max:100', 'phone' => ['required', 'regex:/^\d{8,15}$/'], 'email' => 'nullable|email:rfc|max:190',
            'address' => 'nullable|string|max:300', 'postcode' => ['nullable', 'regex:/^\d{5}$/'], 'city' => 'nullable|string|max:60', 'state' => ['nullable', Rule::in(config('orderia.states'))],
            'channel' => ['nullable', Rule::in(array_keys(array_filter(config('orderia.channels'), fn ($c) => $c['manual'])))],
            'payment' => ['required', Rule::in(['paid', 'cod', 'bank'])],
            'courier' => ['nullable', Rule::in(array_keys($couriers + ['auto' => 1]))],
            'shipping' => $rm, 'discount' => $rm, 'note' => 'nullable|string|max:500', 'notify' => 'nullable|boolean',
            'items' => 'required|array|min:1|max:100', 'items.*.sku' => 'required|string|max:60', 'items.*.quantity' => 'required|integer|min:1|max:'.self::MOST, 'items.*.price' => $rm,
        ], ['state.in' => __('Use the full name of the state, such as Selangor.')]);
        [$qty, $prices] = $this->goods($d['items']);
        $courier = $d['courier'] ?? 'auto';
        $ref = $d['reference'] ?? null;
        $o = OrderDesk::create([
            'api' => $this->key($r), 'ref' => $ref, 'token' => $ref === null ? null : ApiShape::TOKEN.$ref, 'prices' => $prices,
            'channel' => $d['channel'] ?? 'website', 'pay' => $d['payment'], 'courier' => $courier, 'notify' => $d['notify'] ?? true,
            'shipping' => isset($d['shipping']) ? sen($d['shipping']) : ($couriers[$courier]['fee'] ?? null), 'discount' => sen($d['discount'] ?? 0),
        ] + array_intersect_key($d, array_flip(['name', 'phone', 'email', 'address', 'postcode', 'city', 'state', 'note'])), $qty, null);

        return $this->showOrder($o->refresh(), $o->wasRecentlyCreated ? 201 : 200);
    }

    public function paid(Request $r, int $number): JsonResponse
    {
        $o = $this->number($number);
        if ($o->fromMarket() || in_array($o->status, Order::VOID, true)) {
            throw ValidationException::withMessages(['number' => __('This order cannot be marked as paid.')]);
        }
        OrderDesk::confirmPaid($o, null, $this->key($r)->name);

        return $this->showOrder($o->fresh());
    }

    public function cancel(Request $r, int $number): JsonResponse
    {
        $why = $r->validate(['reason' => 'nullable|string|max:200'])['reason'] ?? null;
        $o = $this->number($number);
        if ($o->fromMarket()) {
            throw ValidationException::withMessages(['number' => __('Cancel marketplace orders at the marketplace.')]);
        }
        // Permintaan yang diulang bukan satu kesilapan.
        $o->status === 'cancelled' || OrderDesk::cancel($o, null, implode(', ', array_filter([$this->key($r)->name, $why])));

        return $this->showOrder($o->fresh());
    }

    /**
     * Satu webhook untuk setiap kunci. Kunci yang boleh membuat order dah boleh membaca semua yang
     * webhook bawa, jadi ia tak memberi kuasa baru. Rahsia kekal sama supaya panggilan berulang selamat.
     */
    public function webhook(Request $r): JsonResponse
    {
        $d = $r->validate(['url' => 'required|string|max:500', 'events' => 'required|array|min:1', 'events.*' => ['string', 'distinct', Rule::in(array_keys(HookDesk::events()))]]);
        HookUrl::fine($d['url']) || throw ValidationException::withMessages(['url' => __('Use a full public address that starts with https://, such as https://example.com/webhook.')]);
        $k = $this->key($r);
        // Kunci ditukar: webhook kunci lama ke alamat yang sama dah tak boleh disahkan di sana.
        Hook::whereNotNull('api_key_id')->where('api_key_id', '!=', $k->id)->get()->where('url', $d['url'])->each->delete();
        $h = Hook::where('api_key_id', $k->id)->first();
        if (! $h && Hook::count() >= Hook::MAX) {
            throw ValidationException::withMessages(['url' => __('You have reached :n webhooks. Delete one that is no longer used.', ['n' => Hook::MAX])]);
        }
        $new = ! $h || $h->url !== $d['url'];
        $h ??= new Hook(['api_key_id' => $k->id]);
        $h->fill(['url' => $d['url'], 'events' => array_values($d['events']), 'failing_at' => null, 'broken_at' => null] + ($new ? ['secret' => HookDesk::secret()] : []))->save();

        return response()->json(['data' => ['url' => $h->url, 'events' => $h->events, 'secret' => $h->secret, 'active' => (bool) $h->active]], $h->wasRecentlyCreated ? 201 : 200);
    }

    public function dropWebhook(Request $r): JsonResponse
    {
        Hook::where('api_key_id', $this->key($r)->id)->get()->each->delete();

        return response()->json(['data' => null]);
    }

    /** @return array{0:array<int,int>,1:array<int,int>} id produk => bilangan, dan id produk => harga dalam sen */
    private function goods(array $items): array
    {
        $sku = array_map(fn ($i) => $this->sku($i['sku']), $items);
        $have = Product::where('active', true)->whereIn('sku', $sku)->pluck('id', 'sku');
        $bad = $qty = $prices = [];
        foreach ($items as $n => $i) {
            $id = $have[$sku[$n]] ?? null;
            if (! $id) {
                $bad["items.$n.sku"] = __('There is no product on sale with SKU :s.', ['s' => $sku[$n]]);
            } elseif (isset($qty[$id])) {
                $bad["items.$n.sku"] = __('SKU :s is listed twice. Add the quantities together.', ['s' => $sku[$n]]);
            } else {
                $qty[$id] = (int) $i['quantity'];
                isset($i['price']) && $prices[$id] = sen($i['price']);
            }
        }
        $bad && throw ValidationException::withMessages($bad);

        return [$qty, $prices];
    }

    private function key(Request $r): ApiKey
    {
        return $r->attributes->get('key');
    }

    private function team(Request $r): Team
    {
        return $r->attributes->get('team');
    }

    private function sku(string $s): string
    {
        return Str::upper(Str::squish($s));
    }

    /** Nama penuh, nama pendek, kod ISO dan kod WooCommerce semua diterima. */
    private function state(mixed $s): mixed
    {
        if (! is_string($s)) {
            return $s;
        }
        $codes = array_flip(array_map(fn ($c) => ImportDesk::key($c), config('orderia.state_codes'))) + array_change_key_case(self::WOO);

        return (ImportDesk::states() + $codes)[ImportDesk::key($s)] ?? (trim($s) ?: null);
    }

    private function find(string $sku): Product
    {
        return Product::where('sku', $this->sku($sku))->first() ?? abort(404, __('There is no product with this SKU.'));
    }

    private function number(int $n): Order
    {
        return Order::where('number', $n)->first() ?? abort(404, __('There is no order with this number.'));
    }

    private function showProduct(Product $p): JsonResponse
    {
        $p->load(ApiShape::PRODUCT_WITH);

        return response()->json(['data' => ApiShape::product($p, PriceDesk::steps([$p])[$p->id][0][1])]);
    }

    private function showOrder(Order $o, int $code = 200): JsonResponse
    {
        return response()->json(['data' => ApiShape::order($o->load(ApiShape::ORDER_WITH), Shopfront::first())], $code);
    }

    private function paging(): array
    {
        return ['page' => 'nullable|integer|min:1|max:100000', 'per_page' => 'nullable|integer|min:1|max:200'];
    }

    private function time(string $t): string
    {
        return Carbon::parse($t)->setTimezone(config('app.timezone'))->toDateTimeString();
    }

    private function page(Paginator $p, callable $as): JsonResponse
    {
        return response()->json(['data' => array_map($as, $p->items()), 'page' => $p->currentPage(), 'next_page' => $p->hasMorePages() ? $p->currentPage() + 1 : null]);
    }
}
