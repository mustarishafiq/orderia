<?php

namespace Tests\Feature;

use App\Models\CourierLink;
use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\PickList;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMove;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Support\Market\Shopee;
use App\Support\MarketDesk;
use App\Support\OrderDesk;
use App\Support\PickDesk;
use App\Support\PurchaseDesk;
use App\Support\ReturnDesk;
use App\Support\ShipDesk;
use App\Support\StockDesk;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    /** Kedai dengan dua gudang: Selangor 10 unit, Johor 5 unit. */
    private function two(int $a = 10, int $b = 5): object
    {
        $s = $this->shop('A', $a);
        $s->a = Warehouse::main();
        $s->a->update(['name' => 'Kajang', 'contact' => 'Hakim', 'phone' => '60311112222', 'address' => '1, Jalan Contoh', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor']);
        $s->b = StockDesk::add(['name' => 'Johor', 'contact' => 'Rosli', 'phone' => '60311113333', 'address' => '8, Jalan Contoh', 'postcode' => '81100', 'city' => 'Johor Bahru', 'state' => 'Johor']);
        $b && OrderDesk::adjust($s->p, $b, false, $s->admin, null, $s->b->id);

        return $s;
    }

    /** @return array{0:int,1:int} di rak, ditempah */
    private function at(Product $p, Warehouse $w): array
    {
        return array_map('intval', array_values(Stock::where('product_id', $p->id)->where('warehouse_id', $w->id)->first()?->only('on_hand', 'reserved') ?? [0, 0]));
    }

    /** Jumlah pada produk mesti sentiasa sama dengan jumlah semua gudang. */
    protected function tearDown(): void
    {
        foreach (Product::withoutGlobalScopes()->where('bundle', false)->get() as $p) {
            $q = Stock::withoutGlobalScopes()->where('product_id', $p->id);
            $this->assertSame([(int) $p->on_hand, (int) $p->reserved], [(int) $q->sum('on_hand'), (int) $q->sum('reserved')]);
        }
        parent::tearDown();
    }

    public function test_kedai_satu_gudang_tak_nampak_apa_apa_tambahan(): void
    {
        $s = $this->shop();
        $this->assertSame('Gudang utama', Warehouse::sole()->name);
        $o = $this->order($s);
        $this->assertSame(Warehouse::main()->id, $o->fresh()->warehouse_id);
        $this->actingAs($s->admin);
        foreach (['/stock', "/orders/$o->id", '/orders', '/orders/new', '/pack', '/products', '/purchases/new'] as $u) {
            $this->get($u)->assertOk()->assertDontSee('Gudang');
        }
        $this->get('/settings')->assertOk()->assertSee('1 gudang');
        $this->get('/warehouses')->assertOk()->assertSee('Tambah gudang')->assertDontSee('Tutup gudang');
        $this->get('/transfers/new')->assertRedirect('/warehouses');
        $this->get("/stock/{$s->p->id}")->assertOk()->assertSee('Tetapkan rak');
    }

    public function test_order_keluar_dari_gudang_negeri_pembeli_kalau_cukup(): void
    {
        $s = $this->two();
        $this->assertSame($s->b->id, $this->order($s, 2, ['state' => 'Johor'])->fresh()->warehouse_id);
        $this->assertSame($s->a->id, $this->order($s, 2, ['state' => 'Perak'])->fresh()->warehouse_id);
        // Johor tinggal 3, jadi order besar dari Johor pun keluar dari Selangor.
        $this->assertSame($s->a->id, $this->order($s, 4, ['state' => 'Johor'])->fresh()->warehouse_id);
        // Ambil sendiri ikut susunan, bukan negeri.
        $this->assertSame($s->a->id, $this->order($s, 1, ['state' => 'Johor', 'courier' => 'self'])->fresh()->warehouse_id);
        $this->assertSame([[10, 7], [5, 2]], [$this->at($s->p, $s->a), $this->at($s->p, $s->b)]);
    }

    public function test_order_menunggu_kalau_tiada_satu_gudang_cukup_dan_jalan_selepas_dipindah(): void
    {
        $s = $this->two(6, 5);
        $o = $this->order($s, 9);
        $this->assertSame(['stock', null], [$o->fresh()->hold, $o->fresh()->warehouse_id]);
        $this->actingAs($s->store)->get("/orders/$o->id")->assertOk()->assertSee('tiada satu gudang yang ada semuanya')->assertSee('Belum dipilih');
        $this->post('/transfers', ['from' => $s->b->id, 'to' => $s->a->id, 'token' => 'x1', 'items' => [$s->p->id => 5]])->assertSessionHasNoErrors();
        $t = Transfer::sole();
        // Di jalan: tak boleh dijual di mana-mana.
        $this->assertSame([6, 0], $this->at($s->p, $s->a));
        $this->assertSame([0, 0], $this->at($s->p, $s->b));
        $this->assertSame('stock', $o->fresh()->hold);
        $this->get("/transfers/$t->id")->assertOk()->assertSee('Sahkan barang sampai');
        $this->post("/transfers/$t->id/receive", ['good' => [$t->items[0]->id => 5]])->assertSessionHas('ok', fn ($m) => str_contains($m, '1 order'));
        $this->assertSame([null, $s->a->id], [$o->fresh()->hold, $o->fresh()->warehouse_id]);
        $this->assertSame([11, 9], $this->at($s->p, $s->a));
        $this->assertSame([[-5, 0], [5, 11]], StockMove::where('kind', 'move')->orderBy('id')->get()->map(fn ($m) => [$m->qty, $m->balance])->all());
        // Sahkan dua kali ditolak.
        $this->post("/transfers/$t->id/receive", ['good' => [$t->items[0]->id => 5]])->assertSessionHasErrors('status');
        $this->get("/transfers/$t->id")->assertOk()->assertSee('Disahkan oleh');
    }

    public function test_pindah_ada_had_boleh_kurang_dan_boleh_batal(): void
    {
        $s = $this->two();
        $this->order($s, 7);
        $this->actingAs($s->store);
        $go = fn (array $x) => $this->post('/transfers', $x + ['from' => $s->a->id, 'to' => $s->b->id, 'token' => uniqid(), 'items' => [$s->p->id => 3]]);
        $go(['items' => [$s->p->id => 4]])->assertSessionHasErrors('items');
        $go(['to' => $s->a->id])->assertSessionHasErrors('to');
        $go(['items' => [999 => 1]])->assertSessionHasErrors('items');
        $this->assertSame(0, Transfer::count());
        $go(['token' => 'dua']);
        $go(['token' => 'dua']);
        $t = Transfer::sole();
        $this->assertSame([7, 7], $this->at($s->p, $s->a));
        $this->post("/transfers/$t->id/receive", ['good' => [$t->items[0]->id => 4]])->assertSessionHasErrors('got');
        $this->post("/transfers/$t->id/cancel")->assertSessionHasNoErrors();
        $this->assertSame([10, 7], $this->at($s->p, $s->a));
        // Yang ni sampai kurang satu: satu unit hilang daripada stok.
        $go([]);
        $t = Transfer::latest('id')->first();
        $this->post("/transfers/$t->id/receive", ['good' => [$t->items[0]->id => 2]]);
        $this->assertSame([[7, 7], [7, 0]], [$this->at($s->p, $s->a), $this->at($s->p, $s->b)]);
        $this->get("/transfers/$t->id")->assertOk()->assertSee('1 hilang');
        // Barang dah ada di sana: siap serta-merta.
        $this->post('/transfers', ['from' => $s->b->id, 'to' => $s->a->id, 'token' => 'kini', 'now' => 1, 'items' => [$s->p->id => 7]]);
        $this->assertSame([14, 7], $this->at($s->p, $s->a));
        $this->get('/warehouses')->assertOk()->assertSee('TR-3');
        $this->get('/transfers/new')->assertOk();
        $this->actingAs($s->sales)->get('/warehouses')->assertForbidden();
        $go([])->assertForbidden();
    }

    public function test_tukar_gudang_order(): void
    {
        $s = $this->two();
        $o = $this->order($s, 3);
        $this->actingAs($s->sales)->get("/orders/$o->id")->assertOk()->assertSee('Stok cukup');
        $this->post("/orders/$o->id/warehouse", ['warehouse' => $s->b->id])->assertSessionHasNoErrors();
        $this->assertSame([[10, 0], [5, 3]], [$this->at($s->p, $s->a), $this->at($s->p, $s->b)]);
        $big = $this->order($s, 6);
        $this->post("/orders/$big->id/warehouse", ['warehouse' => $s->b->id])->assertSessionHasErrors('warehouse');
        $this->assertSame([[10, 6], $s->a->id, true], [$this->at($s->p, $s->a), $big->fresh()->warehouse_id, (bool) $big->fresh()->stock_held]);
        // Order yang menunggu boleh dibiar Orderia pilih, atau ditetapkan.
        $w = $this->order($s, 8);
        $this->post("/orders/$w->id/warehouse", ['warehouse' => $s->b->id])->assertSessionHasNoErrors();
        $this->assertSame([$s->b->id, 'stock'], [$w->fresh()->warehouse_id, $w->fresh()->hold]);
        OrderDesk::adjust($s->p, 20, false, $s->admin);
        $this->assertSame('stock', $w->fresh()->hold);
        $this->post("/orders/$w->id/warehouse", ['warehouse' => ''])->assertSessionHasNoErrors();
        $this->assertSame([$s->a->id, null], [$w->fresh()->warehouse_id, $w->fresh()->hold]);
        // Dah masuk senarai ambil: tak boleh tukar.
        PickDesk::make([$o->id], $s->store);
        $this->post("/orders/$o->id/warehouse", ['warehouse' => $s->a->id])->assertSessionHasErrors('warehouse');
    }

    public function test_borang_order_boleh_pilih_gudang(): void
    {
        $s = $this->two();
        $this->actingAs($s->sales)->get('/orders/new')->assertOk()->assertSee('Pilih untuk aku');
        $this->post('/orders', $this->form(['warehouse' => $s->b->id, 'qty' => [$s->p->id => 1]]))->assertSessionHasNoErrors();
        $this->assertSame($s->b->id, Order::sole()->warehouse_id);
        $this->get('/orders?tab=new&warehouse='.$s->a->id)->assertOk()->assertDontSee('Siti Hajar');
        $this->get('/orders?tab=new&warehouse='.$s->b->id)->assertOk()->assertSee('Siti Hajar');
    }

    public function test_senarai_ambil_diasingkan_ikut_gudang_dan_raknya(): void
    {
        $s = $this->two();
        StockDesk::shelf($s->p, $s->a->id, 'A-1');
        StockDesk::shelf($s->p, $s->b->id, 'R9');
        $a = $this->order($s, 2);
        $b = $this->order($s, 2, ['state' => 'Johor']);
        $this->actingAs($s->store)->post('/picks', ['tab' => 'new', 'ids' => [$a->id, $b->id]])->assertRedirect('/pack?warehouse=');
        $l = PickList::orderBy('id')->get();
        $this->assertSame([[$s->a->id, 'A-1'], [$s->b->id, 'R9']], $l->map(fn ($x) => [$x->warehouse_id, PickDesk::lines($x)[0]->shelf])->all());
        $this->get("/picks/{$l[1]->id}")->assertOk()->assertSee('R9')->assertDontSee('A-1<');
        $this->get("/picks/{$l[1]->id}/print")->assertOk()->assertSee('Johor');
        $this->get("/pack/$b->id")->assertOk()->assertSee('Rak R9');
        // Pilihan gudang diingat antara skrin.
        $this->get('/pack?warehouse='.$s->b->id)->assertOk()->assertSee('PL-2')->assertDontSee('PL-1');
        $this->get('/pack')->assertOk()->assertDontSee('PL-1');
        $this->get('/stock')->assertOk()->assertSee('rak R9');
        $this->get('/pack?warehouse=')->assertSee('PL-1');
        // Bila siap pack dan keluar, stok gudang yang betul berkurang.
        OrderDesk::advance([$b->id], 'processing', $s->store);
        OrderDesk::advance([$b->id], 'ready', $s->store);
        $this->assertSame([[10, 2], [3, 0]], [$this->at($s->p, $s->a), $this->at($s->p, $s->b)]);
        $this->assertSame([$s->b->id, 3], array_values(StockMove::where('kind', 'ship')->sole()->only('warehouse_id', 'balance')));
    }

    public function test_senarai_stok_satu_gudang(): void
    {
        $s = $this->two(10, 2);
        $this->actingAs($s->store);
        $this->get('/stock?tab=low&warehouse='.$s->b->id)->assertOk()->assertSee('Sambal A');
        $this->get('/stock?tab=low&warehouse=')->assertOk()->assertDontSee('Sambal A');
        $this->post("/stock/{$s->p->id}", ['kind' => 'count', 'qty' => 8, 'warehouse' => $s->b->id])->assertSessionHasNoErrors();
        $this->assertSame([[10, 0], [8, 0]], [$this->at($s->p, $s->a), $this->at($s->p, $s->b)]);
        $this->order($s, 5, ['state' => 'Johor']);
        $this->post("/stock/{$s->p->id}", ['kind' => 'count', 'qty' => 4, 'warehouse' => $s->b->id])->assertSessionHasErrors();
        $this->put("/stock/{$s->p->id}/shelf", ['warehouse' => $s->b->id, 'shelf' => ' R7 '])->assertSessionHasNoErrors();
        $this->get("/stock/{$s->p->id}")->assertOk()->assertSee('Rak R7')->assertSee('Di setiap gudang');
        $this->get('/stock?search=r7')->assertOk()->assertSee('Sambal A');
        $this->get('/stock/history')->assertOk()->assertSee('Johor');
    }

    public function test_bundle_dikira_ikut_gudang(): void
    {
        $s = $this->two(4, 5);
        $k = Product::create(['name' => 'Kerepek', 'sku' => 'KP', 'price' => 500]);
        OrderDesk::adjust($k, 6, false, $s->admin, null, $s->b->id);
        $b = Product::create(['name' => 'Set', 'sku' => 'SET', 'price' => 3000, 'bundle' => true]);
        $b->parts()->attach([$s->p->id => ['qty' => 2], $k->id => ['qty' => 1]]);
        // Sambal di Kajang tak boleh digabung dengan kerepek di Johor.
        $this->assertSame([2, 0, 2], [$b->fresh()->free(), $b->fresh()->freeAt($s->a->id), $b->fresh()->freeAt($s->b->id)]);
        $o = OrderDesk::create($this->form(['shipping' => 0, 'discount' => 0, 'phone' => '60123456789']), [$b->id => 2], $s->sales);
        $this->assertSame($s->b->id, $o->fresh()->warehouse_id);
        $this->assertSame([[4, 0], [5, 4], [6, 2]], [$this->at($s->p, $s->a), $this->at($s->p, $s->b), $this->at($k, $s->b)]);
        $this->actingAs($s->admin)->get('/products?tab=out')->assertOk()->assertSee('SET');
        $this->get("/bundles/$b->id/edit")->assertOk()->assertSee('data-ada="[4,1]"', false);
    }

    public function test_belian_dan_pulangan_masuk_gudang_yang_dipilih(): void
    {
        $s = $this->two();
        $p = PurchaseDesk::save(null, ['supplier_id' => null, 'shipping' => 0, 'warehouse_id' => $s->b->id], [$s->p->id => ['qty' => 6, 'cost' => 900]], $s->admin);
        $p->update(['status' => 'ordered', 'ordered_at' => now()]);
        $i = $p->items()->sole();
        $this->actingAs($s->admin)->get("/purchases/$p->id")->assertOk()->assertSee('Simpan barang di')->assertSee('Hantar ke');
        $this->get("/purchases/$p->id/print")->assertOk()->assertSee('8, Jalan Contoh');
        $this->post("/purchases/$p->id/receive", ['token' => 'r1', 'good' => [$i->id => 2], 'damaged' => [$i->id => 0]])->assertSessionHasNoErrors();
        $this->post("/purchases/$p->id/receive", ['token' => 'r2', 'warehouse' => $s->a->id, 'good' => [$i->id => 4], 'damaged' => [$i->id => 0]])->assertSessionHasNoErrors();
        $this->assertSame([[14, 0], [7, 0]], [$this->at($s->p, $s->a), $this->at($s->p, $s->b)]);

        $o = $this->order($s, 2, ['state' => 'Johor']);
        foreach (['new', 'processing', 'ready', 'shipped'] as $k) {
            OrderDesk::advance([$o->id], $k, $s->store);
        }
        $r = ReturnDesk::open($o->fresh(), ['token' => null, 'reason' => 'changed', 'parcel' => true, 'refund' => 0, 'note' => null], [$o->items()->sole()->id => 2], $s->sales);
        $this->get("/returns/$r->id")->assertOk()->assertSee('Simpan barang di');
        $this->post("/returns/$r->id/receive", ['good' => [$r->items()->sole()->id => 2], 'damaged' => []])->assertSessionHasNoErrors();
        $this->assertSame([[14, 0], [7, 0]], [$this->at($s->p, $s->a), $this->at($s->p, $s->b)]);
        $this->assertSame($s->b->id, $r->fresh()->warehouse_id);
    }

    public function test_kedai_marketplace_boleh_ikat_dengan_satu_gudang(): void
    {
        $s = $this->two();
        $m = MarketShop::create(['market' => 'shopee', 'ext' => '55', 'claim' => 'shopee:55', 'user_id' => $s->admin->id, 'name' => 'Kedai S', 'access_token' => 'a', 'refresh_token' => 'b', 'expires_at' => now()->addDay(), 'push_stock' => true, 'demo' => true, 'synced_at' => now(), 'since' => now()->subDay()]);
        $l = Listing::create(['market_shop_id' => $m->id, 'item_id' => '1', 'model_id' => '0', 'name' => 'Sambal', 'price' => 1890, 'product_id' => $s->p->id, 'stock' => 15, 'live' => true]);
        $this->assertSame([15, 0], [$l->fresh()->target(), Listing::stale()->count()]);
        $this->actingAs($s->admin)->get('/market')->assertOk()->assertSee('Order dihantar dari');
        $this->put("/market/$m->id/warehouse", ['warehouse' => $s->b->id])->assertSessionHasNoErrors();
        $this->assertSame([5, 1], [$l->fresh()->target(), Listing::stale()->count()]);
        // Order kedai tu keluar dari Johor walaupun pembelinya di Selangor.
        $o = MarketDesk::take($m->fresh(), Shopee::order(['order_sn' => 'S1', 'order_status' => 'READY_TO_SHIP', 'create_time' => now()->timestamp, 'pay_time' => now()->timestamp, 'recipient_address' => ['name' => 'S****i', 'state' => 'Selangor'], 'package_list' => [],
            'item_list' => [['item_id' => 1, 'model_id' => 0, 'item_name' => 'Sambal', 'item_sku' => 'SG-240', 'model_quantity_purchased' => 1, 'model_original_price' => 25, 'model_discounted_price' => 20]]]));
        $this->assertSame([$s->b->id, 4], [$o->fresh()->warehouse_id, $l->fresh()->target()]);
        $l->update(['stock' => 4]);
        $this->assertSame(0, Listing::stale()->count());
        // Gudang yang tak pernah simpan barang tu bermaksud kosong.
        $c = StockDesk::add(['name' => 'Kedah']);
        $m->update(['warehouse_id' => $c->id]);
        $this->assertSame([0, 1], [$l->fresh()->target(), Listing::stale()->count()]);
    }

    public function test_courier_datang_ke_gudang_masing_masing(): void
    {
        config(['services.easyparcel.demo' => true]);
        $s = $this->two();
        CourierLink::create(['access_token' => 'demo', 'demo' => true]);
        $s->team->update(['settings' => ['pickup' => ['grams' => 300, 'length' => 20, 'width' => 15, 'height' => 10]]]);
        $o = [$this->order($s, 1), $this->order($s, 1, ['state' => 'Johor'])];
        $all = Order::whereKey([$o[0]->id, $o[1]->id])->get();
        $this->assertSame(['43000', '81100'], array_values(array_map(fn ($x) => $x['postcode'], ShipDesk::places($all, $s->team->fresh()))));
        $s->b->update(['address' => null]);
        $this->actingAs($s->admin)->post('/shipments/pick', ['tab' => 'new', 'ids' => $all->modelKeys()]);
        $this->get('/shipments/new')->assertOk()->assertSee('Isi dulu alamat ambil parcel di Johor.');
        $s->b->update(['address' => '8, Jalan Contoh']);
        $this->get('/shipments/new')->assertOk()->assertSee('dari Johor');
        // Label sendiri guna alamat gudang yang menghantar.
        $this->get('/orders/labels?one='.$o[1]->id)->assertOk()->assertSee('8, Jalan Contoh');
    }

    public function test_urus_gudang(): void
    {
        $s = $this->two();
        $this->order($s, 1, ['state' => 'Johor']);
        $this->actingAs($s->admin)->get('/warehouses')->assertOk()->assertSee('Pilihan pertama');
        $this->post('/warehouses', ['label' => 'Johor'])->assertSessionHasErrors('label');
        $this->post('/warehouses', ['label' => 'Kedah', 'address' => '3, Jalan X'])->assertSessionHasErrors(['name', 'phone', 'postcode', 'city', 'state']);
        $this->post('/warehouses', ['label' => 'Kedah'])->assertSessionHasNoErrors();
        $k = Warehouse::where('name', 'Kedah')->sole();
        $this->post("/warehouses/$k->id/raise");
        $this->post("/warehouses/$k->id/raise");
        $this->assertSame(['Kedah', 'Kajang', 'Johor'], Warehouse::open()->pluck('name')->all());
        // Gudang berisi atau ada order tak boleh ditutup.
        $this->post("/warehouses/{$s->b->id}/toggle")->assertSessionHasErrors('warehouse');
        $this->post("/warehouses/$k->id/toggle")->assertSessionHasNoErrors();
        $this->assertSame([['Kajang', 0], ['Johor', 1]], Warehouse::open()->get()->map(fn ($w) => [$w->name, $w->rank])->all());
        $this->post("/warehouses/$k->id/toggle");
        $this->assertSame('Kedah', Warehouse::open()->get()->last()->name);
        // Kedai lain tak boleh sentuh.
        $x = $this->shop('B');
        $this->actingAs($x->admin)->put("/warehouses/$k->id", ['label' => 'Curi'])->assertNotFound();
    }

    public function test_batal_dan_baki_tak_boleh_negatif(): void
    {
        $s = $this->two();
        $o = $this->order($s, 2, ['state' => 'Johor']);
        OrderDesk::cancel($o, $s->sales);
        $this->assertSame([5, 0], $this->at($s->p, $s->b));
        $this->expectException(ValidationException::class);
        OrderDesk::adjust($s->p, -6, false, $s->admin, null, $s->b->id);
    }
}
