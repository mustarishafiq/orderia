<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\StockMove;
use App\Support\Dashboard;
use App\Support\OrderDesk;
use Tests\TestCase;

class ReturnTest extends TestCase
{
    private function sent(object $s, int $qty = 3, string $pay = 'paid', array $x = []): Order
    {
        $o = $this->order($s, $qty, ['pay' => $pay] + $x);
        foreach (['new', 'processing', 'ready'] as $from) {
            OrderDesk::advance([$o->id], $from, $s->admin);
        }

        return $o->fresh();
    }

    private function body(Order $o, int $qty, array $x = []): array
    {
        return $x + ['token' => uniqid('r', true), 'reason' => 'damaged', 'parcel' => 1, 'refund' => '18.90', 'qty' => [$o->items()->value('id') => $qty]];
    }

    private function seen(OrderReturn $r, int $good, int $damaged = 0): array
    {
        $id = $r->items()->value('id');

        return ['good' => [$id => $good], 'damaged' => [$id => $damaged]];
    }

    public function test_dari_mula_sampai_duit_dipulangkan(): void
    {
        $s = $this->shop();
        $o = $this->sent($s);
        $this->assertSame(7, $s->p->fresh()->on_hand);
        $this->actingAs($s->sales)->get(route('returns.create', $o))->assertOk();
        $this->post(route('returns.create', $o), $this->body($o, 2))->assertSessionHasNoErrors();
        $r = OrderReturn::sole();
        $this->assertSame(['waiting', 1890, 7], [$r->status, $r->refund, $s->p->fresh()->on_hand]);
        $this->post(route('returns.refund', $r), ['refund' => '18.90'])->assertSessionHasErrors();

        $this->actingAs($s->store)->get(route('returns.show', $r))->assertOk();
        $this->post(route('returns.receive', $r), $this->seen($r, 1, 1))->assertSessionHasNoErrors();
        $this->assertSame(['refund', 8], [$r->fresh()->status, $s->p->fresh()->on_hand]);
        $this->assertSame([1, 8, $o->id], StockMove::where('kind', 'return')->get()->map(fn ($m) => [$m->qty, $m->balance, $m->order_id])->sole());
        $this->post(route('returns.receive', $r), $this->seen($r, 2))->assertSessionHasErrors();
        $this->assertSame(8, $s->p->fresh()->on_hand);

        $this->actingAs($s->sales)->post(route('returns.refund', $r), ['refund' => '18.90', 'ref' => 'TRX1'])->assertSessionHasNoErrors();
        $this->post(route('returns.refund', $r), ['refund' => '18.90'])->assertSessionHasErrors();
        $this->assertSame(['done', 'TRX1', 'shipped'], [$r->fresh()->status, $r->fresh()->refund_ref, $o->fresh()->status]);
        foreach ([route('returns.show', $r), route('orders.show', $o), route('returns', ['tab' => 'all', 'search' => $o->number]), '/orders?tab=returned', '/stock/history'] as $u) {
            $this->get($u)->assertOk();
        }
    }

    public function test_semua_barang_balik_bukan_jualan_lagi(): void
    {
        $s = $this->shop();
        $o = $this->sent($s, 2, 'cod');
        $this->assertSame(1, Dashboard::today()['sum']['n']);
        $this->actingAs($s->store)->post(route('returns.create', $o), $this->body($o, 2, ['reason' => 'undelivered']))->assertSessionHasNoErrors();
        $r = OrderReturn::sole();
        $this->assertSame(0, $r->refund);
        // Parcel yang sedang balik tak boleh tersalah tanda sampai.
        OrderDesk::advance([$o->id], 'shipped', $s->admin);
        $this->assertSame('shipped', $o->fresh()->status);
        $this->post(route('returns.receive', $r), $this->seen($r, 2))->assertSessionHasNoErrors();
        $this->assertSame(['done', 'returned', 10], [$r->fresh()->status, $o->fresh()->status, $s->p->fresh()->on_hand]);
        $this->assertSame([0, 1], [Dashboard::today()['sum']['n'], Dashboard::counts()['returned']]);
        $this->actingAs($s->sales)->post(route('orders.paid', $o));
        $this->assertNull($o->fresh()->paid_at);
        $this->get(route('returns.create', $o))->assertRedirect(route('orders.show', $o));
    }

    public function test_had_bilangan_dan_duit(): void
    {
        $s = $this->shop();
        $o = $this->sent($s, 3);
        $this->actingAs($s->sales);
        foreach ([$this->body($o, 4), $this->body($o, 0), $this->body($o, -1), $this->body($o, 1, ['reason' => 'x']), $this->body($o, 1, ['refund' => '999']), $this->body($o, 1, ['parcel' => 0, 'refund' => '0']), $this->body($o, 1, ['qty' => [999 => 1]])] as $bad) {
            $this->post(route('returns.create', $o), $bad)->assertSessionHasErrors();
        }
        $this->assertSame(0, OrderReturn::count());
        $this->post(route('returns.create', $o), $this->body($o, 2, ['refund' => '60.00']))->assertSessionHasNoErrors();
        // Order RM64.70: RM60 dah dijanjikan, tinggal satu unit dan RM4.70.
        $this->post(route('returns.create', $o), $this->body($o, 2, ['refund' => '1']))->assertSessionHasErrors('qty');
        $this->post(route('returns.create', $o), $this->body($o, 1, ['refund' => '4.71']))->assertSessionHasErrors('refund');
        $r = OrderReturn::sole();
        $this->actingAs($s->admin)->post(route('returns.receive', $r), $this->seen($r, 2, 1))->assertSessionHasErrors();
        $this->post(route('returns.receive', $r), $this->seen($r, 0))->assertSessionHasErrors();
        $this->post(route('returns.receive', $r), $this->seen($r, 1))->assertSessionHasNoErrors();
        $this->post(route('returns.refund', $r), ['refund' => '64.71'])->assertSessionHasErrors('refund');
        $this->post(route('returns.refund', $r), ['refund' => '0'])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->refunded_at);
    }

    public function test_duit_sahaja_batal_dan_tekan_dua_kali(): void
    {
        $s = $this->shop();
        $o = $this->sent($s, 1);
        $f = $this->body($o, 1, ['parcel' => 0]);
        $this->actingAs($s->sales)->post(route('returns.create', $o), $f);
        $this->post(route('returns.create', $o), $f);
        $r = OrderReturn::sole();
        $this->assertSame('refund', $r->status);
        $this->post(route('returns.cancel', $r))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->post(route('returns.create', $o), $this->body($o, 1))->assertSessionHasNoErrors();
        $this->assertSame([2, 9], [OrderReturn::count(), $s->p->fresh()->on_hand]);
    }

    public function test_order_belum_keluar_tak_boleh_dipulangkan(): void
    {
        $s = $this->shop();
        $o = $this->order($s);
        $this->actingAs($s->sales)->post(route('returns.create', $o), $this->body($o, 1))->assertSessionHasErrors();
        $this->get(route('returns.find', ['order' => $o->number]))->assertSessionHasErrors('order');
    }

    public function test_scan_label_atau_tracking(): void
    {
        $s = $this->shop();
        $o = $this->sent($s);
        $o->update(['tracking' => 'JT123']);
        $this->actingAs($s->store);
        foreach (["#$o->number", 'JT123'] as $q) {
            $this->get(route('returns.find', ['order' => $q]))->assertRedirect(route('returns.create', $o));
        }
        $this->post(route('returns.create', $o), $this->body($o, 1));
        $this->get(route('returns.find', ['order' => $o->number]))->assertRedirect(route('returns.show', OrderReturn::sole()));
    }

    public function test_stok_pulangan_isi_order_yang_menunggu(): void
    {
        $s = $this->shop('A', 2);
        $o = $this->sent($s, 2);
        $wait = $this->order($s, 2);
        $this->assertSame('stock', $wait->hold);
        $this->actingAs($s->admin)->post(route('returns.create', $o), $this->body($o, 2));
        $r = OrderReturn::sole();
        $this->post(route('returns.receive', $r), $this->seen($r, 2));
        $this->assertNull($wait->fresh()->hold);
    }

    public function test_peranan_dan_kedai_lain(): void
    {
        $a = $this->shop('A');
        $o = $this->sent($a);
        $this->actingAs($a->store)->post(route('returns.create', $o), $this->body($o, 1, ['refund' => '50', 'parcel' => 0]));
        $r = OrderReturn::sole();
        // Orang stor tak boleh tetapkan duit: ikut harga barang.
        $this->assertSame([1890, true], [$r->refund, $r->parcel]);
        $this->post(route('returns.refund', $r), ['refund' => '1'])->assertForbidden();
        $this->actingAs($a->sales)->post(route('returns.receive', $r), $this->seen($r, 1))->assertForbidden();
        $b = $this->shop('B');
        $this->actingAs($b->admin);
        foreach ([route('returns.show', $r), route('returns.create', $o)] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->post(route('returns.cancel', $r))->assertNotFound();
        $this->get(route('returns', ['tab' => 'all']))->assertDontSee("#$o->number");
        $this->get(route('returns.find', ['order' => $o->number]))->assertSessionHasErrors();
    }
}
