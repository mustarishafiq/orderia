<?php

namespace Tests\Feature;

use App\Models\CodPayout;
use App\Models\Order;
use App\Support\CodDesk;
use App\Support\OrderDesk;
use App\Support\ReturnDesk;
use Tests\TestCase;

class CodTest extends TestCase
{
    private function cod(object $s, bool $arrived = true, array $x = []): Order
    {
        $o = $this->order($s, 1, $x);
        foreach (['new', 'processing', 'ready', ...($arrived ? ['shipped'] : [])] as $from) {
            OrderDesk::advance([$o->id], $from, $s->admin);
        }

        return $o->fresh();
    }

    private function save(int $sum, string $received, array $x = [])
    {
        return $this->post('/cod/new', $x + ['expected' => $sum, 'received' => $received, 'received_on' => today()->toDateString(), 'ref' => 'PAY1']);
    }

    public function test_tanda_order_rekod_bayaran_dan_undur(): void
    {
        $s = $this->shop();
        [$a, $b, $c] = [$this->cod($s), $this->cod($s, false), $this->cod($s)];
        $this->actingAs($s->sales)->get('/cod')->assertOk()->assertSee("#$a->number")->assertDontSee("#$b->number");
        $this->get('/cod?tab=transit')->assertOk()->assertSee("#$b->number");
        $this->post('/cod/pick', ['courier' => 'jt', 'ids' => [$a->id, $b->id]])->assertRedirect('/cod/new');
        $this->get('/cod/new')->assertOk()->assertSee('RM53.80');
        $this->save(5380, '60')->assertSessionHasErrors('received');
        $this->save(5380, '50.80')->assertSessionHasNoErrors();
        $p = CodPayout::sole();
        $this->assertSame([2, 5380, 5080, 300], [$p->orders, $p->expected, $p->received, $p->fee()]);
        // Yang masih dalam perjalanan pun ditanda sampai sebab courier dah bayar.
        $this->assertSame(['done', $p->id, null], [$b->fresh()->status, $b->fresh()->cod_payout_id, $c->fresh()->paid_at]);
        $this->save(5380, '50.80')->assertRedirect('/cod');
        foreach (["/cod/$p->id", '/cod?tab=paid', "/orders/$a->id", '/'] as $u) {
            $this->get($u)->assertOk();
        }
        $this->post("/cod/$p->id/undo")->assertSessionHasNoErrors();
        $this->assertSame([0, null, null], [CodPayout::count(), $a->fresh()->paid_at, $a->fresh()->cod_payout_id]);
    }

    public function test_tampal_senarai_courier(): void
    {
        $s = $this->shop();
        $a = $this->cod($s);
        $a->update(['tracking' => 'JT0001']);
        $b = $this->cod($s);
        $ninja = $this->cod($s, true, ['courier' => 'ninja']);
        $paid = $this->cod($s, true, ['pay' => 'paid']);
        $new = $this->order($s);
        [$ids, $miss] = CodDesk::match("jt0001\n#$b->number, $b->number;$ninja->number\t$paid->number $new->number TIADA99", 'jt');
        $this->assertSame([$a->id, $b->id], $ids);
        $this->assertSame([(string) $ninja->number, (string) $paid->number, (string) $new->number, 'TIADA99'], array_column($miss, 0));
        $this->actingAs($s->sales)->post('/cod/pick', ['courier' => 'jt', 'list' => 'JT0001 TIADA99'])->assertRedirect('/cod/new');
        $this->get('/cod/new')->assertSee('TIADA99')->assertSee("#$a->number");
        $this->post('/cod/pick', ['courier' => 'jt', 'list' => ' , '])->assertSessionHasErrors('list');
        $this->post('/cod/pick', ['courier' => 'jt', 'list' => 'TIADA99'])->assertRedirect('/cod/new');
        $this->get('/cod/new')->assertOk();
    }

    public function test_pilih_semua_ikut_courier_dan_carian(): void
    {
        $s = $this->shop();
        [$a, $b] = [$this->cod($s), $this->cod($s)];
        $this->cod($s, true, ['courier' => 'ninja']);
        $this->actingAs($s->sales)->post('/cod/pick', ['courier' => 'jt', 'tab' => 'due', 'all' => 1]);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], session('cod.pick')['ids']);
        $this->post('/cod/pick', ['courier' => 'jt', 'tab' => 'due', 'all' => 1, 'search' => (string) $a->number]);
        $this->assertSame([$a->id], session('cod.pick')['ids']);
        $this->post('/cod/pick', ['courier' => 'jt'])->assertSessionHasErrors('ids');
    }

    public function test_order_yang_berubah_tak_dibayar_senyap(): void
    {
        $s = $this->shop();
        [$a, $b] = [$this->cod($s), $this->cod($s)];
        $this->actingAs($s->sales)->post('/cod/pick', ['courier' => 'jt', 'ids' => [$a->id, $b->id]]);
        OrderDesk::confirmPaid($a, $s->admin);
        $this->save(5380, '53.80')->assertSessionHasErrors('expected');
        $this->assertNull($b->fresh()->paid_at);
        $this->save(2690, '26.90')->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [CodPayout::sole()->orders, CodPayout::sole()->fee()]);
    }

    public function test_tak_boleh_undur_selepas_duit_dipulangkan(): void
    {
        $s = $this->shop();
        $o = $this->cod($s);
        $p = CodDesk::pay('jt', [$o->id], ['token' => null, 'expected' => $o->total, 'received' => $o->total, 'received_on' => today()], $s->sales);
        ReturnDesk::open($o->fresh(), ['token' => null, 'reason' => 'damaged', 'parcel' => true, 'refund' => 500], [$o->items()->value('id') => 1], $s->sales);
        $this->actingAs($s->sales)->post("/cod/$p->id/undo")->assertSessionHasErrors();
        $this->assertNotNull($o->fresh()->paid_at);
    }

    public function test_parcel_yang_sedang_balik_tak_ditanda_sampai(): void
    {
        $s = $this->shop();
        $o = $this->cod($s, false);
        ReturnDesk::open($o, ['token' => null, 'reason' => 'undelivered', 'parcel' => true], [$o->items()->value('id') => 1], $s->sales);
        CodDesk::pay('jt', [$o->id], ['token' => null, 'expected' => $o->total, 'received' => $o->total, 'received_on' => today()], $s->sales);
        $this->assertSame('shipped', $o->fresh()->status);
    }

    public function test_lambat_dikira_ikut_hari_sampai(): void
    {
        $s = $this->shop();
        $o = $this->cod($s);
        $this->assertSame(0, CodDesk::late()->count());
        $this->travel(8)->days();
        $this->assertSame([1, $o->total], [CodDesk::byCourier('due')[0]->late, CodDesk::byCourier('due')[0]->rm]);
    }

    public function test_peranan_dan_kedai_lain(): void
    {
        $a = $this->shop('A');
        $o = $this->cod($a);
        $p = CodDesk::pay('jt', [$o->id], ['token' => null, 'expected' => $o->total, 'received' => $o->total, 'received_on' => today()], $a->sales);
        $x = $this->cod($a);
        $this->actingAs($a->store)->get('/cod')->assertForbidden();
        $this->post("/cod/$p->id/undo")->assertForbidden();
        $this->get('/')->assertOk()->assertDontSee(route('cod'));
        $b = $this->shop('B');
        $this->actingAs($b->admin)->get("/cod/$p->id")->assertNotFound();
        $this->post("/cod/$p->id/undo")->assertNotFound();
        $this->post('/cod/pick', ['courier' => 'jt', 'ids' => [$x->id]]);
        $this->save($x->total, '26.90')->assertSessionHasErrors();
        $this->assertNull(Order::withoutGlobalScopes()->find($x->id)->paid_at);
    }
}
