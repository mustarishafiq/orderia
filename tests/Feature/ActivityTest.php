<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Coupon;
use App\Models\OrderEvent;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\User;
use App\Support\OrderDesk;
use App\Support\Trail;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(14, 10));
    }

    private function borang(Product $p, array $x = []): array
    {
        return $x + ['name' => $p->name, 'variant' => $p->variant, 'sku' => $p->sku, 'price' => '18.90', 'cost' => '9.00', 'low_at' => 3, 'active' => 1];
    }

    public function test_harga_yang_diubah_direkod_dengan_nilai_lama_dan_baru(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->put("/products/{$s->p->id}", $this->borang($s->p, ['price' => '21.50', 'about' => 'Resipi rahsia']))->assertRedirect();
        $this->in($s->team);
        $a = Activity::sole();
        $this->assertSame(['product', 'product', 'updated', $s->admin->id, 'Sambal A 240 g'], [$a->area, $a->type, $a->kind, $a->user_id, $a->name]);
        $this->assertEquals(['price' => [1890, 2150], 'about' => null], $a->changes);
        $this->get('/activity')->assertOk()->assertSeeInOrder(['Produk diubah', 'Admin A', 'Sambal A 240 g', 'Harga', 'RM18.90', 'RM21.50', 'Turut diubah'])->assertDontSee('Resipi rahsia');
        // Simpan tanpa perubahan tak menambah apa-apa.
        $this->put("/products/{$s->p->id}", $this->borang($s->p, ['price' => '21.50', 'about' => 'Resipi rahsia']));
        $this->in($s->team);
        $this->assertSame(1, Activity::count());
        $this->get("/activity?on=product.{$s->p->id}")->assertSee('Perubahan pada Sambal A 240 g')->assertSee('RM21.50');
    }

    public function test_kerja_automatik_dan_pembeli_tak_direkod(): void
    {
        $s = $this->shop();
        $s->p->update(['price' => 5]);
        $this->order($s);
        $this->assertSame(0, Activity::count());
        // Order manual menulis pelanggan, tapi itu dah ada dalam rekod order.
        $this->actingAs($s->sales)->post('/orders', $this->form(['qty' => [$s->p->id => 1]]))->assertSessionHasNoErrors();
        $this->in($s->team);
        $this->assertSame(2, OrderEvent::where('kind', 'created')->count());
        $this->assertSame(0, Activity::count());
    }

    public function test_maklumat_peribadi_dan_rahsia_tak_disalin(): void
    {
        $s = $this->shop();
        $o = $this->order($s);
        $this->actingAs($s->sales)->put("/customers/$o->customer_id", ['name' => 'Siti Baru', 'phone' => '0198887777', 'address' => 'Rumah Rahsia 9'])->assertSessionHasNoErrors();
        $this->put('/account', ['name' => 'Sales A', 'password' => 'katalaluanbaru', 'current' => 'rahsia123'])->assertSessionHasNoErrors();
        $this->in($s->team);
        $all = Activity::all();
        $this->assertSame(['customer', 'user'], $all->pluck('type')->all());
        $this->assertSame([null], array_values(array_unique($all->flatMap(fn ($a) => array_values($a->changes))->all())));
        $raw = json_encode(Activity::toBase()->get());
        foreach (['0198887777', '60198887777', 'Rumah Rahsia', 'katalaluanbaru', '$2y$'] as $x) {
            $this->assertStringNotContainsString($x, $raw);
        }
        $this->assertArrayHasKey('password', $all[1]->changes);
    }

    public function test_staf_peranan_dan_log_masuk(): void
    {
        $s = $this->shop();
        $this->post('/login', ['email' => $s->admin->email, 'password' => 'rahsia123'])->assertRedirect('/');
        $this->post('/settings/staff', ['name' => 'Zaki', 'role' => 'store']);
        $z = User::where('name', 'Zaki')->sole();
        $this->put("/settings/staff/$z->id", ['name' => 'Zaki', 'role' => 'admin', 'active' => 1]);
        $this->in($s->team);
        $this->assertSame(['login.login', 'user.created', 'user.updated'], Activity::orderBy('id')->get()->map(fn ($a) => "$a->type.$a->kind")->all());
        $this->assertSame('127.0.0.1', Activity::where('type', 'login')->value('ip'));
        $this->get('/activity?area=access')->assertSeeInOrder(['Staf diubah', 'Peranan', 'Stor', 'Admin'])->assertSee('Log masuk');
        $this->get('/activity?area=setting')->assertSee('Tiada yang sepadan');
        // Salah kata laluan tak direkod sebagai log masuk.
        $this->post('/logout');
        $this->post('/login', ['email' => $s->admin->email, 'password' => 'salah']);
        $this->in($s->team);
        $this->assertSame(1, Activity::where('type', 'login')->count());
    }

    public function test_seribu_order_jadi_satu_baris(): void
    {
        $s = $this->shop('A', 50);
        $o = $this->order($s);
        OrderEvent::insert(array_fill(0, 120, ['order_id' => $o->id, 'user_id' => $s->store->id, 'kind' => 'shipped', 'created_at' => now()]));
        $this->actingAs($s->admin)->put("/products/{$s->p->id}", $this->borang($s->p, ['price' => '20']));
        $r = $this->get('/activity')->assertOk()->assertSee('<em>120</em>', false)->assertSee('dan 117 lagi')->assertSee('RM20.00');
        $this->assertCount(4, $r->viewData('rows'));
        preg_match('~href="([^"]*activity/order[^"]*)"~', $r->getContent(), $m);
        $this->get(html_entity_decode($m[1]))->assertOk()->assertSee('Store A')->assertSee('120');
        $this->get('/activity?user='.$s->store->id)->assertSee('<em>120</em>', false)->assertDontSee('RM20.00');
        $this->get('/activity?search='.urlencode("#$o->number"))->assertSee('<em>120</em>', false)->assertDontSee('RM20.00');
        $this->get('/activity?search=sambal')->assertSee('RM20.00')->assertDontSee('<em>120</em>', false);
    }

    public function test_stok_gabung_dan_tempoh(): void
    {
        $s = $this->shop();
        $this->travel(10)->days();
        $this->actingAs($s->admin)->get('/activity')->assertSee('Belum ada aktiviti');
        $this->get('/activity?days=30')->assertSee('Stok ditambah')->assertSee('+10');
        $this->in($s->team);
        OrderDesk::adjust($s->p, -4, false, $s->store, 'Pecah');
        $this->get('/activity?area=stock')->assertSeeInOrder(['Store A', '-4', 'Pecah']);
    }

    public function test_promosi_harga_borong_dan_tetapan(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->put("/promotions/wholesale/{$s->p->id}", ['tiers' => [['qty' => 10, 'price' => '15']]])->assertSessionHasNoErrors();
        $this->put("/promotions/wholesale/{$s->p->id}", ['tiers' => [['qty' => 10, 'price' => '15']]]);
        $this->in($s->team);
        $this->assertSame(1, PriceTier::count());
        $this->assertEquals(['tiers' => [[], [[10, 1500]]]], Activity::sole()->changes);
        $c = Coupon::create(['code' => 'RAYA', 'off_kind' => 'percent', 'off_value' => 1000, 'starts_on' => today(), 'active' => true]);
        $this->put("/promotions/codes/$c->id", ['code' => 'RAYA', 'off_kind' => 'rm', 'off_value' => '5', 'starts_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->put('/settings', ['name' => 'Kedai Baru', 'couriers' => ['jt'], 'fee' => ['jt' => '9']])->assertSessionHasNoErrors();
        $this->get('/activity')->assertSee('RM15.00 dari 10 unit')->assertSeeInOrder(['Kod diskaun diubah', '10%', 'RM5.00'])->assertSeeInOrder(['Tetapan kedai diubah', 'Kedai A', 'Kedai Baru', 'Courier dan caj']);
        $this->get('/orders/export.csv')->assertOk();
        $this->get('/activity')->assertSee('Muat turun data');
    }

    public function test_kedai_lain_dan_bukan_admin_tak_boleh_baca(): void
    {
        $a = $this->shop('A');
        $b = $this->shop('B');
        $this->actingAs($a->admin)->put("/products/{$a->p->id}", $this->borang($a->p, ['price' => '33']));
        $this->actingAs($a->sales)->get('/activity')->assertForbidden();
        $this->actingAs($a->store)->get('/products')->assertOk()->assertDontSee('/activity?on=', false);
        $this->actingAs($a->admin)->get('/products')->assertSee('/activity?on=product.', false);
        $this->actingAs($a->store)->get('/activity/log?by=1&kind=updated&hour=2026-01-01+00')->assertForbidden();
        $h = urlencode(now()->format('Y-m-d H'));
        $this->actingAs($b->admin)->get('/activity')->assertOk()->assertDontSee('RM33.00')->assertDontSee('Admin A');
        $this->get("/activity?user={$a->admin->id}")->assertDontSee('RM33.00');
        $this->get("/activity?on=product.{$a->p->id}")->assertDontSee('RM33.00')->assertDontSee('Sambal A');
        $this->get("/activity/log?by={$a->admin->id}&type=product&kind=updated&hour=$h")->assertNotFound();
        $this->actingAs($a->admin)->get("/activity/log?by={$a->admin->id}&type=product&kind=updated&hour=$h")->assertOk()->assertSee('RM33.00');
    }

    public function test_setiap_jenis_perubahan_boleh_dipapar(): void
    {
        $s = $this->shop();
        $n = ['text' => ['lama', 'baru'], 'rm' => [100, 200], 'int' => [1, 2], 'gram' => [100, 1500], 'bool' => [false, true], 'date' => [null, '2026-01-05'], 'rate' => [null, ['percent', 550]], 'off' => [['rm', 500], ['percent', 1000]], 'role' => ['sales', 'admin'], 'courier' => ['jt', 'poslaju'], 'stage' => ['cancelled', 'done'], 'hide' => null];
        foreach ((new \ReflectionClassConstant(Trail::class, 'WATCH'))->getValue() as [$area, $type, $fields]) {
            foreach (['created', 'updated', 'deleted', 'on', 'off'] as $k) {
                Activity::create(['user_id' => $s->admin->id, 'area' => $area, 'type' => $type, 'kind' => $k, 'name' => 'x', 'subject_id' => 1, 'changes' => $k === 'updated' ? array_map(fn ($as) => $n[$as], $fields) : null]);
            }
        }
        foreach (['ms', 'en'] as $l) {
            $s->admin->update(['locale' => $l]);
            foreach ([1, 2, 3] as $p) {
                $this->actingAs($s->admin->fresh())->get("/activity?page=$p")->assertOk();
            }
        }
    }

    public function test_sambungan_direkod_tanpa_rahsia(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->post('/settings/payments', ['kind' => 'demo'])->assertRedirect();
        $this->put('/settings/payments', ['hours' => 0])->assertRedirect();
        $this->delete('/settings/payments')->assertRedirect();
        $this->in($s->team);
        $this->assertContains('gateway.on', Activity::all()->map(fn ($a) => "$a->type.$a->kind")->all());
        $this->assertContains('gateway.off', Activity::all()->map(fn ($a) => "$a->type.$a->kind")->all());
        $this->get('/activity')->assertSee('Bayaran online disambung')->assertSee('Bayaran online diputuskan');
    }

    public function test_rekod_lama_dibuang_selepas_dua_tahun(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->put("/products/{$s->p->id}", $this->borang($s->p, ['price' => '33']));
        $this->travel(23)->months();
        $this->assertSame(0, Trail::prune());
        $this->travel(2)->months();
        $this->assertSame(1, Trail::prune());
    }
}
