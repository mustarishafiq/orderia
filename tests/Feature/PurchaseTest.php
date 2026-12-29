<?php

namespace Tests\Feature;

use App\Models\Purchase;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Support\OrderDesk;
use App\Support\PurchaseDesk;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    private function buy(object $s, int $qty = 20, int $cost = 1000, array $x = [], bool $go = true): Purchase
    {
        $this->in($s->team);
        $sup = Supplier::firstOrCreate(['name' => 'Pembekal A']);
        $p = PurchaseDesk::save(null, $x + ['supplier_id' => $sup->id, 'shipping' => 0], [$s->p->id => ['qty' => $qty, 'cost' => $cost]], $s->admin);
        $go && PurchaseDesk::order($p);

        return $p->fresh();
    }

    private function take(object $s, Purchase $p, int $good, int $bad = 0, string $token = ''): int
    {
        return PurchaseDesk::receive($p, [$p->items[0]->id => ['good' => $good, 'damaged' => $bad]], $token ?: uniqid('t', true), null, $s->store);
    }

    private function borang(object $s, array $x = []): array
    {
        return $x + ['token' => uniqid('t', true), 'supplier_id' => Supplier::firstOrCreate(['name' => 'Pembekal A'])->id, 'shipping' => '10.00', 'recost' => 1, 'items' => [$s->p->id => ['qty' => 20, 'cost' => '9.50']]];
    }

    public function test_borang_belian_simpan_dan_pesan(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->post('/purchases', $this->borang($s, ['then' => 'order', 'token' => 'sama']))->assertSessionHasNoErrors();
        $p = Purchase::sole();
        $this->assertSame([1001, 'ordered', 19000, 1000, 20000], [$p->number, $p->status, $p->subtotal, $p->shipping, $p->total]);
        $this->assertSame(today()->addDays(7)->toDateString(), $p->expect_on->toDateString());
        $this->assertSame($p->supplier_id, $s->p->fresh()->supplier_id);
        $this->assertSame(10, $s->p->fresh()->on_hand);
        $this->post('/purchases', $this->borang($s, ['token' => 'sama']));
        $this->assertSame(1, Purchase::count());
        $this->post('/purchases', $this->borang($s));
        $this->assertSame([1002, 'draft'], [Purchase::latest('id')->first()->number, Purchase::latest('id')->first()->status]);
    }

    public function test_borang_salah_ditolak(): void
    {
        $s = $this->shop();
        $b = $this->shop('B');
        $lain = Supplier::create(['name' => 'Rahsia B']);
        $this->in($s->team);
        $this->actingAs($s->admin);
        $l = fn ($q, $c) => ['items' => [$s->p->id => ['qty' => $q, 'cost' => $c]]];
        foreach ([['items' => []], $l(0, '1'), $l(1, '-1'), $l('x', '1'), ['items' => [$b->p->id => ['qty' => 1, 'cost' => '1']]], ['supplier_id' => $lain->id], ['supplier_id' => '', 'then' => 'order'], ['shipping' => '-1'], ['expect_on' => 'esok'], ['items' => 'x'], ['items' => [$s->p->id => 'x']]] as $x) {
            $this->post('/purchases', $this->borang($s, $x))->assertSessionHasErrors();
        }
        $this->assertSame(0, Purchase::count());
        $this->post('/purchases', $this->borang($s, ['supplier_id' => '']))->assertSessionHasNoErrors();
        $this->post(route('purchases.order', Purchase::sole()))->assertSessionHasErrors('supplier_id');
    }

    public function test_terima_sebahagian_kemudian_habis(): void
    {
        $s = $this->shop();
        $p = $this->buy($s);
        $this->actingAs($s->store)->post(route('purchases.receive', $p), ['token' => 'a', 'good' => [$p->items[0]->id => 12], 'damaged' => [$p->items[0]->id => 3], 'note' => 'DO 1'])->assertSessionHasNoErrors();
        $i = $p->items()->first();
        $this->assertSame(['partial', 12, 3, 8, 22], [$p->fresh()->status, $i->got, $i->damaged, $i->left(), $s->p->fresh()->on_hand]);
        $m = StockMove::latest('id')->first();
        $this->assertSame(['buy', 12, 22, $p->id], [$m->kind, $m->qty, $m->balance, $m->purchase_id]);
        // Tekan dua kali tak tambah stok dua kali.
        $this->post(route('purchases.receive', $p), ['token' => 'a', 'good' => [$i->id => 8]]);
        $this->assertSame(22, $s->p->fresh()->on_hand);
        $this->post(route('purchases.receive', $p), ['token' => 'b', 'good' => [$i->id => 9]])->assertSessionHasErrors('seen');
        $this->post(route('purchases.receive', $p), ['token' => 'b', 'good' => [$i->id => 0]])->assertSessionHasErrors('seen');
        $this->post(route('purchases.receive', $p), ['token' => 'b', 'good' => [$i->id => 8]])->assertSessionHasNoErrors();
        $this->assertSame(['done', 30], [$p->fresh()->status, $s->p->fresh()->on_hand]);
        $this->post(route('purchases.receive', $p), ['token' => 'c', 'good' => [$i->id => 1]])->assertSessionHasErrors('status');
        $this->get('/stock/history')->assertOk()->assertSee('PO-1001');
    }

    public function test_barang_sampai_lepaskan_order_menunggu(): void
    {
        $s = $this->shop('A', 1);
        $o = $this->order($s, 5);
        $this->assertSame('stock', $o->hold);
        $this->assertSame(1, $this->take($s, $this->buy($s), 20));
        $this->assertNull($o->fresh()->hold);
        $this->assertSame([21, 5], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved]);
    }

    public function test_kos_purata_termasuk_penghantaran(): void
    {
        $s = $this->shop();
        // 10 unit lama RM9, 20 unit baru RM12 campur RM1 penghantaran seunit.
        $this->take($s, $this->buy($s, 20, 1200, ['shipping' => 2000]), 20);
        $this->assertSame(1167, $s->p->fresh()->cost);
        $this->take($s, $this->buy($s, 5, 5000, ['recost' => false]), 5);
        $this->assertSame(1167, $s->p->fresh()->cost);
        $s->p->fresh()->update(['cost' => 0]);
        $this->take($s, $this->buy($s, 5, 700), 5);
        $this->assertSame(700, $s->p->fresh()->cost);
    }

    public function test_tutup_batal_dan_bayar(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin);
        $p = $this->buy($s, 20, 1000, ['shipping' => 500]);
        $this->post(route('purchases.close', $p))->assertSessionHasErrors('status');
        $this->take($s, $p, 15);
        $this->post(route('purchases.cancel', $p))->assertSessionHasErrors('status');
        $this->get(route('purchases.edit', $p))->assertRedirect(route('purchases.show', $p));
        $this->put(route('purchases.update', $p), $this->borang($s))->assertSessionHasErrors('status');
        $this->post(route('purchases.close', $p))->assertSessionHasNoErrors();
        $this->assertSame(['done', 15500], [$p->fresh()->status, $p->fresh()->total]);
        $this->post(route('purchases.pay', $p), ['amount' => '155.00', 'ref' => 'MBB 1'])->assertSessionHasNoErrors();
        $this->assertSame([15500, 'MBB 1'], [$p->fresh()->paid, $p->fresh()->paid_ref]);
        $this->post(route('purchases.pay', $p), ['amount' => '1'])->assertSessionHasErrors('status');
        $this->delete(route('purchases.unpay', $p));
        $this->assertNull($p->fresh()->paid_at);
        $this->get(route('purchases.show', $p))->assertDontSee('Terlebih bayar');
        $this->post(route('purchases.pay', $p), ['amount' => '205.00']);
        $this->get(route('purchases.show', $p))->assertSee('Terlebih bayar RM50.00');

        $q = $this->buy($s);
        $this->post(route('purchases.cancel', $q))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $q->fresh()->status);
        $this->expectException(ValidationException::class);
        $this->take($s, $q, 1);
    }

    public function test_cadangan_ikut_jualan_dan_barang_dalam_perjalanan(): void
    {
        $s = $this->shop('A', 40);
        $this->assertCount(0, PurchaseDesk::needs());
        // 21 unit seminggu: 3 sehari. Dalam 7 hari menunggu perlu 21, campur minimum 3.
        $this->order($s, 21);
        $n = PurchaseDesk::needs()->sole();
        $this->assertSame([3.0, 19, 0, 6], [(float) $n->day, $n->ready, $n->coming, $n->days]);
        $this->assertSame(3 * 37 + 3 - 19, $n->buy);
        $this->actingAs($s->admin)->get('/purchases')->assertOk()->assertSee('Sambal A')->assertSee('Belum ada supplier');
        $this->post(route('purchases.pick'), ['ids' => [$s->p->id], 'qty' => [$s->p->id => 95]])->assertSessionHasNoErrors();
        $p = Purchase::sole();
        $this->assertSame(['draft', 95, 900], [$p->status, $p->items[0]->qty, $p->items[0]->cost]);
        $this->assertSame(95, PurchaseDesk::needs()->sole()->draft);
        $p->update(['supplier_id' => Supplier::create(['name' => 'Pembekal A'])->id]);
        PurchaseDesk::order($p);
        $this->assertCount(0, PurchaseDesk::needs());
        $this->post(route('purchases.pick'), [])->assertSessionHasErrors('ids');
    }

    public function test_had_peranan_dan_kedai_lain(): void
    {
        $s = $this->shop();
        $p = $this->buy($s, 20, 1234);
        $this->actingAs($s->store);
        $this->get('/purchases')->assertOk()->assertSee('PO-1001')->assertDontSee('RM246.80');
        $this->get(route('purchases.show', $p))->assertOk()->assertSee('Terima barang')->assertDontSee('RM12.34')->assertDontSee('RM246.80');
        foreach (['/purchases/new', '/suppliers', "/purchases/$p->id/edit", "/purchases/$p->id/print"] as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->post(route('purchases.cancel', $p))->assertForbidden();
        $this->post(route('purchases.pay', $p), ['amount' => 1])->assertForbidden();
        $this->actingAs($s->sales)->get('/purchases')->assertForbidden();
        $this->get('/stock/history')->assertOk();
        $b = $this->shop('B');
        $this->actingAs($b->admin);
        foreach (["/purchases/$p->id", "/purchases/$p->id/edit", "/purchases/$p->id/print"] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->post(route('purchases.receive', $p), ['token' => 'x', 'good' => [1 => 1]])->assertNotFound();
        $this->put(route('suppliers.update', $p->supplier_id), ['name' => 'x', 'lead_days' => 1])->assertNotFound();
        foreach (['/purchases', '/purchases?tab=all', '/suppliers', '/purchases/new'] as $u) {
            $this->get($u)->assertOk()->assertDontSee('Pembekal A')->assertDontSee('Sambal A');
        }
    }

    public function test_supplier_dan_semua_halaman(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin);
        $f = ['name' => ' Dapur  Mak Teh ', 'phone' => '012-345 6789', 'lead_days' => 3, 'note' => '<script>alert(1)</script>'];
        $this->post('/suppliers', $f)->assertSessionHasNoErrors();
        $x = Supplier::sole();
        $this->assertSame(['Dapur Mak Teh', '60123456789', 3], [$x->name, $x->phone, $x->lead_days]);
        $this->post('/suppliers', $f)->assertSessionHasErrors('name');
        $this->put(route('suppliers.update', $x), $f + ['active' => 1])->assertSessionHasNoErrors();
        $p = $this->buy($s, 20, 1000, ['supplier_id' => $x->id, 'note' => '<script>alert(1)</script>', 'expect_on' => today()->subDay()->toDateString()]);
        $d = $this->buy($s, 5, 1000, ['supplier_id' => null], false);
        foreach (['/purchases', '/purchases?tab=coming', '/purchases?tab=draft', '/purchases?tab=done', '/purchases?tab=all&search=po-1001', '/purchases?tab[]=x&search[]=y', '/purchases/new?supplier='.$x->id, "/purchases/$p->id", "/purchases/$p->id/edit", "/purchases/$p->id/print", "/purchases/$d->id", "/purchases/$d->id/edit", "/purchases/$d->id/print", '/suppliers?search=mak'] as $u) {
            $this->get($u)->assertOk()->assertDontSee('<script>alert(1)', false);
        }
        $this->get('/purchases?tab=coming')->assertSee('Lambat');
        $this->get('/purchases?tab=all&search=po-1001')->assertSee('PO-1001')->assertDontSee('PO-1002');
        $this->put(route('suppliers.update', $x), $f);
        $this->post('/purchases', $this->borang($s, ['supplier_id' => $x->id]))->assertSessionHasErrors('supplier_id');
        $this->put(route('purchases.update', $p), $this->borang($s, ['supplier_id' => $x->id]))->assertSessionHasNoErrors();
    }

    public function test_stok_kurang_dari_tempahan_masih_betul_selepas_terima(): void
    {
        $s = $this->shop('A', 4);
        $o = $this->order($s, 4);
        OrderDesk::advance([$o->id], 'new', $s->store);
        $this->take($s, $this->buy($s, 6), 6);
        $this->assertSame([10, 4, 6], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved, $s->p->fresh()->free()]);
    }
}
