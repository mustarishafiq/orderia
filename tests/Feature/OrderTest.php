<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\StockMove;
use App\Support\OrderDesk;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderTest extends TestCase
{
    public function test_borang_order_manual_simpan_semua(): void
    {
        $s = $this->shop();
        $this->actingAs($s->sales)->post('/orders', $this->form(['qty' => [$s->p->id => 2], 'discount' => '1.50']))->assertRedirect()->assertSessionHasNoErrors();
        $o = Order::sole();
        $this->assertSame([1001, 'new', null, 3780, 800, 150, 4430], [$o->number, $o->status, $o->hold, $o->subtotal, $o->shipping, $o->discount, $o->total]);
        $this->assertSame('60123456789', $o->phone);
        $this->assertSame([10, 2, 8], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved, $s->p->fresh()->free()]);
        $this->assertSame('Siti Hajar', Customer::sole()->name);
    }

    public function test_tekan_simpan_dua_kali_jadi_satu_order(): void
    {
        $s = $this->shop();
        $f = $this->form(['qty' => [$s->p->id => 1], 'token' => 'sama']);
        $this->actingAs($s->sales)->post('/orders', $f);
        $this->post('/orders', $f)->assertRedirect(route('orders.show', Order::sole()));
        $this->assertSame(1, $s->p->fresh()->reserved);
    }

    public function test_harga_dari_server_bukan_borang(): void
    {
        $s = $this->shop();
        $this->actingAs($s->sales)->post('/orders', $this->form(['qty' => [$s->p->id => 1], 'price' => 1, 'total' => 1, 'team_id' => 99, 'status' => 'done']));
        $this->assertSame([2690, 'new', $s->team->id], [Order::sole()->total, Order::sole()->status, Order::sole()->team_id]);
    }

    public function test_borang_salah_ditolak(): void
    {
        $s = $this->shop();
        $this->actingAs($s->sales);
        foreach ([['qty' => []], ['qty' => [$s->p->id => -1]], ['qty' => [999 => 1]], ['courier' => 'x'], ['channel' => 'shopee'], ['pay' => 'x'], ['postcode' => '4300'], ['phone' => '12'], ['discount' => '100']] as $bad) {
            $this->post('/orders', $this->form($bad + ['qty' => [$s->p->id => 1]]))->assertSessionHasErrors();
        }
        $this->assertSame(0, Order::count());
        $this->assertSame(0, $s->p->fresh()->reserved);
    }

    public function test_stok_tak_cukup_ditahan_dan_siap_sendiri_ikut_giliran(): void
    {
        $s = $this->shop('A', 2);
        $a = $this->order($s, 3);
        $b = $this->order($s, 2);
        $c = $this->order($s, 2);
        $this->assertSame(['stock', null, 'stock'], [$a->hold, $b->hold, $c->hold]);
        $this->actingAs($s->store)->post(route('stock.adjust', $s->p), ['kind' => 'in', 'qty' => 3])->assertSessionHasNoErrors();
        $this->assertSame([null, null, 'stock'], [$a->fresh()->hold, $b->fresh()->hold, $c->fresh()->hold]);
        $this->assertSame([5, 5], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved]);
        OrderDesk::cancel($a, $s->sales);
        $this->assertNull($c->fresh()->hold);
        $this->assertSame(4, $s->p->fresh()->reserved);
    }

    public function test_alamat_dulu_kemudian_bayaran(): void
    {
        $s = $this->shop();
        $o = $this->order($s, 1, ['address' => null, 'pay' => 'bank']);
        $this->assertSame('address', $o->hold);
        $this->actingAs($s->sales)->put(route('orders.update', $o), $this->form())->assertSessionHasNoErrors();
        $this->assertSame('unpaid', $o->fresh()->hold);
        $this->post(route('orders.paid', $o));
        $this->assertNull($o->fresh()->hold);
        $this->assertNotNull($o->fresh()->paid_at);
        $this->assertNull($this->order($s, 1, ['address' => null, 'courier' => 'self'])->hold);
    }

    public function test_aliran_penuh_tolak_stok_sekali_sahaja(): void
    {
        $s = $this->shop();
        $o = $this->order($s, 3);
        $this->actingAs($s->store);
        foreach (['new', 'processing', 'ready', 'shipped'] as $from) {
            $this->post('/orders/move', ['from' => $from, 'one' => $o->id])->assertSessionHasNoErrors();
            $this->post('/orders/move', ['from' => $from, 'one' => $o->id]);
        }
        $this->assertSame('done', $o->fresh()->status);
        $this->assertSame([7, 0], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved]);
        $this->assertSame([-3, 7], [StockMove::where('kind', 'ship')->sole()->qty, StockMove::where('kind', 'ship')->sole()->balance]);
        $this->actingAs($s->sales)->post(route('orders.cancel', $o))->assertSessionHasErrors('status');
        $this->assertSame('done', $o->fresh()->status);
    }

    public function test_order_bermasalah_tak_boleh_diproses(): void
    {
        $s = $this->shop();
        $o = $this->order($s, 1, ['pay' => 'bank']);
        $this->actingAs($s->store)->post('/orders/move', ['from' => 'new', 'one' => $o->id]);
        $this->assertSame('new', $o->fresh()->status);
    }

    public function test_pukal_semua_ikut_tapisan(): void
    {
        $s = $this->shop('A', 900);
        for ($i = 0; $i < 450; $i++) {
            $this->order($s, 1, ['courier' => $i % 3 ? 'jt' : 'ninja']);
        }
        $this->order($s, 1, ['pay' => 'bank']);
        $this->actingAs($s->store)->post('/orders/move', ['from' => 'new', 'all' => 1, 'tab' => 'new', 'courier' => 'jt']);
        $this->assertSame([300, 151], [Order::where('status', 'processing')->count(), Order::where('status', 'new')->count()]);
        OrderDesk::advance(Order::where('status', 'processing')->pluck('id'), 'processing', $s->store);
        $this->assertSame(300, OrderDesk::advance(Order::where('status', 'ready')->pluck('id'), 'ready', $s->store));
        $this->assertSame([600, 151], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved]);
        $this->assertSame(600, StockMove::orderByDesc('id')->first()->balance);
    }

    public function test_batal_pulangkan_stok_dan_stok_tak_boleh_bawah_tempahan(): void
    {
        $s = $this->shop();
        $o = $this->order($s, 4);
        try {
            OrderDesk::adjust($s->p, 3, true, $s->store);
            $this->fail('Stok jatuh bawah tempahan.');
        } catch (ValidationException) {
        }
        $this->actingAs($s->sales)->post(route('orders.cancel', $o), ['why' => 'Pelanggan tukar fikiran'])->assertSessionHasNoErrors();
        $this->post(route('orders.cancel', $o))->assertSessionHasErrors();
        $this->assertSame([10, 0], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved]);
    }

    public function test_tukar_harga_tak_ubah_order_lama(): void
    {
        $s = $this->shop();
        $o = $this->order($s);
        $s->p->update(['price' => 9900, 'name' => 'Lain']);
        $this->assertSame([1890, 'Sambal A'], [$o->items()->first()->price, $o->items()->first()->name]);
    }

    public function test_label_dan_csv(): void
    {
        $s = $this->shop();
        $o = $this->order($s, 2, ['name' => '=HYPERLINK("x")']);
        $x = $this->order($s, 1, ['name' => 'Dah Batal']);
        OrderDesk::cancel($x, $s->sales);
        $this->actingAs($s->store)->post('/orders/labels', ['ids' => [$o->id, $x->id]])->assertOk()->assertSee('<svg', false)->assertSee('RM45.80')->assertDontSee('Dah Batal');
        $this->assertNotNull($o->fresh()->printed_at);
        $csv = $this->actingAs($s->sales)->get('/orders/export.csv?tab=all')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertSame(3, substr_count($csv, "\n"));
    }
}
