<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PointMove;
use App\Models\Shopfront;
use App\Models\Warehouse;
use App\Support\CodDesk;
use App\Support\OrderDesk;
use App\Support\PointDesk;
use App\Support\ReturnDesk;
use App\Support\ShopDesk;
use App\Support\TillDesk;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PointTest extends TestCase
{
    /** Kedai dengan mata dihidupkan: 1 mata setiap RM1, 10 mata bernilai RM1. */
    private function kedai(string $n = 'A', array $x = []): object
    {
        $s = $this->shop($n, 100);
        PointDesk::save($s->team, $x + ['on' => true, 'rate' => 1, 'value' => 10, 'min' => 10, 'months' => 12]);
        $s->f = Shopfront::create(['slug' => 'kedai-'.strtolower($n), 'open' => true, 'cod' => true, 'bank' => false, 'pickup' => true]);

        return $s;
    }

    private function siap(object $s, int $qty = 1, array $x = []): Order
    {
        $o = $this->order($s, $qty, $x);
        foreach (['new', 'processing', 'ready', 'shipped'] as $k) {
            OrderDesk::advance([$o->id], $k, $s->sales);
        }

        return $o->fresh();
    }

    private function mata(): int
    {
        $c = Customer::where('phone', '60123456789')->sole();
        $this->assertSame((int) $c->pointMoves()->sum('points'), $c->points);

        return $c->points;
    }

    private function sebab(callable $f): string
    {
        try {
            $f();
        } catch (ValidationException $e) {
            return $e->validator->errors()->first();
        }
        $this->fail('Sepatutnya ditolak.');
    }

    public function test_order_yang_selesai_memberi_mata_sekali_dan_tanpa_pos(): void
    {
        $s = $this->kedai();
        $o = $this->order($s, 2);
        $this->assertSame(0, $this->mata());
        foreach (['new', 'processing', 'ready'] as $k) {
            OrderDesk::advance([$o->id], $k, $s->sales);
        }
        $this->assertSame(0, $this->mata());
        OrderDesk::advance([$o->id], 'shipped', $s->sales);
        $this->assertSame(37, $this->mata());
        PointDesk::earn([$o->id]);
        $this->assertSame(37, $this->mata());
        // Diskaun ditolak dahulu.
        $this->siap($s, 1, ['discount' => 890]);
        $this->assertSame(47, $this->mata());
    }

    public function test_ditutup_dan_marketplace_tak_dapat_mata(): void
    {
        $s = $this->kedai('A', ['on' => false]);
        $lama = $this->siap($s);
        $this->assertSame(0, PointMove::count());
        PointDesk::save($s->team, ['on' => true, 'rate' => 1, 'value' => 10, 'min' => 10, 'months' => null]);
        // Pulangan pada order lama tak memberi mata.
        PointDesk::settle($lama);
        $o = $this->order($s);
        $o->update(['ext' => 'X1', 'status' => 'done']);
        PointDesk::earn([$o->id]);
        $this->assertSame(0, $this->mata());
    }

    public function test_bayaran_cod_yang_menyelesaikan_order_memberi_mata(): void
    {
        $s = $this->kedai();
        $o = $this->order($s);
        foreach (['new', 'processing', 'ready'] as $k) {
            OrderDesk::advance([$o->id], $k, $s->sales);
        }
        CodDesk::pay('jt', [$o->id], ['token' => 'k1', 'expected' => $o->total, 'received' => $o->total, 'received_on' => today()], $s->admin);
        $this->assertSame(['done', 18], [$o->fresh()->status, $this->mata()]);
    }

    public function test_barang_dan_duit_yang_dipulangkan_menarik_balik_mata(): void
    {
        $s = $this->kedai();
        $o = $this->siap($s, 2);
        $o->update(['paid_at' => now()]);
        // Kadar berubah selepas itu, tapi mata ditarik ikut kadar asal.
        PointDesk::save($s->team, ['on' => true, 'rate' => 5, 'value' => 10, 'min' => 10, 'months' => null]);
        $r = ReturnDesk::open($o, ['token' => 'p1', 'reason' => 'damaged', 'parcel' => false, 'refund' => 1000], [], $s->admin);
        $this->assertSame(37, $this->mata());
        ReturnDesk::refund($r, 1000, null, $s->admin);
        $this->assertSame(27, $this->mata());
        // Mata dah dibelanjakan, kemudian semua barang balik: baki jadi negatif.
        PointDesk::swap(Customer::sole(), 2);
        $r = ReturnDesk::open($o, ['token' => 'p2', 'reason' => 'damaged', 'parcel' => true, 'refund' => 0], [$o->items[0]->id => 2], $s->admin);
        ReturnDesk::receive($r, [$r->items[0]->id => ['good' => 2, 'damaged' => 0]], $s->admin);
        $this->assertSame(['returned', -20], [$o->fresh()->status, $this->mata()]);
        $this->assertStringContainsString('belum cukup', $this->sebab(fn () => PointDesk::swap(Customer::sole(), 1)));
    }

    public function test_kod_daripada_mata_hanya_untuk_pemiliknya_dan_sekali(): void
    {
        $s = $this->kedai();
        $this->siap($s, 3);
        $c = Customer::sole();
        $this->assertStringContainsString('RM5', $this->sebab(fn () => PointDesk::swap($c, 6)));
        $k = PointDesk::swap($c, 5);
        $this->assertSame(6, $this->mata());
        $this->assertStringContainsString('nombor telefon lain', $this->sebab(fn () => $this->order($s, 1, ['coupon' => $k->code, 'phone' => '60199999999'])));
        $o = $this->order($s, 1, ['coupon' => $k->code]);
        $this->assertSame([500, 2190], [$o->coupon_off, $o->total]);
        $this->assertStringContainsString('dah habis', $this->sebab(fn () => $this->order($s, 1, ['coupon' => $k->code])));
        $this->assertStringContainsString('dah digunakan', $this->sebab(fn () => PointDesk::undo($k)));
        // Order dibatalkan: kod boleh digunakan semula, atau ditukar balik kepada mata.
        OrderDesk::cancel($o, $s->admin);
        PointDesk::undo($k);
        $this->assertSame(56, $this->mata());
        $this->assertStringContainsString('dah digunakan', $this->sebab(fn () => PointDesk::undo($k)));
        $this->assertStringContainsString('ditutup', $this->sebab(fn () => $this->order($s, 1, ['coupon' => $k->code])));
    }

    public function test_kod_mata_tak_muncul_dan_tak_boleh_diubah_di_promosi(): void
    {
        $s = $this->kedai();
        $this->siap($s, 3);
        $k = PointDesk::swap(Customer::sole(), 5);
        $this->actingAs($s->admin)->get('/promotions')->assertOk()->assertDontSee($k->code);
        $this->actingAs($s->admin)->put("/promotions/codes/$k->id", ['flip' => 1, 'active' => 0])->assertNotFound();
        $this->actingAs($s->admin)->delete("/promotions/codes/$k->id")->assertNotFound();
        $b = Coupon::create(['code' => 'RAYA10', 'off_kind' => 'rm', 'off_value' => 100, 'starts_on' => today()]);
        $this->actingAs($s->admin)->delete("/points/codes/$b->id")->assertNotFound();
    }

    public function test_kod_yang_tamat_memulangkan_mata_dan_mata_lama_luput(): void
    {
        $s = $this->kedai();
        $this->siap($s, 3);
        $k = PointDesk::swap(Customer::sole(), 5);
        $this->travel(PointDesk::DAYS)->days();
        $this->artisan('points:tidy')->assertSuccessful();
        $this->in($s->team);
        $this->assertSame([6, true], [$this->mata(), $k->fresh()->active]);
        $this->travel(1)->days();
        $this->artisan('points:tidy');
        $this->in($s->team);
        $this->assertSame([56, false], [$this->mata(), $k->fresh()->active]);
        $this->travel(11)->months();
        $this->artisan('points:tidy');
        $this->in($s->team);
        $this->assertSame(56, $this->mata());
        $this->travel(2)->months();
        $this->artisan('points:tidy');
        $this->in($s->team);
        $this->assertSame(0, $this->mata());
        $this->artisan('points:tidy');
        $this->in($s->team);
        $this->assertSame(1, PointMove::where('kind', 'expire')->count());
    }

    public function test_pembeli_hanya_nampak_baki_selepas_order_selesai(): void
    {
        $s = $this->kedai();
        $this->siap($s, 3);
        $o = $this->order($s, 1);
        $u = parse_url(ShopDesk::link($o, $s->f), PHP_URL_PATH);
        $this->get($u)->assertOk()->assertSee('Anda akan dapat 18 mata')->assertDontSee('56');
        $this->post("$u/points", ['rm' => 1])->assertNotFound();
        $this->in($s->team);
        foreach (['new', 'processing', 'ready', 'shipped'] as $k) {
            OrderDesk::advance([$o->id], $k, $s->sales);
        }
        $this->get($u)->assertSee('Anda ada 74 mata')->assertSee('18 mata daripada order ini');
        $this->post("$u/points", ['rm' => 99])->assertSessionHasErrors('rm');
        $this->post("$u/points", ['rm' => 7])->assertRedirect("$u#points")->assertSessionHasNoErrors();
        $k = Coupon::sole();
        $this->get($u)->assertSee($k->code)->assertSee('Anda ada 4 mata');
        $this->post(substr($u, 0, -1).(str_ends_with($u, '0') ? '1' : '0').'/points', ['undo' => $k->id])->assertNotFound();
        $this->post("$u/points", ['undo' => 999])->assertNotFound();
        $this->post("$u/points", ['undo' => $k->id])->assertSessionHasNoErrors();
        $this->in($s->team);
        $this->assertSame(74, $this->mata());
    }

    public function test_staf_tukar_di_kaunter_dan_resit_menunjukkan_mata(): void
    {
        $s = $this->kedai();
        $this->siap($s, 3);
        $c = Customer::sole();
        PointDesk::swap($c, 2);
        // Mata dalam kod yang belum digunakan masih dikira, sebab kod lama diganti.
        $this->actingAs($s->sales)->getJson('/customers/find?phone=0123456789')->assertJson(['points' => ['n' => 56, 'most' => 5, 'least' => 1, 'worth' => 560]]);
        $code = $this->actingAs($s->sales)->postJson("/points/customers/$c->id", ['rm' => 5])->assertOk()->json('code');
        $this->assertSame(6, $this->mata());
        $this->actingAs($s->sales)->postJson('/orders/code', ['code' => $code, 'phone' => '0123456789'])->assertOk()->assertJson(['value' => 500, 'phone' => true]);
        $t = TillDesk::open(Warehouse::main()->id, 0, $s->sales);
        $o = OrderDesk::sell($t, ['token' => 'j1', 'expected' => 1390, 'discount' => 0, 'pay_by' => 'qr', 'pay_ref' => null, 'tendered' => null, 'coupon' => $code, 'name' => null, 'phone' => '60123456789', 'seller_id' => null], [$s->p->id => 1], $s->sales);
        $this->assertSame([1390, 19], [$o->total, $this->mata()]);
        $this->actingAs($s->sales)->get("/orders/$o->id/receipt")->assertOk()->assertSee('Baki mata');
    }

    public function test_halaman_mata_dan_siapa_boleh_mengubahnya(): void
    {
        $s = $this->kedai('A', ['on' => false]);
        $this->actingAs($s->admin)->get('/points')->assertOk()->assertSee('Tetapkan mata');
        $isi = ['on' => 1, 'rate' => 2, 'value' => 100, 'min' => 100, 'months' => '6'];
        $this->actingAs($s->sales)->put('/points', $isi)->assertForbidden();
        $this->actingAs($s->store)->get('/points')->assertForbidden();
        $this->actingAs($s->admin)->put('/points', ['rate' => 200] + $isi)->assertSessionHasErrors('value');
        $this->actingAs($s->admin)->put('/points', $isi)->assertSessionHasNoErrors();
        $this->assertEquals(['on' => true, 'rate' => 2, 'value' => 100, 'min' => 100, 'months' => 6], $s->team->fresh()->settings['points']);
        $this->in($s->team);
        $this->siap($s);
        $c = Customer::sole();
        $this->actingAs($s->sales)->get('/points')->assertOk()->assertSee('37 mata');
        $this->actingAs($s->sales)->get("/customers/$c->id")->assertOk()->assertSee('+37')->assertDontSee('p-mata');
        $this->actingAs($s->sales)->post("/points/customers/$c->id/adjust", ['points' => 5])->assertForbidden();
        $this->actingAs($s->admin)->post("/points/customers/$c->id/adjust", ['points' => -50])->assertSessionHasErrors('points');
        $this->actingAs($s->admin)->post("/points/customers/$c->id/adjust", ['points' => 100, 'note' => 'Hari jadi'])->assertSessionHasNoErrors();
        $this->actingAs($s->admin)->get("/customers/$c->id")->assertSee('Hari jadi')->assertSee('+100');
        $this->assertSame(137, $c->fresh()->points);
        $b = $this->kedai('B');
        $this->actingAs($b->admin)->get('/points')->assertOk()->assertDontSee('Siti Hajar');
        $this->actingAs($b->admin)->postJson("/points/customers/$c->id", ['rm' => 1])->assertNotFound();
    }
}
