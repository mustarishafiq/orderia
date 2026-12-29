<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\PickList;
use App\Models\Product;
use App\Models\Warehouse;
use App\Support\OrderDesk;
use App\Support\PickDesk;
use App\Support\PurchaseDesk;
use App\Support\StockDesk;
use Tests\TestCase;

class BundleTest extends TestCase
{
    /** Set: 2 sambal + 1 kerepek. Sambal ada 10, kerepek ada 4. */
    private function set(): object
    {
        $s = $this->shop();
        $s->k = Product::create(['name' => 'Kerepek', 'sku' => 'KP-1', 'price' => 1000, 'cost' => 400, 'low_at' => 0, 'grams' => 200]);
        StockDesk::shelf($s->k, Warehouse::main()->id, 'B-02');
        OrderDesk::adjust($s->k, 4, false, $s->admin);
        $this->actingAs($s->admin)->post('/bundles', $this->isi($s))->assertRedirect('/products?tab=bundle')->assertSessionHasNoErrors();
        $s->b = Product::firstWhere('sku', 'SET-1');

        return $s;
    }

    private function isi(object $s, array $x = []): array
    {
        return $x + ['name' => 'Set Hadiah', 'sku' => 'set-1', 'barcode' => '955111', 'price' => '40.00', 'low_at' => 1, 'parts' => [$s->p->id => 2, $s->k->id => 1]];
    }

    private function buy(object $s, array $qty): Order
    {
        return OrderDesk::create(['shipping' => 800, 'discount' => 0, 'phone' => '60123456789'] + $this->form(), $qty, $s->sales);
    }

    private function stok(object $s): array
    {
        return [$s->p->fresh()->only(['on_hand', 'reserved']), $s->k->fresh()->only(['on_hand', 'reserved'])];
    }

    public function test_bundle_ikut_stok_kos_dan_berat_isinya(): void
    {
        $s = $this->set();
        $this->assertSame([4, 2200, 0], [$s->b->free(), $s->b->unitCost(), $s->b->on_hand]);
        $this->assertSame(2 * 500 + 200, $s->b->weight(500));
        $this->assertSame('ok', $s->b->level());
        $o = $this->buy($s, [$s->b->id => 3]);
        $this->assertSame([['on_hand' => 10, 'reserved' => 6], ['on_hand' => 4, 'reserved' => 3]], $this->stok($s));
        $this->assertSame([2200, 12000], [$o->items()->sole()->cost, $o->subtotal]);
        $this->assertNull($o->hold);
        $b = $s->b->fresh();
        $this->assertSame([1, 'low'], [$b->free(), $b->level()]);
        $this->assertSame([$b->id], Product::where('bundle', true)->level('low')->pluck('id')->all());
        // Satu isi habis bermaksud bundle habis.
        $this->buy($s, [$s->k->id => 1]);
        $this->assertSame([$b->id, $s->k->id], Product::query()->level('out')->orderByDesc('id')->pluck('id')->all());
        $this->assertSame([], Product::query()->level('low')->where('bundle', true)->pluck('id')->all());
        // Order bundle seterusnya menunggu stok, dan bergerak bila isi masuk.
        $w = $this->buy($s, [$s->b->id => 1]);
        $this->assertSame('stock', $w->hold);
        $this->assertSame(1, OrderDesk::adjust($s->k, 1, false, $s->admin));
        $this->assertNull($w->fresh()->hold);
    }

    public function test_barang_dan_bundle_dalam_satu_order_dijumlahkan(): void
    {
        $s = $this->set();
        $o = $this->buy($s, [$s->b->id => 1, $s->p->id => 3]);
        $this->assertSame(5, $s->p->fresh()->reserved);
        OrderDesk::cancel($o, $s->sales);
        $this->assertSame([['on_hand' => 10, 'reserved' => 0], ['on_hand' => 4, 'reserved' => 0]], $this->stok($s));
    }

    public function test_ubah_isi_tak_ganggu_order_lama(): void
    {
        $s = $this->set();
        $o = $this->buy($s, [$s->b->id => 1]);
        $this->put(route('bundles.update', $s->b), $this->isi($s, ['active' => 1, 'parts' => [$s->p->id => 5]]))->assertSessionHasNoErrors();
        $this->assertSame(1, $s->b->parts()->count());
        $this->get(route('orders.show', $o))->assertOk()->assertSee('2 x Sambal A 240 g, 1 x Kerepek');
        $this->get(route('orders.labels', ['one' => $o->id]))->assertOk()->assertSee('1 x Kerepek');
        foreach (['new', 'processing', 'ready'] as $f) {
            OrderDesk::advance([$o->id], $f, $s->admin);
        }
        $this->assertSame([['on_hand' => 8, 'reserved' => 0], ['on_hand' => 3, 'reserved' => 0]], $this->stok($s));
    }

    public function test_senarai_ambil_dan_pack_tunjuk_barang_sebenar(): void
    {
        $s = $this->set();
        $o = $this->buy($s, [$s->b->id => 2, $s->p->id => 1]);
        OrderDesk::advance([$o->id], 'new', $s->admin);
        $l = PickDesk::make([$o->id], $s->store)->sole();
        $this->actingAs($s->store)->get(route('picks.show', $l))->assertOk()->assertSeeInOrder(['B-02', 'Kerepek'])->assertDontSee('Set Hadiah');
        $this->get(route('picks.print', $l))->assertOk()->assertSee('x5');
        $this->get(route('pack.show', $o))->assertOk()->assertSee('data-set-kod', false)->assertSee('955111')->assertSee('Kerepek');
        $n = [];
        foreach ($o->items()->with('parts')->get() as $i) {
            foreach ($i->parts as $x) {
                $n[$x->id] = $x->each * $i->qty;
            }
        }
        $this->assertCount(3, $n);
        $kurang = $n;
        $kurang[array_key_last($n)]--;
        $this->post(route('pack.store', $o), ['n' => $kurang])->assertSessionHasErrors();
        $this->post(route('pack.store', $o), ['n' => $n])->assertSessionHasNoErrors();
        $this->assertSame('ready', $o->fresh()->status);
        $this->assertSame(1, PickList::count());
    }

    public function test_pulangan_dan_belian_ikut_isi(): void
    {
        $s = $this->set();
        $o = $this->buy($s, [$s->b->id => 3]);
        foreach (['new', 'processing', 'ready'] as $f) {
            OrderDesk::advance([$o->id], $f, $s->admin);
        }
        $this->assertSame([4, 1], [$s->p->fresh()->on_hand, $s->k->fresh()->on_hand]);
        $this->post(route('returns.create', $o), ['reason' => 'undelivered', 'qty' => [$o->items()->sole()->id => 3], 'parcel' => 1, 'refund' => '0', 'token' => 'p1'])->assertSessionHasNoErrors();
        $r = OrderReturn::sole();
        $i = $r->items()->sole()->id;
        $this->post(route('returns.receive', $r), ['good' => [$i => 2], 'damaged' => [$i => 1]])->assertSessionHasNoErrors();
        $this->assertSame([8, 3], [$s->p->fresh()->on_hand, $s->k->fresh()->on_hand]);
        $need = PurchaseDesk::needs();
        $this->assertNotContains($s->b->id, collect($need)->pluck('id')->all());
    }

    public function test_bundle_yang_tak_sah_ditolak(): void
    {
        $s = $this->set();
        foreach ([[], [$s->p->id => 1], [$s->b->id => 2], [999 => 2], [$s->p->id => 0], [$s->p->id => 'x']] as $k => $parts) {
            $this->post('/bundles', $this->isi($s, ['sku' => "S-$k", 'barcode' => null, 'parts' => $parts]))->assertSessionHasErrors();
        }
        $this->assertSame(1, Product::where('bundle', true)->count());
        $this->post(route('stock.adjust', $s->b), ['kind' => 'in', 'qty' => 5])->assertNotFound();
        $this->put(route('products.update', $s->b), $this->isi($s))->assertNotFound();
        $this->get(route('bundles.edit', $s->p))->assertNotFound();
        $this->get('/stock')->assertOk()->assertDontSee('Set Hadiah');
        $this->get('/products?tab=bundle')->assertOk()->assertSee('Set Hadiah')->assertDontSee('SG-240');
        foreach ([$s->sales, $s->store] as $u) {
            $this->actingAs($u)->get('/bundles/new')->assertForbidden();
            $this->post('/bundles', [])->assertForbidden();
        }
        $b = $this->shop('B');
        $this->actingAs($b->admin)->get(route('bundles.edit', $s->b->id))->assertNotFound();
        $this->post('/bundles', $this->isi($s, ['parts' => [$b->p->id => 1, $s->p->id => 1]]))->assertSessionHasErrors('parts');
    }

    public function test_marketplace_dapat_stok_bundle(): void
    {
        $s = $this->set();
        $shop = MarketShop::create(['market' => 'shopee', 'ext' => '1', 'claim' => 'shopee:1', 'name' => 'Kedai', 'user_id' => $s->admin->id, 'access_token' => 'x']);
        $l = Listing::create(['market_shop_id' => $shop->id, 'item_id' => '9', 'model_id' => '0', 'name' => 'Set', 'product_id' => $s->b->id, 'stock' => 4, 'price' => 4000, 'live' => true]);
        $basi = fn () => $shop->listings()->stale()->pluck('id')->all();
        $this->assertSame([], $basi());
        foreach ([3, 5, 0] as $n) {
            $l->update(['stock' => $n]);
            $this->assertSame([$l->id], $basi(), "stok $n");
        }
        $l->update(['stock' => 4]);
        $this->buy($s, [$s->b->id => 1]);
        $this->assertSame([$l->id], $basi());
        $this->assertSame(3, $l->fresh()->target());
        $this->buy($s, [$s->b->id => 3]);
        $l->update(['stock' => 0]);
        $this->assertSame([], $basi());
    }
}
