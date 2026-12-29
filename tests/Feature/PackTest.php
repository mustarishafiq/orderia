<?php

namespace Tests\Feature;

use App\Models\Message;
use App\Models\Order;
use App\Models\PickList;
use App\Models\Product;
use App\Models\Warehouse;
use App\Support\OrderDesk;
use App\Support\PickDesk;
use App\Support\StockDesk;
use Tests\TestCase;

class PackTest extends TestCase
{
    /** Dua order yang sedang diproses, dengan dua produk. */
    private function two(object $s): array
    {
        $s->p->update(['barcode' => '9550000001010']);
        StockDesk::shelf($s->p, Warehouse::main()->id, 'B-1');
        $s->q = Product::create(['name' => 'Kerepek', 'sku' => 'KP-1', 'price' => 500]);
        StockDesk::shelf($s->q, Warehouse::main()->id, 'A-10');
        OrderDesk::adjust($s->q, 50, false, $s->admin);
        $a = $this->order($s, 2);
        $b = OrderDesk::create(['shipping' => 0, 'discount' => 0, 'phone' => '60123456780'] + $this->form(), [$s->p->id => 1, $s->q->id => 3], $s->sales);

        return [$a, $b];
    }

    private function counts(Order $o): array
    {
        return $o->items()->pluck('qty', 'id')->all();
    }

    public function test_senarai_ambil_kumpul_produk_ikut_rak_dan_gerakkan_order_baru(): void
    {
        $s = $this->shop();
        [$a, $b] = $this->two($s);
        $this->actingAs($s->store)->post('/picks', ['tab' => 'new', 'ids' => [$a->id, $b->id]])->assertSessionHasNoErrors()->assertRedirect('/picks/'.PickList::sole()->id);
        $l = PickList::sole();
        $this->assertSame(['processing', 'processing'], Order::orderBy('id')->pluck('status')->all());
        $this->assertSame([['Kerepek', 3, 1], ['Sambal A', 3, 2]], PickDesk::lines($l)->map(fn ($x) => [$x->product->name, $x->need, $x->orders])->all());
        $this->get("/picks/$l->id")->assertOk()->assertSee('A-10')->assertSee('dalam 2 order');
        $this->get("/picks/$l->id/print")->assertOk()->assertSee("#$a->number x2");
        $this->get('/pack')->assertOk()->assertSee('PL-1')->assertSee('0 / 6 unit');
        $this->get("/orders/$a->id")->assertOk()->assertSee('Masuk senarai ambil');
        // Order yang sama tak boleh masuk dua senarai.
        $this->post('/picks', ['tab' => 'processing', 'ids' => [$a->id, $b->id]])->assertSessionHasErrors('ids');
        $this->assertSame(1, PickList::count());
    }

    public function test_rak_disusun_ikut_nombor(): void
    {
        $s = $this->shop();
        $this->two($s);
        foreach (['2', '10', 'A-2', 'A-10', null] as $i => $k) {
            $p[$i] = Product::create(['name' => "P$i", 'sku' => "P-$i", 'price' => 100]);
            StockDesk::shelf($p[$i], Warehouse::main()->id, $k);
            OrderDesk::adjust($p[$i], 9, false, $s->admin);
        }
        $o = OrderDesk::create(['shipping' => 0, 'discount' => 0, 'phone' => '60123456781'] + $this->form(), collect($p)->reverse()->mapWithKeys(fn ($x) => [$x->id => 1])->all(), $s->sales);
        $this->assertSame(['2', '10', 'A-2', 'A-10', null], PickDesk::lines(PickDesk::make([$o->id], $s->store)->sole())->pluck('shelf')->all());
    }

    public function test_tanda_ambil_dihadkan_dan_senarai_siap_sendiri(): void
    {
        $s = $this->shop();
        [$a, $b] = $this->two($s);
        $l = PickDesk::make([$a->id, $b->id], $s->store)->sole();
        $this->actingAs($s->store)->postJson("/picks/$l->id/tick", ['product' => $s->p->id, 'qty' => 99])->assertOk()->assertJson(['done' => false, 'lines' => [[$s->q->id, 3, 0], [$s->p->id, 3, 3]]]);
        $this->postJson("/picks/$l->id/tick", ['product' => $s->q->id, 'qty' => 2])->assertJson(['done' => false]);
        $this->assertSame([$l->id => ['need' => 6, 'got' => 5]], PickDesk::progress(PickList::all()));
        $this->postJson("/picks/$l->id/tick", ['product' => $s->q->id, 'qty' => 3])->assertJson(['done' => true]);
        $this->postJson("/picks/$l->id/tick", ['product' => $s->q->id, 'qty' => 0])->assertJson(['done' => false]);
        $lain = Product::create(['name' => 'Lain', 'sku' => 'L', 'price' => 1]);
        $this->postJson("/picks/$l->id/tick", ['product' => $lain->id, 'qty' => 1])->assertStatus(422);
    }

    public function test_order_batal_keluar_daripada_senarai_dan_barang_diminta_dipulangkan(): void
    {
        $s = $this->shop();
        [$a, $b] = $this->two($s);
        $l = PickDesk::make([$a->id, $b->id], $s->store)->sole();
        PickDesk::tick($l, $s->q->id, 3, $s->store);
        PickDesk::tick($l, $s->p->id, 3, $s->store);
        $this->assertNotNull($l->fresh()->done_at);
        OrderDesk::cancel($b, $s->sales);
        $this->assertSame([[0, 3], [2, 3]], PickDesk::lines($l)->map(fn ($x) => [$x->need, $x->got])->all());
        $this->actingAs($s->store)->get("/picks/$l->id")->assertOk()->assertSee('pulangkan 3')->assertSee('Order dah dibatalkan');
        $this->get("/picks/$l->id/print")->assertOk()->assertDontSee('Kerepek');
    }

    public function test_buang_senarai_lepaskan_order(): void
    {
        $s = $this->shop();
        [$a, $b] = $this->two($s);
        $l = PickDesk::make([$a->id, $b->id], $s->store)->sole();
        $this->actingAs($s->store)->delete("/picks/$l->id")->assertRedirect('/pack');
        $this->assertSame(2, PickDesk::waiting()->count());
        $this->post('/picks', ['take' => 1])->assertSessionHasNoErrors();
        $this->assertSame([1, 2], [PickDesk::waiting()->count(), PickList::sole()->number]);
        $this->post('/picks/'.PickList::sole()->id.'/finish')->assertRedirect('/pack');
        $this->assertSame(0, PickList::open()->count());
    }

    public function test_imbas_cari_order_dan_senarai(): void
    {
        $s = $this->shop();
        [$a, $b] = $this->two($s);
        $l = PickDesk::make([$a->id], $s->store)->sole();
        $b->update(['tracking' => 'PL123456789MY']);
        $this->actingAs($s->store);
        foreach (["$a->number" => "/pack/$a->id", "#$a->number" => "/pack/$a->id", ' PL123456789MY ' => "/pack/$b->id", 'pl-1' => "/picks/$l->id"] as $k => $to) {
            $this->get('/pack/find?'.http_build_query(['code' => $k]))->assertRedirect($to);
        }
        $this->get('/pack/find?code=9550000001010')->assertRedirect('/pack')->assertSessionHasErrors('code');
        $this->get("/pack/$b->id")->assertOk()->assertSee('9550000001010')->assertSee('Rak B-1');
    }

    public function test_pack_semak_kiraan_dan_rekod_siapa(): void
    {
        $s = $this->shop();
        [$a, $b] = $this->two($s);
        PickDesk::make([$b->id], $s->store);
        $this->actingAs($s->store);
        $n = $this->counts($b);
        $kurang = $n;
        $kurang[array_key_last($n)]--;
        foreach ([$kurang, array_slice($n, 0, 1, true), $n + [99999 => 1], $this->counts($a)] as $salah) {
            $this->post("/pack/$b->id", ['n' => $salah])->assertRedirect("/pack/$b->id")->assertSessionHasErrors('count');
        }
        $this->assertSame('processing', $b->fresh()->status);
        $this->post("/pack/$b->id", ['n' => $n, 'hand' => 1])->assertRedirect('/pack')->assertSessionHas('packed', $b->id);
        $this->assertSame('ready', $b->fresh()->status);
        $e = $b->events()->where('kind', 'ready')->sole();
        $this->assertSame([$s->store->id, '1 daripada 4 unit dikira tanpa imbas'], [$e->user_id, $e->note]);
        $this->get('/pack')->assertOk()->assertSee("Order #$b->number siap dipack")->assertSee($s->store->name);
        // Orang lain imbas parcel yang sama.
        $this->post("/pack/$b->id", ['n' => $n])->assertRedirect('/pack')->assertSessionHasErrors('order');
        $this->assertSame(1, $b->events()->where('kind', 'ready')->count());
        // Order baru terus dipack, tanpa perlu tekan Proses dulu.
        $this->post("/pack/$a->id", ['n' => $this->counts($a)])->assertSessionHas('packed');
        $this->assertSame(['ready', 'processing', 'created'], $a->events()->whereIn('kind', ['created', 'processing', 'ready'])->pluck('kind')->all());
        // Stok keluar masa serah kepada courier, bukan masa pack.
        $this->assertSame(10, $s->p->fresh()->on_hand);
    }

    public function test_order_bermasalah_dihentikan(): void
    {
        $s = $this->shop();
        [$a, $b] = $this->two($s);
        $this->actingAs($s->store);
        $stop = fn (Order $o, string $say) => $this->get("/pack/$o->id")->assertRedirect('/pack')->assertSessionHas('stop', $o->id) && $this->assertStringContainsString($say, session('errors')->first());
        OrderDesk::cancel($a, $s->sales);
        $stop($a, 'jangan hantar');
        $b->update(['ext' => 'X1', 'channel' => 'shopee', 'ext_status' => 'IN_CANCEL']);
        $stop($b, 'minta batalkan');
        $this->post("/pack/$b->id", ['n' => $this->counts($b)])->assertSessionHasErrors('order');
        $this->post('/picks', ['ids' => [$b->id]])->assertSessionHasErrors('ids');
        $b->update(['ext_status' => 'READY_TO_SHIP']);
        $this->get("/pack/$b->id")->assertOk();
        $c = $this->order($s, 1, ['address' => null, 'phone' => '60123456782']);
        $this->assertSame('address', $c->hold);
        $stop($c, 'Alamat');
    }

    public function test_peranan_dan_syarikat_lain_tak_boleh_masuk(): void
    {
        $s = $this->shop();
        [$a] = $this->two($s);
        $l = PickDesk::make([$a->id], $s->store)->sole();
        $this->actingAs($s->sales)->get('/pack')->assertForbidden();
        $this->post("/pack/$a->id", ['n' => $this->counts($a)])->assertForbidden();
        $this->get("/orders/$a->id")->assertOk()->assertDontSee("/pack/$a->id");
        $z = $this->shop('B');
        $this->actingAs($z->store)->get("/pack/$a->id")->assertNotFound();
        $this->get("/picks/$l->id")->assertNotFound();
        $this->postJson("/picks/$l->id/tick", ['product' => $s->p->id, 'qty' => 1])->assertNotFound();
        $this->get("/pack/find?code=$a->number")->assertSessionHasErrors('code');
        $this->post('/picks', ['ids' => [$a->id]])->assertSessionHasErrors('ids');
        $this->get('/pack')->assertOk()->assertDontSee('PL-1');
    }

    public function test_barcode_tak_boleh_sama_dengan_produk_lain(): void
    {
        $s = $this->shop();
        $d = ['name' => 'Baru', 'sku' => 'BR-1', 'price' => '5.00'];
        $this->actingAs($s->admin)->post('/products', ['barcode' => ' abc 1 ', 'shelf' => ' A-3 '] + $d)->assertSessionHasNoErrors();
        $x = Product::where('sku', 'BR-1')->sole();
        $this->assertSame(['ABC 1', 'A-3'], [$x->barcode, $x->shelfAt(Warehouse::main()->id)]);
        $this->post('/products', ['barcode' => 'abc 1', 'sku' => 'BR-2'] + $d)->assertSessionHasErrors('barcode');
        $this->post('/products', ['barcode' => 'SG-240', 'sku' => 'BR-2'] + $d)->assertSessionHasErrors('barcode');
        $this->post('/products', ['sku' => 'abc 1'] + $d)->assertSessionHasErrors('sku');
        // Tanpa barcode boleh banyak.
        $this->post('/products', ['sku' => 'BR-3', 'barcode' => ''] + $d)->assertSessionHasNoErrors();
        $this->post('/products', ['sku' => 'BR-4'] + $d)->assertSessionHasNoErrors();
    }

    public function test_hantar_semula_semua_mesej_gagal(): void
    {
        $s = $this->shop();
        [$a, $b] = $this->two($s);
        $msg = fn ($o, $x = []) => Message::create($x + ['order_id' => $o?->id, 'channel' => 'wa', 'kind' => 'received', 'to' => '60123', 'data' => ['lang' => 'ms', 'v' => []], 'status' => 'failed', 'error' => 'Sebab', 'demo' => true, 'next_at' => now()]);
        Message::query()->delete();
        $msg($a);
        $msg($b);
        $msg($a, ['kind' => 'paid', 'created_at' => now()->subDays(3)]);
        $msg($b, ['kind' => 'paid', 'channel' => 'mail']);
        $this->actingAs($s->sales)->get('/messages?show=failed')->assertOk()->assertSee('Hantar semula semua')->assertSee('3 mesej yang gagal');
        $this->get('/messages')->assertOk()->assertDontSee('Hantar semula ke');
        $this->post('/messages/again')->assertSessionHas('ok', '2 mesej sedang dihantar semula. 1 tak boleh dihantar. Semak nombor telefon atau emailnya.');
        $this->assertSame(2, Message::where('status', 'failed')->count());
        $this->post('/messages/again')->assertSessionHasErrors('message');
        $this->actingAs($s->store)->post('/messages/again')->assertForbidden();
    }
}
