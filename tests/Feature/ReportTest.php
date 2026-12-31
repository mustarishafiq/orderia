<?php

namespace Tests\Feature;

use App\Models\OrderReturn;
use App\Models\Product;
use App\Support\CodDesk;
use App\Support\Dashboard;
use App\Support\OrderDesk;
use App\Support\Report;
use App\Support\ReturnDesk;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTest extends TestCase
{
    private function done(object $s, int $qty = 1, array $x = [])
    {
        $o = $this->order($s, $qty, $x);
        foreach (['new', 'processing', 'ready', 'shipped'] as $from) {
            OrderDesk::advance([$o->id], $from, $s->admin);
        }

        return $o->fresh();
    }

    private function back(object $s, $o, int $qty, int $good, int $refund): void
    {
        $r = ReturnDesk::open($o, ['token' => null, 'reason' => 'damaged', 'parcel' => true, 'refund' => $refund], [$o->items()->value('id') => $qty], $s->sales);
        ReturnDesk::receive($r, [$r->items()->value('id') => ['good' => $good, 'damaged' => $qty - $good]], $s->store);
        $refund && ReturnDesk::refund($r->fresh(), $refund, 'R1', $s->sales);
    }

    public function test_jualan_dan_untung_dikira_betul(): void
    {
        $s = $this->shop(stock: 50);
        // 3 unit, diskaun RM5, dua balik: satu elok, satu rosak. RM20 dipulangkan.
        $a = $this->done($s, 3, ['pay' => 'paid', 'discount' => 500]);
        $this->back($s, $a, 2, 1, 2000);
        // COD: courier potong RM2.69 daripada RM26.90.
        $b = $this->done($s);
        CodDesk::pay('jt', [$b->id], ['token' => null, 'expected' => 2690, 'received' => 2421, 'received_on' => today()], $s->sales);
        // Balik semua dalam keadaan rosak: bukan jualan, tapi kosnya hilang.
        $c = $this->done($s, 1, ['pay' => 'paid']);
        $this->back($s, $c, 1, 0, 2690);
        $this->assertSame('returned', $c->fresh()->status);
        OrderDesk::cancel($this->order($s), $s->admin);

        $rep = Report::between(today(), today());
        $t = $rep->total();
        $this->assertSame([2, 1890 * 4, 1600, 500, 2000], [$t->n, $t->goods, $t->postage, $t->discount, $t->refund]);
        $this->assertSame(1890 * 4 + 1600 - 500 - 2000, $t->sales);
        $this->assertSame([900 * 4, 269], [$t->cost, $t->fee]);
        $this->assertSame(1890 * 4 - 500 - 2000 - 900 * 4 - 269, $t->profit);
        // Setiap jadual sepadan dengan jumlah.
        foreach (['channels', 'dates'] as $f) {
            $this->assertSame([$t->sales, $t->profit, $t->n], [$rep->$f()->sum('sales'), $rep->$f()->sum('profit'), $rep->$f()->sum('n')]);
        }
        $p = $rep->products()->sole();
        $this->assertSame([4, 3, $t->sales - $t->postage, $t->cost, $t->profit + $t->fee], [$p->units, $p->back, $p->sales, $p->cost, $p->profit]);
    }

    public function test_duit_dipulangkan_dibahagi_ikut_produk(): void
    {
        $s = $this->shop(stock: 50);
        $q = Product::create(['name' => 'Kerepek', 'sku' => 'KP', 'price' => 1000, 'cost' => 0, 'low_at' => 0]);
        OrderDesk::adjust($q, 10, false, $s->admin);
        $o = OrderDesk::create(['pay' => 'paid', 'shipping' => 0, 'discount' => 0, 'phone' => '60123456789'] + $this->form(), [$s->p->id => 1, $q->id => 2], $s->sales);
        foreach (['new', 'processing', 'ready', 'shipped'] as $from) {
            OrderDesk::advance([$o->id], $from, $s->admin);
        }
        $r = ReturnDesk::open($o->fresh(), ['token' => null, 'reason' => 'damaged', 'parcel' => false, 'refund' => 700], [$o->items()->where('product_id', $q->id)->value('id') => 1], $s->sales);
        $rep = Report::between(today(), today());
        $this->assertSame(0, $rep->total()->refund);
        ReturnDesk::refund($r, 700, null, $s->sales);
        $rep = Report::between(today(), today());
        $this->assertSame([$s->p->id => 1890, $q->id => 1300], $rep->products()->pluck('sales', 'id')->all());
        $this->assertSame(1, $rep->withoutCost());
        $this->assertSame([$q->id, $s->p->id], $rep->products('units')->pluck('id')->all());
    }

    public function test_tempoh_dan_perbandingan(): void
    {
        Carbon::setTestNow('2026-03-10 12:00:00');
        $r = fn (array $q) => array_map(fn ($x) => $x instanceof Carbon ? $x->toDateString() : $x, Report::range($q));
        $this->assertSame(['7', '2026-03-04', '2026-03-10'], $r([]));
        $this->assertSame(['last', '2026-02-01', '2026-02-28'], $r(['range' => 'last']));
        $this->assertSame(['month', '2026-03-01', '2026-03-10'], $r(['range' => 'month']));
        $this->assertSame(['custom', '2026-03-01', '2026-03-05'], $r(['from' => '2026-03-05', 'to' => '2026-03-01']));
        $this->assertSame(['custom', '2025-03-10', '2026-03-10'], $r(['from' => '2001-01-01', 'to' => '2030-01-01']));
        $this->assertSame('7', $r(['from' => 'x', 'to' => ['y']])[0]);

        $s = $this->shop(stock: 50);
        foreach (['2026-03-03 11:00', '2026-03-03 13:00', '2026-03-10 10:00'] as $t) {
            Carbon::setTestNow($t);
            $this->order($s);
        }
        Carbon::setTestNow('2026-03-10 12:00:00');
        $rep = Report::between(...array_slice(Report::range([]), 1));
        // Tempoh lepas dibanding hingga jam yang sama sahaja.
        $this->assertSame([1, 1, 7], [$rep->total()->n, $rep->before()->total()->n, $rep->dates()->count()]);
        $year = Report::between(Carbon::parse('2025-04-15'), today());
        $this->assertTrue($year->byMonth());
        $this->assertSame([12, 3], [$year->dates()->count(), $year->dates()->sum('n')]);
    }

    public function test_halaman_eksport_dan_peranan(): void
    {
        $s = $this->shop(stock: 50);
        $this->done($s, 2, ['pay' => 'paid']);
        foreach (['', '?tab=products&sort=profit', '?tab=dates&range=30', '?range=today', '?range=last', '?from=2025-12-01&to=2099-01-01', '?tab=dates&from=2020-01-01&to=2099-01-01'] as $u) {
            $this->actingAs($s->admin)->get("/reports$u")->assertOk();
        }
        $this->get('/reports')->assertSee('Untung')->assertSee('RM19.80');
        $csv = $this->get('/reports/export.csv?tab=products')->assertOk()->streamedContent();
        $this->assertStringContainsString('SG-240,2,0,37.80,18.00,19.80', $csv);
        // Staf jualan nampak jualan, bukan kos dan untung.
        $this->actingAs($s->sales)->get('/reports')->assertOk()->assertDontSee('Untung')->assertDontSee('RM19.80');
        $this->get('/reports?tab=products&sort=profit')->assertOk()->assertDontSee('Untung');
        $this->get('/reports?tab=dates')->assertOk()->assertDontSee('Untung');
        foreach (['', '?tab=products', '?tab=dates'] as $u) {
            $this->assertStringNotContainsString('19.80', $this->get("/reports/export.csv$u")->assertOk()->streamedContent());
        }
        $this->actingAs($s->store)->get('/reports')->assertForbidden();
        $this->get('/reports/export.csv')->assertForbidden();
        $b = $this->shop('B');
        $this->actingAs($b->admin)->get('/reports')->assertOk()->assertDontSee('RM45.80');
        $this->in($b->team);
        $this->assertSame([0, 0], [Report::between(today(), today())->total()->n, Report::between(today(), today())->products()->count()]);
    }

    public function test_jualan_hari_ini_sama_dengan_laporan_selepas_duit_dipulangkan(): void
    {
        $s = $this->shop();
        $o = $this->order($s, 1, ['pay' => 'paid']);
        OrderReturn::create(['order_id' => $o->id, 'number' => 1, 'status' => 'done', 'reason' => 'other', 'refund' => 500, 'refunded_at' => now()]);
        $this->assertSame([1, 2190], [Dashboard::today()['sum']['n'], Dashboard::today()['sum']['rm']]);
        $this->assertSame(2190, Dashboard::today()['channels'][0]['rm']);
        $this->assertSame(2190, array_sum(array_column(Dashboard::today()['hours'], 'rm')));
    }
}
