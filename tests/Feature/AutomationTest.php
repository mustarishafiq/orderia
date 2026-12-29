<?php

namespace Tests\Feature;

use App\Models\CourierRule;
use App\Models\MarketShop;
use App\Models\Order;
use App\Support\AutoDesk;
use App\Support\OrderDesk;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AutomationTest extends TestCase
{
    private function process(object $s, array $x = []): void
    {
        $this->in($s->team);
        AutoDesk::save($s->team, 'process', $x + ['on' => true]);
        $s->sales->unsetRelation('team');
    }

    private function rule(string $courier, array $x = []): CourierRule
    {
        return CourierRule::create($x + ['courier' => $courier, 'rank' => 1 + (int) CourierRule::max('rank')]);
    }

    public function test_tutup_pada_mulanya(): void
    {
        $s = $this->shop();
        $this->assertSame('new', $this->order($s)->status);
        $this->actingAs($s->admin)->get(route('automation'))->assertOk()->assertSee(__('No rules yet'));
    }

    public function test_order_sedia_terus_diproses_dan_direkod(): void
    {
        $s = $this->shop();
        $this->process($s);
        $o = $this->order($s, 2);
        $this->assertSame('processing', $o->status);
        $this->assertNotNull($o->processed_at);
        $e = $o->events()->where('kind', 'processing')->sole();
        $this->assertNull($e->user_id);
        $this->assertNotNull($e->note);
        $this->assertSame(2, $s->p->fresh()->reserved);
        $this->actingAs($s->admin)->get(route('automation'))->assertSee(__(':n moved today', ['n' => 1]));
    }

    public function test_order_bermasalah_menunggu_sampai_selesai(): void
    {
        $s = $this->shop('A', 3);
        $this->process($s);
        $bank = $this->order($s, 1, ['pay' => 'bank']);
        $alamat = $this->order($s, 1, ['address' => null]);
        $stok = $this->order($s, 5);
        $this->assertSame(['unpaid', 'address', 'stock'], [$bank->hold, $alamat->hold, $stok->hold]);

        OrderDesk::confirmPaid($bank, $s->sales);
        OrderDesk::edit($alamat, ['address' => '1, Jalan Satu'], $s->sales);
        OrderDesk::adjust($s->p, 10, false, $s->admin);
        foreach ([$bank, $alamat, $stok] as $o) {
            $this->assertSame(['processing', null], [$o->fresh()->status, $o->fresh()->hold]);
        }
    }

    public function test_tapisan_saluran_bayaran_dan_jumlah(): void
    {
        $s = $this->shop('A', 100);
        $this->process($s, ['skip' => ['walkin'], 'pays' => ['paid'], 'max' => 5000]);
        $this->assertSame('processing', $this->order($s, 1, ['pay' => 'paid'])->status);
        $this->assertSame('new', $this->order($s, 1, ['pay' => 'cod'])->status);
        $this->assertSame('new', $this->order($s, 1, ['pay' => 'paid', 'channel' => 'walkin'])->status);
        $this->assertSame('new', $this->order($s, 3, ['pay' => 'paid'])->status);
    }

    public function test_order_marketplace_tunggu_masa_batal_tamat(): void
    {
        $s = $this->shop();
        $this->process($s);
        $shop = MarketShop::create(['market' => 'shopee', 'ext' => '1', 'name' => 'Kedai S']);
        $l = $shop->listings()->create(['item_id' => 1, 'model_id' => 0, 'name' => 'Sambal', 'price' => 1890, 'product_id' => $s->p->id]);
        $o = OrderDesk::take(['market_shop_id' => $shop->id, 'ext' => 'SN1', 'ext_status' => 'ON_HOLD', 'channel' => 'shopee', 'courier' => 'market', 'name' => 'A', 'phone' => '', 'paid_at' => now()],
            [['listing_id' => $l->id, 'product_id' => $s->p->id, 'name' => 'Sambal', 'variant' => null, 'sku' => '', 'price' => 1890, 'qty' => 1]], $s->team->id);
        $this->assertSame('new', $o->fresh()->status);
        OrderDesk::refresh($o, ['ext_status' => 'IN_CANCEL']);
        $this->assertSame('new', $o->fresh()->status);
        OrderDesk::refresh($o, ['ext_status' => 'READY_TO_SHIP']);
        $this->assertSame('processing', $o->fresh()->status);
    }

    public function test_order_lama_hanya_bergerak_bila_ditekan(): void
    {
        $s = $this->shop();
        $a = $this->order($s);
        $b = $this->order($s, 1, ['pay' => 'bank']);
        $this->actingAs($s->admin)->put(route('automation.process'), ['flip' => 1, 'on' => 1])->assertSessionHasNoErrors();
        $this->assertSame('new', $a->fresh()->status);
        $this->get(route('automation'))->assertSee(__('Process now'));
        $this->post(route('automation.catchup'));
        $this->assertSame('processing', $a->fresh()->status);
        $this->assertSame('new', $b->fresh()->status);
        $this->put(route('automation.process'), ['flip' => 1]);
        $this->assertFalse(AutoDesk::prefs($s->team->fresh())['process']['on']);
    }

    public function test_simpan_tapisan(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->put(route('automation.process'), [])->assertSessionHasErrors(['channels', 'pays']);
        $this->put(route('automation.process'), ['channels' => ['shopee'], 'pays' => ['cod']])->assertSessionHasErrors('channels.0');
        $this->put(route('automation.process'), ['channels' => ['whatsapp', 'website'], 'pays' => ['paid', 'cod'], 'max' => '250.50'])->assertSessionHasNoErrors();
        $this->assertSame(['on' => true, 'skip' => ['facebook', 'instagram', 'walkin'], 'pays' => ['cod', 'paid'], 'max' => 25050], AutoDesk::prefs($s->team->fresh())['process']);
    }

    public function test_peraturan_pertama_yang_sepadan_dipakai(): void
    {
        $s = $this->shop('A', 200);
        $s->p->update(['grams' => 500]);
        $this->rule('dhl', ['min_grams' => 5000]);
        $this->rule('poslaju', ['states' => ['Sabah', 'Sarawak']]);
        $this->rule('ninja', ['pays' => ['cod'], 'max_total' => 3000]);
        AutoDesk::save($s->team, 'courier', 'spx');
        $s->sales->unsetRelation('team');
        $k = fn (int $n, array $x) => $this->order($s, $n, $x + ['courier' => 'auto', 'shipping' => null]);

        $o = $k(10, ['state' => 'Sabah']);
        $this->assertSame(['dhl', 900, true], [$o->courier, $o->shipping, $o->courier_auto]);
        $this->assertSame('poslaju', $k(9, ['state' => 'Sabah'])->courier);
        $this->assertSame('ninja', $k(1, [])->courier);
        $this->assertSame('spx', $k(2, [])->courier);
        $this->assertSame('spx', $k(1, ['pay' => 'paid'])->courier);
        $this->assertStringContainsString('DHL eCommerce: ', $o->events()->where('kind', 'courier')->sole()->note);

        // Courier yang orang pilih sendiri tak disentuh.
        $this->assertSame(['jt', false], [($o = $this->order($s, 10))->courier, $o->courier_auto]);
        // Peraturan yang ditutup, atau couriernya tak diguna lagi, dilangkau.
        CourierRule::where('courier', 'dhl')->update(['active' => false]);
        $s->team->update(['settings' => ['couriers' => ['spx' => 650, 'ninja' => 700]] + $s->team->settings]);
        $o = $k(12, ['state' => 'Sabah']);
        $this->assertSame(['spx', 650], [$o->courier, $o->shipping]);
    }

    public function test_alamat_berubah_courier_dipilih_semula(): void
    {
        $s = $this->shop();
        $this->rule('poslaju', ['states' => ['Sabah']]);
        $o = $this->order($s, 1, ['courier' => 'auto', 'state' => null]);
        $this->assertSame('jt', $o->courier);
        OrderDesk::edit($o, ['state' => 'Sabah', 'courier' => 'jt'], $s->sales);
        $this->assertSame('poslaju', $o->fresh()->courier);

        // Lepas orang tukar sendiri, Orderia tak ubah lagi.
        OrderDesk::edit($o, ['courier' => 'ninja'], $s->sales);
        OrderDesk::edit($o, ['state' => 'Johor'], $s->sales);
        OrderDesk::edit($o, ['state' => 'Sabah'], $s->sales);
        $this->assertSame(['ninja', false], [$o->fresh()->courier, $o->fresh()->courier_auto]);
        $this->assertSame(2, $o->events()->where('kind', 'courier')->count());

        // Label dah dicetak dengan courier asal.
        $o = $this->order($s, 1, ['courier' => 'auto']);
        $o->update(['printed_at' => now()]);
        OrderDesk::edit($o, ['state' => 'Sabah'], $s->sales);
        $this->assertSame('jt', $o->fresh()->courier);
    }

    public function test_borang_order_dan_semakan_courier(): void
    {
        $s = $this->shop();
        $this->actingAs($s->sales)->get(route('orders.create'))->assertDontSee('data-auto=', false);
        $this->rule('poslaju', ['states' => ['Selangor']]);
        $this->get(route('orders.create'))->assertSee('data-auto=', false);
        $this->postJson(route('orders.courier'), ['state' => 'Selangor', 'pay' => 'cod', 'channel' => 'whatsapp', 'qty' => [$s->p->id => 2, 999 => 'x']])->assertOk()->assertExactJson(['name' => 'Pos Laju', 'fee' => 900, 'why' => 'Selangor']);
        $this->postJson(route('orders.courier'), ['state' => ['x'], 'qty' => 'x'])->assertOk()->assertJson(['name' => 'J&T Express']);

        $this->post(route('orders.store'), $this->form(['courier' => 'auto', 'shipping' => '', 'qty' => [$s->p->id => 1]]))->assertSessionHasNoErrors();
        $o = Order::latest('id')->first();
        $this->assertSame(['poslaju', 900], [$o->courier, $o->shipping]);
        $this->post(route('orders.store'), $this->form(['courier' => 'auto', 'shipping' => '5', 'qty' => [$s->p->id => 1]]));
        $this->assertSame(500, Order::latest('id')->first()->shipping);
        $this->actingAs($s->store)->postJson(route('orders.courier'))->assertForbidden();
    }

    public function test_urus_peraturan(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->post(route('automation.store'), ['courier' => 'jt', 'states' => ['Sabah', 'Johor'], 'pays' => Order::PAY, 'kg_from' => '2.5', 'kg_to' => '5', 'rm_to' => '80'])->assertSessionHasNoErrors();
        $a = CourierRule::sole();
        $this->assertSame([['Johor', 'Sabah'], null, null, 2500, 5000, null, 8000], [$a->states, $a->pays, $a->channels, $a->min_grams, $a->max_grams, $a->min_total, $a->max_total]);
        $this->post(route('automation.store'), ['courier' => 'jt', 'kg_from' => 5, 'kg_to' => 2])->assertSessionHasErrors('kg_to');
        $this->post(route('automation.store'), ['courier' => 'market'])->assertSessionHasErrors('courier');
        $this->post(route('automation.store'), ['courier' => 'ninja']);
        $b = CourierRule::where('courier', 'ninja')->sole();
        $this->post(route('automation.raise', $b));
        $this->assertSame(['ninja', 'jt'], CourierRule::orderBy('rank')->pluck('courier')->all());
        $this->put(route('automation.update', $b), ['flip' => 1]);
        $this->assertFalse($b->fresh()->active);
        $this->get(route('automation'))->assertOk()->assertSee('Johor, Sabah')->assertSee(__('Every order'));
        $this->delete(route('automation.destroy', $b));
        $this->assertSame(1, CourierRule::count());
        $this->put(route('automation.usual'), ['courier' => 'spx'])->assertSessionHasNoErrors();
        $this->assertSame('spx', AutoDesk::usual($s->team->fresh()));
        $this->get(route('settings'))->assertSee(__('Choose couriers'));
    }

    public function test_hanya_admin_kedai_sendiri(): void
    {
        $a = $this->shop('A');
        $x = $this->rule('jt', ['states' => ['Sabah']]);
        $b = $this->shop('B');
        $this->actingAs($b->admin)->put(route('automation.update', $x), ['flip' => 1])->assertNotFound();
        $this->delete(route('automation.destroy', $x))->assertNotFound();
        $this->get(route('automation'))->assertSee(__('No rules yet'));
        $this->process($a);
        $this->assertSame('new', $this->order($b)->status);
        $this->actingAs($a->sales)->get(route('automation'))->assertForbidden();
        $this->actingAs($a->store)->put(route('automation.process'), ['flip' => 1, 'on' => 1])->assertForbidden();
    }

    public function test_pindahan_bank_tak_dibayar_dibatalkan(): void
    {
        $a = $this->shop('A');
        $lama = $this->order($a, 4, ['pay' => 'bank']);
        $sah = $this->order($a, 1, ['pay' => 'bank']);
        OrderDesk::confirmPaid($sah, $a->sales);
        $cod = $this->order($a, 1);
        $tunggu = $this->order($a, 6);
        $this->assertSame('stock', $tunggu->hold);
        $b = $this->shop('B');
        $lain = $this->order($b, 1, ['pay' => 'bank']);
        DB::table('orders')->update(['created_at' => now()->subDays(3)->subMinute()]);
        $baru = $this->order($a, 1, ['pay' => 'bank', 'token' => 'baru']);

        $this->artisan('orders:expire')->assertSuccessful();
        $this->in($a->team);
        $this->assertSame('new', $lama->fresh()->status);

        $this->actingAs($a->admin)->put(route('automation.cancel'), ['on' => 1, 'days' => 3])->assertSessionHasNoErrors();
        $this->put(route('automation.cancel'), ['on' => 1, 'days' => 0])->assertSessionHasErrors('days');
        $this->artisan('orders:expire')->assertSuccessful();
        $this->in($a->team);
        $this->assertSame(['cancelled', 'new', 'new', 'new'], array_map(fn ($o) => $o->fresh()->status, [$lama, $sah, $cod, $baru]));
        $this->assertNull($lama->events()->where('kind', 'cancelled')->sole()->user_id);
        // Stok yang lepas terus pergi kepada order yang menunggu.
        $this->assertNull($tunggu->fresh()->hold);
        $this->in($b->team);
        $this->assertSame('new', $lain->fresh()->status);

        // Dibayar sejurus sebelum giliran dibatalkan.
        $this->in($a->team);
        OrderDesk::confirmPaid($baru, $a->sales);
        $this->assertFalse(OrderDesk::cancel($baru, null, 'x', true));
        $this->assertSame('new', $baru->fresh()->status);
    }
}
