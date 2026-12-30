<?php

namespace Tests\Feature;

use App\Models\CourierLink;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use App\Support\Bell;
use App\Support\OrderDesk;
use Illuminate\Http\Request;
use Tests\TestCase;

class BellTest extends TestCase
{
    /** @return array<string,bool> kunci notis dan sama ada ia belum dilihat */
    private function rows(User $u): array
    {
        $this->actingAs($u = $u->fresh());
        $this->in($u->team);
        $r = Request::create('/');
        $r->setUserResolver(fn () => $u);

        return Bell::of($r)->rows()->pluck('new', 'key')->all();
    }

    private function buka(User $u): void
    {
        $h = $this->actingAs($u->fresh())->getJson('/alerts')->assertOk()->json('html');
        preg_match('/data-tanda="([^"]+)"/', $h, $m);
        $this->postJson('/alerts/seen', ['seen' => json_decode(html_entity_decode($m[1]), true)])->assertNoContent();
    }

    public function test_notis_dikumpul_dan_jadi_dilihat_bila_dibuka(): void
    {
        $s = $this->shop();
        $a = $this->order($s, 1, ['address' => null]);
        $this->order($s, 1, ['address' => null]);
        $this->actingAs($s->admin)->get('/')->assertSee('lc-ku">2</b>', false)->assertSee('Terbaru: #'.($a->number + 1));
        $this->assertSame(['hold.address' => true], $this->rows($s->admin));
        $this->getJson('/alerts')->assertJsonPath('n', 1);

        $this->buka($s->admin);
        $this->assertSame(['hold.address' => false], $this->rows($s->admin));
        // Setiap orang ada tanda sendiri.
        $this->assertSame(['hold.address' => true], $this->rows($s->sales));

        // Satu selesai, satu baru masuk: bilangan sama tapi tetap dikira baru.
        $this->actingAs($s->admin);
        OrderDesk::cancel($a->fresh(), $s->admin);
        $this->assertSame(['hold.address' => false], $this->rows($s->admin));
        $this->order($s, 1, ['address' => null]);
        $this->assertSame(['hold.address' => true], $this->rows($s->admin));

        Order::query()->update(['hold' => null]);
        $this->buka($s->admin);
        $this->assertSame([], $this->rows($s->admin));
        $this->assertSame([], $s->admin->fresh()->bell['seen']);
        $this->get('/')->assertSee('Semua dah selesai');
    }

    public function test_stok_habis_dan_produk_lain_yang_ganti(): void
    {
        $s = $this->shop('A', 2);
        $this->assertSame(['stock.low' => true], $this->rows($s->store));
        $this->buka($s->store);
        $this->actingAs($s->admin);
        OrderDesk::adjust($s->p, 50, false, $s->admin);
        $q = Product::create(['name' => 'Kerepek', 'sku' => 'KR', 'price' => 900, 'low_at' => 3]);
        OrderDesk::adjust($q, 1, false, $s->admin);
        $this->assertSame(['stock.low' => true], $this->rows($s->store));
        OrderDesk::adjust($q, -1, false, $s->admin);
        $this->assertSame(['stock.out' => true], $this->rows($s->store));
        $this->assertSame([], $this->rows($s->sales));
        $q->update(['active' => false]);
        $this->assertSame([], $this->rows($s->store));
    }

    public function test_order_masuk_sendiri_dikira_ikut_tempat_untuk_24_jam(): void
    {
        $s = $this->shop();
        $m = MarketShop::create(['market' => 'shopee', 'name' => 'Kedai Shopee', 'ext' => '1', 'claim' => 'shopee:1']);
        foreach ([1, 2] as $i) {
            $this->order($s)->forceFill(['channel' => 'shopee', 'market_shop_id' => $m->id])->save();
        }
        $this->order($s)->forceFill(['channel' => 'website', 'from_shop' => true])->save();
        $this->order($s);
        $this->assertEquals(['in.shopee' => true, 'in.shop' => true], $this->rows($s->store));
        $this->get('/')->assertSee('lc-m">2 order</b>', false)->assertSee('lc-m">1 order</b>', false);
        $this->buka($s->store);
        $this->travel(25)->hours();
        $this->assertSame([], $this->rows($s->store));
    }

    public function test_sambungan_putus_hanya_untuk_admin(): void
    {
        $s = $this->shop();
        $m = MarketShop::create(['market' => 'shopee', 'name' => 'Kedai Shopee', 'ext' => '1', 'claim' => 'shopee:1', 'broken_at' => now()]);
        CourierLink::create(['broken_at' => now(), 'access_token' => 'a', 'refresh_token' => 'b', 'user_id' => $s->admin->id]);
        $this->assertEquals(["cut.shop.$m->id" => true, 'cut.courier' => true], $this->rows($s->admin));
        $this->get('/')->assertSee('Order Shopee berhenti masuk')->assertSee('Courier tak boleh ditempah')->assertSee('Terputus');
        $this->assertSame([], $this->rows($s->sales));
        $this->buka($s->admin);
        $this->travel(5)->minutes();
        $m->update(['broken_at' => now()]);
        $this->assertEquals(["cut.shop.$m->id" => true, 'cut.courier' => false], $this->rows($s->admin));
    }

    public function test_pilih_kumpulan_dan_kebenaran(): void
    {
        $s = $this->shop('A', 2);
        $this->order($s, 1, ['address' => null]);
        $this->actingAs($s->admin)->get('/alerts/settings')->assertOk()->assertSee('value="link"', false);
        $this->put('/alerts', ['on' => ['stock', 'money', 'link']])->assertRedirect('/alerts/settings');
        $this->assertSame(['stock.low' => true], $this->rows($s->admin));
        $this->put('/alerts', [])->assertRedirect();
        $this->assertSame([], $this->rows($s->admin));
        $this->put('/alerts', ['on' => ['lain']])->assertSessionHasErrors();
        $this->postJson('/alerts/seen', ['seen' => ['hold.address' => ['x', 1]]])->assertUnprocessable();
        $this->actingAs($s->store)->get('/alerts/settings')->assertDontSee('value="money"', false);

        // Kedai lain tak nampak apa-apa, dan ejen tiada loceng.
        $b = $this->shop('B');
        $this->assertSame([], $this->rows($b->admin));
        $e = User::create(['team_id' => $b->team->id, 'name' => 'Ejen', 'role' => 'agent', 'email' => 'ejen@contoh.test', 'password' => 'rahsia123']);
        Seller::create(['user_id' => $e->id, 'name' => 'Ejen']);
        $this->actingAs($e)->get('/')->assertOk()->assertDontSee('data-loceng', false);
        $this->getJson('/alerts')->assertForbidden();
    }
}
