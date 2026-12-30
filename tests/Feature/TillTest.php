<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoiceLink;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Seller;
use App\Models\StockMove;
use App\Models\TillShift;
use App\Models\Warehouse;
use App\Support\Commission;
use App\Support\OrderDesk;
use App\Support\PickDesk;
use App\Support\StockDesk;
use App\Support\TillDesk;
use Tests\TestCase;

class TillTest extends TestCase
{
    private function open(object $s, int $sen = 10000): TillShift
    {
        return TillDesk::open(Warehouse::main()->id, $sen, $s->sales);
    }

    private function body(object $s, int $qty, array $x = []): array
    {
        return $x + ['token' => uniqid('k', true), 'expected' => $s->p->price * $qty - ($x['discount'] ?? 0), 'discount' => 0, 'pay_by' => 'cash', 'tendered' => '', 'qty' => [$s->p->id => $qty]];
    }

    private function sell(object $s, TillShift $k, int $qty = 1, array $x = []): Order
    {
        $this->actingAs($s->sales)->post(route('counter.sell', $k), $this->body($s, $qty, $x))->assertSessionHasNoErrors()->assertRedirect(route('counter'));
        $this->in($s->team);

        return Order::latest('id')->first();
    }

    public function test_buka_kaunter_jual_dan_tutup_syif(): void
    {
        $s = $this->shop();
        $this->actingAs($s->sales)->get(route('counter'))->assertOk()->assertSee('Mula jual');
        $this->post(route('counter'), ['warehouse' => Warehouse::main()->id, 'opening' => '100.00'])->assertRedirect(route('counter'));
        $k = TillShift::sole();
        $this->get(route('counter'))->assertOk()->assertSee('data-kaunter', false)->assertSee('Sambal A');

        $o = $this->sell($s, $k, 2, ['tendered' => '50.00']);
        $this->assertSame(['done', 'walkin', 'counter', 'paid', 'cash', 3780, 5000, 1220], [$o->status, $o->channel, $o->courier, $o->pay, $o->pay_by, $o->total, $o->tendered, $o->change()]);
        $this->assertNotNull($o->paid_at);
        $this->assertSame([8, 0], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved]);
        $this->assertSame(-2, StockMove::where('kind', 'sale')->sole()->qty);
        $this->get(route('counter'))->assertSee('Beri baki')->assertSee('RM12.20');
        $this->get(route('orders.show', $o))->assertOk()->assertSee('Dijual di kaunter')->assertDontSee('Cetak label');
        $this->get(route('counter.receipt', $o))->assertOk()->assertSee('RM37.80')->assertSee('RM12.20');
        $this->get(route('orders', ['tab' => 'all']))->assertOk()->assertSee('Tunai');

        $this->sell($s, $k, 1, ['pay_by' => 'qr', 'pay_ref' => 'QR1', 'tendered' => '99']);
        $this->assertNull(Order::latest('id')->first()->tendered);
        $this->post(route('counter.cash', $k), ['kind' => 'out', 'amount' => '20', 'note' => 'Masuk bank', 'token' => 'a'])->assertSessionHasNoErrors();
        $this->post(route('counter.cash', $k), ['kind' => 'out', 'amount' => '20', 'note' => 'Masuk bank', 'token' => 'a']);
        $sum = TillDesk::sums($k);
        $this->assertSame([2, 5670, 3780, 2000, 11780], [$sum->n, $sum->rm, $sum->cash, $sum->out, $sum->expected]);
        $this->post(route('counter.cash', $k), ['kind' => 'out', 'amount' => '500', 'note' => 'Terlalu banyak', 'token' => 'b'])->assertSessionHasErrors('amount');

        $this->post(route('counter.close', $k), ['counted' => '115.80'])->assertRedirect(route('counter.shift', $k));
        $k->refresh();
        $this->assertSame([null, 11780, 11580, -200], [$k->live, $k->expected, $k->counted, $k->gap()]);
        $this->get(route('counter.shift', $k))->assertOk()->assertSee('Kurang RM2.00')->assertSee('Masuk bank');
        $this->get(route('counter.print', $k))->assertOk()->assertSee('RM117.80');
        $this->get(route('counter.shifts'))->assertOk()->assertSee('Kurang RM2.00');
        $this->post(route('counter.sell', $k), $this->body($s, 1))->assertSessionHasErrors('shift');
        $this->post(route('counter.close', $k), ['counted' => '1'])->assertSessionHasErrors('shift');
        $this->assertSame(2, Order::count());
    }

    public function test_tekan_dua_kali_hanya_satu_jualan(): void
    {
        $s = $this->shop();
        $k = $this->open($s);
        $b = $this->body($s, 1);
        $this->actingAs($s->sales)->post(route('counter.sell', $k), $b);
        $this->post(route('counter.sell', $k), $b)->assertSessionHasNoErrors();
        $this->assertSame(1, Order::count());
        $this->assertSame(9, $s->p->fresh()->on_hand);
    }

    public function test_harga_tunai_potongan_dan_stok_disemak_semula(): void
    {
        $s = $this->shop();
        $k = $this->open($s);
        $url = route('counter.sell', $k);
        $this->actingAs($s->sales);
        $this->post($url, $this->body($s, 1, ['expected' => 100]))->assertSessionHasErrors('expected');
        $this->post($url, $this->body($s, 1, ['tendered' => '10']))->assertSessionHasErrors('tendered');
        $this->post($url, $this->body($s, 1, ['discount' => 5000, 'expected' => 0]))->assertSessionHasErrors('discount');
        $this->post($url, $this->body($s, 11))->assertSessionHasErrors(['qty' => 'Tinggal 10 unit Sambal A 240 g sahaja di '.Warehouse::main()->name.'.']);
        $s->p->update(['active' => false]);
        $this->post($url, $this->body($s, 1))->assertSessionHasErrors('qty');
        $this->in($s->team);
        $this->assertSame([0, 10, 0, 0], [Order::count(), $s->p->fresh()->on_hand, $s->p->fresh()->reserved, StockMove::where('kind', 'sale')->count()]);
    }

    public function test_tunai_dibundarkan_kepada_lima_sen(): void
    {
        $s = $this->shop();
        $k = $this->open($s);
        $o = $this->sell($s, $k, 1, ['discount' => 3, 'expected' => 1887, 'tendered' => '18.85']);
        $this->assertSame([1887, -2, 1885, 0], [$o->total, $o->rounding, $o->due(), $o->change()]);
        $this->assertSame(11885, TillDesk::sums($k)->expected);
        $this->get(route('counter.receipt', $o))->assertSee('Pembundaran')->assertSee('RM18.85');
        $o = $this->sell($s, $k, 1, ['discount' => 3, 'expected' => 1887, 'pay_by' => 'qr']);
        $this->assertSame([0, 1887], [$o->rounding, $o->due()]);
        $this->post(route('returns.create', $o), ['token' => 'p1', 'reason' => 'changed', 'parcel' => 1, 'good' => 1, 'refund' => '18.87', 'back' => 'cash', 'qty' => [$o->items()->value('id') => 1]])->assertSessionHas('ok', 'Pulangan siap. Beri pelanggan RM18.85.');
        $this->in($s->team);
        $this->assertSame(10000, TillDesk::sums($k)->expected);
    }

    public function test_stok_yang_dah_ditempah_order_lain_tak_boleh_dijual(): void
    {
        $s = $this->shop();
        $k = $this->open($s);
        $this->order($s, 8);
        $this->actingAs($s->sales)->post(route('counter.sell', $k), $this->body($s, 3))->assertSessionHasErrors('qty');
        $this->sell($s, $k, 2);
        $this->assertSame([8, 8], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved]);
    }

    public function test_bundle_tolak_barang_di_dalamnya(): void
    {
        $s = $this->shop();
        $k = $this->open($s);
        $x = Product::create(['name' => 'Combo', 'sku' => 'CB', 'price' => 5000, 'bundle' => true]);
        $x->parts()->sync([$s->p->id => ['qty' => 3]]);
        $this->actingAs($s->sales)->post(route('counter.sell', $k), ['expected' => 10000, 'qty' => [$x->id => 2]] + $this->body($s, 1))->assertSessionHasNoErrors();
        $this->assertSame(4, $s->p->fresh()->on_hand);
        $this->post(route('counter.sell', $k), ['expected' => 10000, 'qty' => [$x->id => 2]] + $this->body($s, 1))->assertSessionHasErrors('qty');
    }

    public function test_pelanggan_disimpan_hanya_kalau_ada_nombor(): void
    {
        $s = $this->shop();
        $k = $this->open($s);
        $this->sell($s, $k);
        $this->assertSame(0, Customer::count());
        $o = $this->sell($s, $k, 1, ['name' => 'Hanis', 'phone' => '011-1000 3001']);
        $this->assertSame(['Hanis', '601110003001'], [$o->customer()->first()->name, $o->phone]);
        $o = $this->sell($s, $k, 1, ['phone' => '011-1000 3001']);
        $this->assertSame('Hanis', $o->name);
        $this->get(route('counter'))->assertSee('wa.me/601110003001', false);
        $this->get(route('customers'))->assertOk();
    }

    public function test_komisen_staf_yang_menjual(): void
    {
        $s = $this->shop();
        Commission::saveUsual($s->team, ['com_kind' => 'percent', 'com_value' => 1000]);
        $x = Seller::create(['name' => 'Sales', 'user_id' => $s->sales->id]);
        $o = $this->sell($s, $this->open($s), 2);
        $this->assertSame([$x->id, 378], [$o->seller_id, $o->commission]);
    }

    public function test_pulangan_di_kaunter_ambil_tunai_dari_laci(): void
    {
        $s = $this->shop();
        $k = $this->open($s);
        $o = $this->sell($s, $k, 2);
        $this->get(route('returns.create', $o))->assertOk()->assertSee('Barang dah ada di sini')->assertDontSee('Tracking pulangan');
        $b = ['token' => 'p1', 'reason' => 'changed', 'parcel' => 1, 'good' => 1, 'refund' => '18.90', 'back' => 'cash', 'qty' => [$o->items()->value('id') => 1]];
        $this->post(route('returns.create', $o), $b)->assertSessionHasNoErrors()->assertSessionHas('ok', 'Pulangan siap. Beri pelanggan RM18.90.');
        $this->post(route('returns.create', $o), $b);
        $this->in($s->team);
        $r = OrderReturn::sole();
        $this->assertSame(['done', 1890, 9], [$r->status, $r->refund, $s->p->fresh()->on_hand]);
        $sum = TillDesk::sums($k);
        $this->assertSame([3780, 1890, 11890], [$sum->cash, $sum->refund, $sum->expected]);
        $this->get(route('returns.show', $r))->assertOk();
        $this->get(route('counter.shift', $k))->assertOk()->assertSee("#$o->number");

        // Barang rosak tak masuk semula ke rak, dan duit melalui bank tak sentuh laci.
        $this->post(route('returns.create', $o), ['token' => 'p2', 'reason' => 'damaged', 'good' => 0, 'back' => 'other', 'refund' => '18.90', 'parcel' => 1, 'qty' => [$o->items()->value('id') => 1]])->assertSessionHasNoErrors();
        $this->in($s->team);
        $this->assertSame(['returned', 9, 11890], [$o->fresh()->status, $s->p->fresh()->on_hand, TillDesk::sums($k)->expected]);
    }

    public function test_laci_tak_cukup_atau_syif_tutup_batalkan_semua(): void
    {
        $s = $this->shop();
        $k = $this->open($s, 0);
        $o = $this->sell($s, $k, 1, ['pay_by' => 'card']);
        $b = ['token' => 'p1', 'reason' => 'changed', 'parcel' => 1, 'good' => 1, 'refund' => '18.90', 'back' => 'cash', 'qty' => [$o->items()->value('id') => 1]];
        $this->post(route('returns.create', $o), $b)->assertSessionHasErrors('refund');
        $this->in($s->team);
        $this->assertSame([0, 9, 'done'], [OrderReturn::count(), $s->p->fresh()->on_hand, $o->fresh()->status]);
        TillDesk::close($k, 0, null, $s->sales);
        $this->post(route('returns.create', $o), $b)->assertSessionHasErrors('back');
    }

    public function test_setiap_tempat_ada_syif_sendiri(): void
    {
        $s = $this->shop();
        $a = Warehouse::main();
        $b = StockDesk::add(['name' => 'Cawangan']);
        $k = $this->open($s);
        $this->actingAs($s->sales)->post(route('counter'), ['warehouse' => $a->id, 'opening' => '0'])->assertSessionHasErrors('warehouse');
        $this->get(route('counter'))->assertOk()->assertSee('Kaunter yang dibuka')->assertDontSee('data-kaunter', false);
        $this->get(route('counter', ['shift' => $k->id]))->assertSee('data-kaunter', false);
        $this->post(route('counter'), ['warehouse' => $b->id, 'opening' => '0'])->assertRedirect();
        $this->in($s->team);
        $k2 = TillShift::where('warehouse_id', $b->id)->sole();
        $this->get(route('counter'))->assertSee("data-kaunter=\"$k2->id\"", false);
        $this->post(route('counter.sell', $k2), $this->body($s, 1))->assertSessionHasErrors('qty');
        $this->in($s->team);
        OrderDesk::adjust($s->p, 4, false, $s->admin, null, $b->id);
        $this->sell($s, $k2);
        $this->assertSame([10, 3], [$s->p->fresh()->freeAt($a->id), $s->p->fresh()->freeAt($b->id)]);
        $this->actingAs($s->admin)->post(route('warehouses.toggle', $b));
        $this->in($s->team);
        $this->assertTrue($b->fresh()->active);
    }

    public function test_hanya_jualan_dan_kedai_sendiri(): void
    {
        $s = $this->shop();
        $k = $this->open($s);
        $o = $this->sell($s, $k);
        $this->actingAs($s->store)->get(route('counter'))->assertForbidden();
        $this->get(route('orders.show', $o))->assertOk();
        $x = $this->shop('B');
        $this->actingAs($x->sales)->get(route('counter.shift', $k->id))->assertNotFound();
        $this->post(route('counter.sell', $k->id), $this->body($x, 1))->assertNotFound();
        $this->get(route('counter.receipt', $o->id))->assertNotFound();
        $this->in($x->team);
        $lain = $this->order($x);
        $this->get(route('counter.receipt', $lain))->assertNotFound();
    }

    public function test_qr_resit_buka_borang_einvois_tanpa_nombor_telefon(): void
    {
        $s = $this->shop();
        InvoiceLink::create(['mode' => 'demo', 'name' => 'Kedai A', 'tin' => 'IG00000000000', 'id_no' => '202600000000', 'activity' => 'Retail', 'msic' => '47912', 'address' => '1, Jalan Contoh', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor', 'ask' => true, 'code' => 'kedai234', 'phone' => '60100000000', 'since' => now()->subMonth()]);
        $o = $this->sell($s, $this->open($s));
        $url = route('ask.order', ['kedai234', $o->number, 'r' => $o->slip()]);
        $this->get(route('counter.receipt', $o))->assertOk()->assertSee('<svg', false);
        $this->assertSame((string) $o->number, PickDesk::number($url));
        auth()->logout();
        $this->flushSession();
        $this->get(route('ask.order', ['kedai234', $o->number, 'r' => str_repeat('0', 12)]))->assertDontSee('name="address"', false);
        $this->get($url)->assertRedirect(route('ask.order', ['kedai234', $o->number]));
        $this->get(route('ask.order', ['kedai234', $o->number]))->assertOk()->assertSee('name="address"', false)->assertSee('name="phone"', false);
        $this->post(route('ask.order', ['kedai234', $o->number]), ['type' => 'person', 'name' => 'Hanis Contoh', 'id_no' => '900101-10-1234', 'phone' => '011-1000 3001', 'address' => '1, Jalan Contoh', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('einvoice_requests', ['order_id' => $o->id]);
    }
}
