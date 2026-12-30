<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\CourierRule;
use App\Models\Order;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\Promo;
use App\Models\Seller;
use App\Models\TillShift;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\OrderDesk;
use App\Support\PriceDesk;
use App\Support\ReturnDesk;
use App\Support\TillDesk;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PromotionTest extends TestCase
{
    private function code(array $x = []): Coupon
    {
        return Coupon::create($x + ['code' => 'RAYA10', 'off_kind' => 'percent', 'off_value' => 1000, 'starts_on' => today()->toDateString()]);
    }

    private function promo(array $x = [], array $ids = []): Promo
    {
        $p = Promo::create($x + ['name' => 'Jualan gaji', 'off_kind' => 'percent', 'off_value' => 2000, 'everything' => ! $ids, 'starts_on' => today()->toDateString(), 'ends_on' => today()->addDays(2)->toDateString()]);
        $p->products()->sync($ids);

        return $p;
    }

    private function why(callable $f): string
    {
        try {
            $f();
        } catch (ValidationException $e) {
            return $e->validator->errors()->first('coupon');
        }
        $this->fail('Sepatutnya ditolak.');
    }

    public function test_harga_borong_ikut_bilangan(): void
    {
        $s = $this->shop('A', 100);
        foreach ([[3, 1700], [10, 1500]] as [$n, $rm]) {
            PriceTier::create(['product_id' => $s->p->id, 'min_qty' => $n, 'price' => $rm]);
        }
        foreach ([2 => 1890, 3 => 1700, 9 => 1700, 10 => 1500] as $n => $rm) {
            $o = $this->order($s, $n);
            $i = $o->items()->sole();
            $this->assertSame([$rm, $n * $rm, $n * $rm + 800], [$i->price, $o->subtotal, $o->total]);
            $this->assertSame($rm === 1890 ? [null, null] : ['tier', 1890], [$i->why, $i->was]);
        }
    }

    public function test_promosi_ikut_tarikh_dan_harga_paling_murah_menang(): void
    {
        $s = $this->shop('A', 100);
        $lain = Product::create(['name' => 'Kerepek', 'sku' => 'KR', 'price' => 400]);
        $p = $this->promo([], [$s->p->id]);
        PriceTier::create(['product_id' => $s->p->id, 'min_qty' => 3, 'price' => 1600]);
        PriceTier::create(['product_id' => $s->p->id, 'min_qty' => 5, 'price' => 1400]);
        $h = fn (int $n) => PriceDesk::at(PriceDesk::steps([$s->p, $lain])[$s->p->id], $n);
        // 1890 - 20% = 1512. Harga borong 1600 lebih mahal, jadi tak dipakai.
        $this->assertSame([1, 1512, 'promo', $p->id], $h(4));
        $this->assertSame([5, 1400, 'tier', null], $h(5));
        $this->assertSame(400, PriceDesk::steps([$lain])[$lain->id][0][1]);
        $this->assertSame($p->id, $this->order($s)->items()->sole()->promo_id);

        $this->travel(2)->days();
        $this->assertSame(1512, $h(1)[1], 'Hari terakhir masih dikira.');
        $this->travel(1)->days();
        $this->assertSame(1890, $h(1)[1]);
        $this->travel(-4)->days();
        $this->assertSame(['soon', 1890], [$p->state(), $h(1)[1]]);
        $this->travelBack();
        $p->update(['active' => false]);
        $this->assertSame(1890, $h(1)[1]);

        // RM5 dari semua produk: barang RM4 tak jadi percuma.
        $this->promo(['off_kind' => 'rm', 'off_value' => 500]);
        $steps = PriceDesk::steps([$s->p, $lain]);
        $this->assertSame([1390, 400], [$steps[$s->p->id][0][1], $steps[$lain->id][0][1]]);
    }

    public function test_kod_dipotong_dan_dipulangkan_bila_batal(): void
    {
        $s = $this->shop('A', 50);
        $c = $this->code(['max_uses' => 1]);
        $o = $this->order($s, 2, ['coupon' => ' raya10 ', 'discount' => 100]);
        // 3780 - 378 - 100 + 800
        $this->assertSame([$c->id, 'RAYA10', 378, 478, 4102], [$o->coupon_id, $o->coupon, $o->coupon_off, $o->discount, $o->total]);
        $this->assertSame([['Kod RAYA10', 378], ['Diskaun', 100]], $o->cuts());
        $this->assertStringContainsString('dah habis', $this->why(fn () => $this->order($s, 1, ['coupon' => 'RAYA10'])));
        OrderDesk::cancel($o, $s->sales);
        $this->assertSame(0, $c->used());
        $this->assertSame(189, $this->order($s, 1, ['coupon' => 'RAYA10'])->coupon_off);
    }

    public function test_syarat_kod(): void
    {
        $s = $this->shop('A', 50);
        $guna = fn (array $x = [], int $n = 1) => $this->why(fn () => $this->order($s, $n, $x + ['coupon' => 'RAYA10']));
        $this->assertStringContainsString('tak wujud', $guna());
        $c = $this->code(['min_spend' => 3000, 'max_off' => 200, 'per_buyer' => 1]);
        $this->assertStringContainsString('RM30.00', $guna());
        $this->assertSame(200, $this->order($s, 2, ['coupon' => 'RAYA10'])->coupon_off);
        $this->assertStringContainsString('dah pernah guna', $guna([], 2));
        $this->assertSame(200, $this->order($s, 2, ['coupon' => 'RAYA10', 'phone' => '60199999999'])->coupon_off);
        foreach ([[['active' => false], 'ditutup'], [['active' => true, 'starts_on' => today()->addDay()->toDateString()], 'bermula'], [['starts_on' => today()->subDays(3)->toDateString(), 'ends_on' => today()->subDay()->toDateString()], 'tamat']] as [$x, $kata]) {
            $c->update($x);
            $this->assertStringContainsString($kata, $guna(['phone' => '60188888888'], 2));
        }
        // Kod RM yang lebih besar daripada harga barang tak memotong kos pos.
        $this->code(['code' => 'BESAR', 'off_kind' => 'rm', 'off_value' => 9000]);
        $o = $this->order($s, 1, ['coupon' => 'BESAR']);
        $this->assertSame([1890, 800], [$o->coupon_off, $o->total]);
        $this->assertSame(3, Order::count(), 'Order yang ditolak tak meninggalkan apa-apa.');
    }

    public function test_borang_manual_dan_semakan_kod(): void
    {
        $s = $this->shop('A', 50);
        $this->actingAs($s->sales)->get(route('orders.create'))->assertOk()->assertDontSee('data-kupon', false);
        $this->in($s->team);
        $this->code(['per_buyer' => 1]);
        $this->promo();
        $this->get(route('orders.create'))->assertOk()->assertSee('data-kupon', false)->assertSee('[[1,1512]]')->assertSee('RM18.90');
        $this->postJson(route('orders.code'), ['code' => 'raya10', 'phone' => '012-345 6789'])->assertOk()->assertJson(['code' => 'RAYA10', 'kind' => 'percent', 'value' => 1000, 'phone' => true]);
        $this->postJson(route('orders.code'), ['code' => 'XX'])->assertStatus(422)->assertJsonValidationErrors('coupon');
        $this->postJson(route('orders.code'), ['code' => ['a']])->assertStatus(422);
        $this->post(route('orders.store'), $this->form(['qty' => [$s->p->id => 1], 'coupon' => 'XX']))->assertSessionHasErrors('coupon');
        $this->post(route('orders.store'), $this->form(['qty' => [$s->p->id => 1], 'coupon' => 'raya10']))->assertSessionHasNoErrors();
        $this->in($s->team);
        $o = Order::sole();
        $this->assertSame([1512, 151, 2161], [$o->subtotal, $o->coupon_off, $o->total]);
        $this->get(route('orders.show', $o))->assertOk()->assertSee('Kod RAYA10')->assertSee('RM18.90')->assertSee('-RM1.51');
        $this->postJson(route('orders.code'), ['code' => 'raya10', 'phone' => '012-345 6789'])->assertStatus(422)->assertSee('dah pernah guna');
        $this->assertStringContainsString('RAYA10', $this->get(route('orders.csv', ['tab' => 'all']))->streamedContent());
        $this->get(route('promotions'))->assertOk()->assertSee('RAYA10')->assertSee('Digunakan sekali');
        $this->get(route('promotions', ['tab' => 'sales']))->assertOk()->assertSee('Jualan gaji')->assertSee('1 unit terjual');
    }

    public function test_kaunter_guna_kiraan_yang_sama(): void
    {
        $s = $this->shop('A', 50);
        PriceTier::create(['product_id' => $s->p->id, 'min_qty' => 3, 'price' => 1700]);
        $this->code(['per_buyer' => 1]);
        $k = TillDesk::open(Warehouse::main()->id, 0, $s->sales);
        $jual = fn (array $x) => $this->actingAs($s->sales)->post(route('counter.sell', $k), $x + ['token' => uniqid('k', true), 'discount' => 0, 'pay_by' => 'qr', 'qty' => [$s->p->id => 3]]);
        $jual(['expected' => 5670])->assertSessionHasErrors('expected');
        $jual(['expected' => 4590, 'coupon' => 'RAYA10'])->assertSessionHasErrors('coupon');
        $jual(['expected' => 4540, 'discount' => 50, 'coupon' => 'RAYA10', 'phone' => '0123456789'])->assertSessionHasNoErrors();
        $this->in($s->team);
        $o = Order::sole();
        $this->assertSame([5100, 510, 560, 4540, 'done'], [$o->subtotal, $o->coupon_off, $o->discount, $o->total, $o->status]);
        $this->get(route('counter.receipt', $o))->assertOk()->assertSee('Kod RAYA10')->assertSee('RM17.00');
        $this->get(route('counter'))->assertOk()->assertSee('[[1,1890],[3,1700]]');
        $this->assertStringContainsString('Kod RAYA10: -RM5.10', TillDesk::text($o->load('items'), $s->team));
        $this->assertSame(1, TillShift::count());
    }

    public function test_ejen_boleh_guna_kod_dan_komisen_ikut_harga_selepas_potongan(): void
    {
        $s = $this->shop('A', 50);
        $u = User::create(['team_id' => $s->team->id, 'name' => 'Ejen A', 'role' => 'agent', 'email' => 'ejen@contoh.test', 'password' => 'rahsia123']);
        $e = Seller::create(['name' => 'Ejen A', 'kind' => 'agent', 'user_id' => $u->id, 'com_kind' => 'percent', 'com_value' => 1000]);
        $this->code();
        $this->promo();
        $this->actingAs($u)->get(route('my.create'))->assertOk()->assertSee('data-kupon', false);
        $this->get(route('my.products'))->assertOk()->assertSee('RM15.12');
        $this->postJson(route('my.code'), ['code' => 'RAYA10'])->assertOk();
        $this->postJson(route('orders.code'), ['code' => 'RAYA10'])->assertForbidden();
        $this->get(route('promotions'))->assertForbidden();
        $this->post(route('my.store'), $this->form(['qty' => [$s->p->id => 1], 'coupon' => 'RAYA10', 'discount' => '9']))->assertSessionHasNoErrors();
        $this->in($s->team);
        $o = Order::where('seller_id', $e->id)->sole();
        $this->assertSame([1512, 151, 151], [$o->subtotal, $o->discount, $o->coupon_off]);
        $this->assertSame(136, $o->commission);
        $this->assertSame(1361, ReturnDesk::worth($o->load('items'), [$o->items[0]->id => 1]));
    }

    public function test_admin_urus_kod_promosi_dan_harga_borong(): void
    {
        $s = $this->shop();
        $borang = ['code' => 'gaji-5', 'off_kind' => 'rm', 'off_value' => '5', 'max_off' => '9', 'starts_on' => '2026-01-01', 'ends_on' => '', 'min_spend' => '50'];
        $this->actingAs($s->sales)->post(route('coupons.store'), $borang)->assertForbidden();
        $this->get(route('promotions'))->assertOk()->assertDontSee('Tambah kod');
        $this->actingAs($s->admin)->post(route('coupons.store'), $borang)->assertSessionHasNoErrors();
        $this->post(route('coupons.store'), $borang)->assertSessionHasErrors('code');
        $this->post(route('coupons.store'), ['code' => 'A B!', 'off_kind' => 'percent', 'off_value' => '101'] + $borang)->assertSessionHasErrors(['code', 'off_value']);
        $this->post(route('coupons.store'), ['code' => 'LAIN', 'ends_on' => '2025-12-31'] + $borang)->assertSessionHasErrors('ends_on');
        $this->in($s->team);
        $c = Coupon::sole();
        $this->assertSame(['GAJI-5', 500, 5000, null], [$c->code, $c->off_value, $c->min_spend, $c->max_off]);
        $this->put(route('coupons.update', $c), ['flip' => 1])->assertRedirect();
        $this->assertFalse($c->fresh()->active);

        $this->get(route('promos.create'))->assertOk();
        $p = ['name' => 'Merdeka', 'off_kind' => 'percent', 'off_value' => '12.5', 'starts_on' => '2026-08-30', 'ends_on' => '2026-08-31'];
        $this->post(route('promos.store'), $p + ['everything' => 0])->assertSessionHasErrors('products');
        $this->post(route('promos.store'), $p + ['everything' => 0, 'products' => [$s->p->id]])->assertSessionHasNoErrors();
        $this->in($s->team);
        $x = Promo::sole();
        $this->assertSame([1250, 1], [$x->off_value, $x->products()->count()]);
        $this->get(route('promos.edit', $x))->assertOk()->assertSee('Merdeka');

        $this->get(route('wholesale.edit', $s->p))->assertOk();
        $t = fn (array $r) => $this->put(route('wholesale.update', $s->p), ['tiers' => array_map(fn ($y) => ['qty' => $y[0], 'price' => $y[1]], $r)]);
        $t([[3, '18.90']])->assertSessionHasErrors('tiers');
        $t([[3, '17'], [3, '16']])->assertSessionHasErrors('tiers');
        $t([[10, '17'], [3, '16']])->assertSessionHasErrors('tiers');
        $t([[10, '15'], [3, '17']])->assertSessionHasNoErrors();
        $this->in($s->team);
        $this->assertSame([[3, 1700], [10, 1500]], PriceTier::orderBy('min_qty')->get()->map(fn ($y) => [$y->min_qty, $y->price])->all());
        $this->get(route('promotions', ['tab' => 'wholesale']))->assertOk()->assertSee('RM15.00');

        $o = $this->order($s, 3);
        $this->actingAs($s->admin)->delete(route('promos.destroy', $x))->assertRedirect();
        $this->delete(route('coupons.destroy', $c))->assertRedirect();
        $this->in($s->team);
        $this->assertSame([0, 0, 1700], [Promo::count(), Coupon::count(), $o->items()->sole()->price]);
    }

    public function test_kedai_lain_tak_nampak_dan_courier_auto_ikut_harga_baru(): void
    {
        $a = $this->shop('A');
        $c = $this->code();
        $p = $this->promo();
        CourierRule::create(['courier' => 'poslaju', 'max_total' => 1600]);
        $this->assertSame('poslaju', $this->order($a, 1, ['courier' => 'auto', 'shipping' => null])->courier);
        $b = $this->shop('B');
        $this->assertSame(1890, $this->order($b)->subtotal);
        $this->assertStringContainsString('tak wujud', $this->why(fn () => $this->order($b, 1, ['coupon' => 'RAYA10'])));
        $this->actingAs($b->admin)->put(route('coupons.update', $c), ['flip' => 1])->assertNotFound();
        $this->get(route('promos.edit', $p))->assertNotFound();
        $this->get(route('wholesale.edit', $a->p))->assertNotFound();
        $this->post(route('coupons.store'), ['code' => 'RAYA10', 'off_kind' => 'rm', 'off_value' => '1', 'starts_on' => '2026-01-01'])->assertSessionHasNoErrors();
    }
}
