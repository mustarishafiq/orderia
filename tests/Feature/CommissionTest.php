<?php

namespace Tests\Feature;

use App\Models\CommissionPayout;
use App\Models\Order;
use App\Models\Seller;
use App\Support\Commission;
use App\Support\OrderDesk;
use App\Support\Report;
use App\Support\ReturnDesk;
use Tests\TestCase;

class CommissionTest extends TestCase
{
    /** Kedai dengan kadar biasa 10% dan seorang ejen. */
    private function kedai(string $n = 'A'): object
    {
        $s = $this->shop($n, 50);
        Commission::saveUsual($s->team, ['com_kind' => 'percent', 'com_value' => 1000]);
        $s->ejen = Seller::create(['name' => "Ejen $n"]);

        return $s;
    }

    private function siap(object $s, int $qty = 1, array $x = []): Order
    {
        $o = $this->order($s, $qty, $x + ['pay' => 'paid', 'seller_id' => $s->ejen->id]);
        foreach (['new', 'processing', 'ready', 'shipped'] as $from) {
            OrderDesk::advance([$o->id], $from, $s->admin);
        }

        return $o->fresh();
    }

    private function bayar(object $s, int $sum, array $x = [])
    {
        return $this->actingAs($s->admin)->post("/commission/{$s->ejen->id}/pay", $x + ['expected' => $sum, 'token' => uniqid(), 'paid_on' => today()->toDateString()]);
    }

    private function pulang(object $s, Order $o, int $qty): void
    {
        $r = ReturnDesk::open($o, ['token' => null, 'reason' => 'damaged', 'parcel' => true], [$o->items()->value('id') => $qty], $s->admin);
        ReturnDesk::receive($r, [$r->items()->value('id') => ['good' => $qty, 'damaged' => 0]], $s->admin);
        ReturnDesk::refund($r->fresh(), $r->refund, null, $s->admin);
    }

    public function test_kadar_produk_kemudian_penjual_kemudian_kedai(): void
    {
        $s = $this->kedai();
        $x = ['seller_id' => $s->ejen->id];
        // 2 x 18.90 tolak diskaun 1.80 = 36.00, pos tak dikira.
        $lama = $this->order($s, 2, $x + ['discount' => 180]);
        $this->assertSame(360, $lama->fresh()->commission);
        $s->ejen->update(['com_kind' => 'percent', 'com_value' => 250]);
        $this->assertSame(90, $this->order($s, 2, $x + ['discount' => 180])->fresh()->commission);
        $s->p->update(['com_kind' => 'unit', 'com_value' => 300]);
        $this->assertSame(600, $this->order($s, 2, $x)->fresh()->commission);
        $this->assertSame([360, 0], [$lama->fresh()->commission, $this->order($s, 2)->fresh()->commission]);
        // Diskaun yang lebih besar daripada harga barang tak jadikan komisen negatif.
        $s->p->update(['com_kind' => null, 'com_value' => null]);
        $this->assertSame(0, $this->order($s, 1, $x + ['discount' => 2000])->fresh()->commission);
    }

    public function test_sedia_dibayar_bila_sampai_dan_duit_masuk(): void
    {
        $s = $this->kedai();
        $a = $this->siap($s);
        $cod = $this->siap($s, 1, ['pay' => 'cod']);
        $baru = $this->order($s, 1, ['pay' => 'paid', 'seller_id' => $s->ejen->id]);
        $batal = $this->order($s, 1, ['seller_id' => $s->ejen->id]);
        OrderDesk::cancel($batal, $s->admin);
        $ada = fn ($q) => $q->orderBy('orders.id')->pluck('orders.id')->all();
        $this->assertSame([[$a->id], [$cod->id, $baru->id]], [$ada(Commission::ready()), $ada(Commission::waiting())]);
        OrderDesk::confirmPaid($cod, $s->admin);
        $this->assertSame([$a->id, $cod->id], $ada(Commission::ready()));
        $f = Commission::figures(today()->startOfMonth(), today()->addMonth()->startOfMonth())[$s->ejen->id];
        $this->assertSame([3, 5670, 567, 378, 189], [$f->n, $f->sales, $f->commission, $f->ready, $f->waiting]);
        // Pulangan yang belum selesai menahan komisen.
        ReturnDesk::open($a, ['token' => null, 'reason' => 'damaged', 'parcel' => true], [$a->items()->value('id') => 1], $s->admin);
        $this->assertSame([$cod->id], $ada(Commission::ready()));
        $this->assertSame([$cod->id, $baru->id, $a->id], collect([$cod->id])->concat(Commission::waiting()->orderByDesc('orders.id')->pluck('orders.id'))->unique()->values()->all());
        $this->assertSame([], $ada(Commission::ready(null, today()->startOfMonth()->subMonth())));
    }

    public function test_bayar_sekali_sahaja_dengan_bonus_dan_undur(): void
    {
        $s = $this->kedai();
        $o = $this->siap($s, 2);
        $this->actingAs($s->admin)->get("/commission/{$s->ejen->id}/pay")->assertOk()->assertSee("#$o->number")->assertSee('RM3.78');
        $this->bayar($s, 999)->assertSessionHasErrors('expected');
        $this->bayar($s, 378, ['extra' => '-5'])->assertSessionHasErrors('extra');
        $this->bayar($s, 378, ['extra' => 'abc'])->assertSessionHasErrors('extra');
        $this->bayar($s, 378, ['extra' => '10.50', 'extra_note' => 'Bonus raya', 'token' => 'sama'])->assertSessionHasNoErrors();
        $this->bayar($s, 378, ['token' => 'sama'])->assertSessionHasNoErrors();
        $this->bayar($s, 0)->assertSessionHasErrors('expected');
        $p = CommissionPayout::sole();
        $this->assertSame([1, 378, 1050, 1428, 378], [$p->orders, $p->amount, $p->extra, $p->total(), $o->fresh()->commission_paid]);
        foreach (["/commission/payments/$p->id", "/commission/payments/$p->id/print", '/commission?tab=payments', "/commission/{$s->ejen->id}"] as $u) {
            $this->get($u)->assertOk()->assertSee('RM14.28');
        }
        $this->post("/orders/$o->id/seller", ['seller' => ''])->assertSessionHasErrors('seller');
        $this->post("/commission/payments/$p->id/undo")->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 378], [CommissionPayout::count(), $o->fresh()->commission_paid, (int) Commission::ready()->selectRaw('sum('.Commission::DUE.') as n')->value('n')]);
    }

    public function test_barang_dipulangkan_ditolak_dari_bayaran_seterusnya(): void
    {
        $s = $this->kedai();
        $o = $this->siap($s, 4);
        $this->bayar($s, 756)->assertSessionHasNoErrors();
        $this->pulang($s, $o, 1);
        $this->assertSame([567, -189], [$o->fresh()->commission, $o->fresh()->commissionDue()]);
        // Baki negatif sahaja tak boleh dibayar.
        $this->bayar($s, -189)->assertSessionHasErrors('extra');
        $this->siap($s, 2);
        $this->bayar($s, 189)->assertSessionHasNoErrors();
        [$lama, $baru] = CommissionPayout::orderBy('id')->get();
        $this->assertSame([2, 189, 567], [$baru->orders, $baru->amount, $o->fresh()->commission_paid]);
        $this->post("/commission/payments/$lama->id/undo")->assertSessionHasErrors('status');
        $this->post("/commission/payments/$baru->id/undo")->assertSessionHasNoErrors();
        $this->post("/commission/payments/$lama->id/undo")->assertSessionHasNoErrors();
        $this->assertSame(0, $o->fresh()->commission_paid);
        // Semua balik: tiada komisen langsung.
        $this->pulang($s, $o->fresh(), 3);
        $this->assertSame(['returned', 0], [$o->fresh()->status, $o->fresh()->commissionDue()]);
    }

    public function test_kadar_seunit_ikut_unit_yang_tak_balik(): void
    {
        $s = $this->kedai();
        $s->p->update(['com_kind' => 'unit', 'com_value' => 200]);
        $o = $this->siap($s, 3);
        $this->pulang($s, $o, 1);
        $this->assertSame(400, $o->fresh()->commission);
    }

    public function test_untung_dalam_laporan_tolak_komisen(): void
    {
        $s = $this->kedai();
        $o = $this->siap($s, 2);
        $t = Report::between(today(), today())->total();
        $this->assertSame([378, $o->subtotal - 1800 - 378], [$t->commission, $t->profit]);
    }

    public function test_pilih_dan_tukar_penjual(): void
    {
        $s = $this->kedai();
        $lain = $this->kedai('B')->ejen;
        $this->in($s->team);
        $staf = Seller::create(['name' => 'Sales A', 'user_id' => $s->sales->id]);
        $this->actingAs($s->sales)->get('/orders/new')->assertOk()->assertSee('<option value="'.$staf->id.'" selected', false);
        $isi = $this->form(['qty' => [$s->p->id => 1], 'shipping' => '8', 'discount' => '0']);
        $this->post('/orders', ['seller' => $lain->id] + $isi)->assertSessionHasErrors('seller');
        $this->post('/orders', ['seller' => $s->ejen->id] + $isi)->assertSessionHasNoErrors();
        $o = Order::latest('id')->first();
        $this->assertSame([$s->ejen->id, 189], [$o->seller_id, $o->commission]);
        // Staf nampak nama penjual, tapi bukan komisen orang lain, dan tak boleh menukarnya.
        $this->get("/orders/$o->id")->assertOk()->assertSee('Ejen A')->assertDontSee('RM1.89');
        $this->post("/orders/$o->id/seller", ['seller' => $staf->id])->assertForbidden();
        $this->actingAs($s->admin)->get("/orders/$o->id")->assertOk()->assertSee('RM1.89');
        $this->post("/orders/$o->id/seller", ['seller' => $staf->id])->assertSessionHasNoErrors();
        $this->assertSame($staf->id, $o->fresh()->seller_id);
        $this->get("/orders?tab=all&seller=$staf->id")->assertSee("#$o->number");
        $this->get("/orders?tab=all&seller={$s->ejen->id}")->assertDontSee("#$o->number");
        $s->sales->update(['name' => 'Nama Baru']);
        $this->assertSame('Nama Baru', $staf->fresh()->name);
        $this->assertStringContainsString('"Nama Baru",1.89', $this->get('/orders/export.csv?tab=all')->streamedContent());
    }

    public function test_staf_hanya_nampak_komisen_sendiri(): void
    {
        $s = $this->kedai();
        $o = $this->siap($s);
        $this->bayar($s, 189);
        $p = CommissionPayout::sole();
        $this->actingAs($s->sales)->get('/commission')->assertNotFound();
        $staf = Seller::create(['name' => 'Sales A', 'user_id' => $s->sales->id]);
        $this->get('/commission')->assertRedirect("/commission/$staf->id");
        $this->get("/commission/$staf->id")->assertOk();
        foreach (["/commission/{$s->ejen->id}", "/commission/{$s->ejen->id}/export.csv", "/commission/payments/$p->id", "/commission/payments/$p->id/print"] as $u) {
            $this->get($u)->assertNotFound();
        }
        foreach (['/commission/rates', '/commission/export.csv', "/commission/$staf->id/pay"] as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->post("/commission/payments/$p->id/undo")->assertForbidden();
        $this->actingAs($s->store)->get('/commission')->assertForbidden();
        $this->get("/orders/$o->id")->assertOk()->assertDontSee('Ejen A');
        // Kedai lain tak nampak apa-apa.
        $b = $this->kedai('B');
        $this->actingAs($b->admin)->get("/commission/{$s->ejen->id}")->assertNotFound();
        $this->get("/commission/payments/$p->id")->assertNotFound();
    }

    public function test_urus_penjual_dan_kadar(): void
    {
        $s = $this->kedai();
        $this->actingAs($s->admin)->get('/commission')->assertOk()->assertSee('Ejen A');
        $isi = ['name' => 'Kak Yah', 'phone' => '012-345 6789', 'com_kind' => 'percent', 'com_value' => '12.5', 'bank' => 'Bank Contoh', 'account' => '0012 3456 7890'];
        $this->post('/commission/sellers', $isi)->assertSessionHasNoErrors();
        $k = Seller::where('name', 'Kak Yah')->sole();
        $this->assertSame([1250, '001234567890', '60123456789'], [$k->com_value, $k->account, $k->phone]);
        $this->assertStringNotContainsString('001234567890', (string) $k->getRawOriginal('account'));
        $this->post('/commission/sellers', $isi)->assertSessionHasErrors('name');
        $this->post('/commission/sellers', ['name' => 'X', 'com_kind' => 'percent', 'com_value' => '101'])->assertSessionHasErrors('com_value');
        $this->post('/commission/sellers', ['com_kind' => 'usual'])->assertSessionHasErrors('name');
        $this->post('/commission/sellers', ['user' => $s->sales->id, 'com_kind' => 'usual'])->assertSessionHasNoErrors();
        $this->post('/commission/sellers', ['user' => $s->sales->id, 'com_kind' => 'usual'])->assertSessionHasErrors('user');
        $this->put("/commission/sellers/$k->id", ['com_kind' => 'usual', 'com_value' => ''] + $isi)->assertSessionHasNoErrors();
        $this->assertSame([null, false], [$k->fresh()->com_kind, $k->fresh()->active]);
        $this->get('/orders/new')->assertDontSee('Kak Yah');
        $this->put('/commission/rates', ['com_kind' => 'unit', 'com_value' => '2.50'])->assertSessionHasNoErrors();
        $this->post('/commission/rates/products', ['product' => $s->p->id, 'com_kind' => 'percent', 'com_value' => '15'])->assertSessionHasNoErrors();
        $this->get('/commission/rates')->assertOk()->assertSee('RM2.50')->assertSee('15%');
        $this->delete("/commission/rates/products/{$s->p->id}")->assertSessionHasNoErrors();
        $this->assertNull($s->p->fresh()->com_kind);
        $csv = $this->get('/commission/export.csv')->streamedContent();
        $this->assertStringContainsString('Ejen A', $csv);
        $this->get("/commission/{$s->ejen->id}/export.csv")->assertOk();
    }
}
