<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use App\Support\Commission;
use App\Support\OrderDesk;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AgentTest extends TestCase
{
    /** Kedai dengan seorang ejen yang ada login. */
    private function kedai(string $n = 'A'): object
    {
        $s = $this->shop($n);
        Commission::saveUsual($s->team, ['com_kind' => 'percent', 'com_value' => 1000]);
        $s->agent = User::create(['team_id' => $s->team->id, 'name' => "Ejen $n", 'role' => 'agent', 'email' => strtolower("ejen.$n@contoh.test"), 'password' => 'rahsia123']);
        $s->seller = Seller::create(['user_id' => $s->agent->id, 'name' => "Ejen $n"]);

        return $s;
    }

    private function isi(object $s, array $x = []): array
    {
        return $x + ['qty' => [$s->p->id => 2]] + $this->form();
    }

    /** Laluan baru mesti kekal tertutup melainkan ditambah di sini dengan sengaja. */
    public function test_ejen_tak_boleh_sampai_ke_halaman_kedai(): void
    {
        $s = $this->kedai();
        $o = $this->order($s);
        $this->actingAs($s->agent);
        $boleh = ['home', 'logout', 'photo', 'account', 'commission', 'commission.show', 'commission.orders', 'commission.payment', 'commission.print', 'my.orders', 'my.create', 'my.store', 'my.courier', 'my.code', 'my.show', 'my.update', 'my.cancel', 'my.products'];
        $this->withoutMiddleware(ThrottleRequests::class);
        $n = 0;
        foreach (Route::getRoutes() as $r) {
            if (! in_array('tenant', $r->gatherMiddleware(), true) || in_array($r->getName(), $boleh, true) || str_starts_with($r->uri(), 'account')) {
                continue;
            }
            $u = '/'.preg_replace('/\{[^}]+\}/', (string) $o->id, str_replace('{month}', '2026-11', $r->uri()));
            $code = $this->call($r->methods()[0], $u)->getStatusCode();
            $this->assertContains($code, [403, 404], $r->methods()[0].' '.$u);
            $this->assertContains('can:staff', $r->gatherMiddleware(), $u);
            $n++;
        }
        $this->assertGreaterThan(120, $n);
        // Staf pula tak perlukan halaman ejen.
        $this->actingAs($s->admin)->get('/my/orders')->assertForbidden();
        $this->actingAs($s->store)->get('/commission')->assertForbidden();
    }

    public function test_ejen_buat_order_dengan_harga_dan_pos_kedai(): void
    {
        $s = $this->kedai();
        $lain = Seller::create(['name' => 'Ejen lain']);
        $s->p->update(['cost' => 777]);
        $this->actingAs($s->agent)->get('/my/orders/new')->assertOk()->assertSee('Sambal A')->assertDontSee('7.77')->assertDontSee('777');
        $this->post('/my/orders', $this->isi($s, ['shipping' => '0', 'discount' => '30', 'seller_id' => $lain->id, 'seller' => $lain->id, 'warehouse' => 1]))->assertSessionHasNoErrors()->assertRedirect();
        $o = Order::sole();
        $fee = $s->team->fresh()->couriers()['jt']['fee'];
        $this->assertSame([$s->seller->id, 3780, $fee, 0, 3780 + $fee, 378], [$o->seller_id, $o->subtotal, $o->shipping, $o->discount, $o->total, $o->commission]);
        $this->assertSame($s->agent->id, $o->user_id);
        $this->post('/my/orders', $this->isi($s, ['pay' => 'paid']))->assertSessionHasErrors('pay');
        $this->post('/my/orders', $this->isi($s, ['channel' => 'shopee']))->assertSessionHasErrors('channel');
        $this->post('/my/orders', $this->isi($s, ['channel' => 'walkin']))->assertSessionHasErrors('channel');
        $this->post('/my/orders', $this->isi($s, ['qty' => []]))->assertSessionHasErrors('qty');
        $this->assertSame(1, Order::count());
        $this->get("/my/orders/$o->id")->assertOk()->assertSee('Siti Hajar')->assertSee('RM3.78');
        $this->actingAs($s->admin)->get("/orders/$o->id")->assertOk()->assertSee('Ejen A');
    }

    public function test_hantar_dua_kali_jadi_satu_order(): void
    {
        $s = $this->kedai();
        $this->actingAs($s->agent);
        $f = $this->isi($s);
        $this->post('/my/orders', $f)->assertRedirect('/my/orders/'.Order::sole()->id);
        $this->post('/my/orders', $f)->assertRedirect('/my/orders/'.Order::sole()->id);
        // Token milik order orang lain tak membuka order tu.
        $x = $this->order($s, 1, ['token' => 'token-kedai']);
        $this->actingAs($s->agent)->post('/my/orders', $this->isi($s, ['token' => 'token-kedai']))->assertNotFound();
        $this->assertNull($x->fresh()->seller_id);
    }

    public function test_ejen_hanya_nampak_order_sendiri(): void
    {
        $s = $this->kedai();
        $kedai = $this->order($s, 1, ['name' => 'Pembeli Kedai']);
        $lain = $this->order($s, 1, ['name' => 'Pembeli Lain', 'seller_id' => Seller::create(['name' => 'Ejen lain'])->id]);
        $aku = $this->order($s, 1, ['name' => 'Pembeli Aku', 'seller_id' => $s->seller->id]);
        $this->actingAs($s->agent);
        foreach (['/', '/my/orders', '/my/orders?search=Pembeli', '/my/orders?tab=open', '/my/orders?tab[]=x&search[]=y', "/commission/{$s->seller->id}"] as $u) {
            $this->get($u)->assertOk()->assertSee('Pembeli Aku')->assertDontSee('Pembeli Kedai')->assertDontSee('Pembeli Lain');
        }
        $this->get('/commission')->assertRedirect("/commission/{$s->seller->id}");
        $this->get("/my/orders/$aku->id")->assertOk();
        foreach ([$kedai, $lain] as $o) {
            $this->get("/my/orders/$o->id")->assertNotFound();
            $this->put("/my/orders/$o->id", $this->form())->assertNotFound();
            $this->post("/my/orders/$o->id/cancel")->assertNotFound();
            $this->get("/orders/$o->id")->assertForbidden();
        }
        $this->get("/commission/$lain->seller_id")->assertNotFound();
        $this->get("/commission/$lain->seller_id/export.csv")->assertNotFound();
        $this->assertSame(['new', 'new'], [$kedai->fresh()->status, $lain->fresh()->status]);
        // Ejen kedai lain.
        $b = $this->kedai('B');
        $this->actingAs($b->agent)->get("/my/orders/$aku->id")->assertNotFound();
        $this->get('/my/products')->assertOk()->assertSee('Sambal B')->assertDontSee('Sambal A');
    }

    public function test_ubah_dan_batal_hanya_sebelum_kedai_mula(): void
    {
        $s = $this->kedai();
        $o = $this->order($s, 3, ['seller_id' => $s->seller->id, 'address' => null]);
        $this->assertSame('address', $o->hold);
        $this->actingAs($s->agent)->get('/my/orders?tab=fix')->assertOk()->assertSee('Siti Hajar');
        $this->put("/my/orders/$o->id", $this->form(['courier' => 'poslaju', 'tracking' => 'X1', 'shipping' => '0']))->assertSessionHasNoErrors();
        $o->refresh();
        $this->assertSame([null, 'jt', null, 800], [$o->hold, $o->courier, $o->tracking, $o->shipping]);
        $this->get('/my/orders?tab=fix')->assertOk();
        $o->update(['status' => 'processing']);
        $this->put("/my/orders/$o->id", $this->form(['name' => 'Tukar']))->assertSessionHasErrors('status');
        $this->post("/my/orders/$o->id/cancel")->assertSessionHasErrors('status');
        $this->get("/my/orders/$o->id")->assertOk()->assertDontSee('p-batal');
        $this->assertSame(['processing', 'Siti Hajar'], [$o->fresh()->status, $o->fresh()->name]);
        $b = $this->order($s, 2, ['seller_id' => $s->seller->id]);
        $this->post("/my/orders/$b->id/cancel", ['why' => 'Tersalah'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $b->fresh()->status);
        $this->assertSame(3, $s->p->fresh()->reserved);
        // Order yang duitnya dah masuk hanya kedai yang boleh batalkan.
        $c = $this->order($s, 1, ['seller_id' => $s->seller->id, 'pay' => 'paid']);
        $this->post("/my/orders/$c->id/cancel")->assertSessionHasErrors('status');
    }

    public function test_ejen_tak_mengubah_pelanggan_kedai(): void
    {
        $s = $this->kedai();
        $this->order($s);
        $this->actingAs($s->agent)->post('/my/orders', $this->isi($s, ['name' => 'Nama Lain', 'address' => 'Alamat Lain']))->assertSessionHasNoErrors();
        $c = Customer::sole();
        $this->assertSame(['Siti Hajar', '22, Jalan Contoh 4'], [$c->name, $c->address]);
        $this->post('/my/orders', $this->isi($s, ['phone' => '0198887777', 'name' => 'Pelanggan Baru']))->assertSessionHasNoErrors();
        $this->assertSame('Pelanggan Baru', Customer::where('phone', '60198887777')->sole()->name);
    }

    public function test_admin_beri_login_dan_tutup(): void
    {
        $s = $this->shop();
        $this->actingAs($s->sales)->post('/commission/sellers', ['name' => 'X', 'com_kind' => 'usual'])->assertForbidden();
        $this->actingAs($s->admin)->post('/commission/sellers', ['name' => 'Nurain', 'com_kind' => 'usual', 'login' => 1])->assertRedirect();
        $x = Seller::sole();
        $url = session('invite')['url'];
        $this->get("/commission/$x->id")->assertOk()->assertSee($url);
        $this->get('/settings')->assertOk()->assertDontSee('Nurain');
        $this->assertSame(__('Agent'), $x->load('user')->kindName());
        auth()->logout();
        $this->flushSession();
        $this->post($url, ['email' => 'nurain@contoh.test', 'password' => 'rahsia123'])->assertRedirect('/');
        $u = User::where('email', 'nurain@contoh.test')->sole();
        $this->assertSame('agent', $u->role);
        $this->get('/')->assertOk()->assertSee('Kedai A');
        $this->get($url)->assertNotFound();

        $this->actingAs($s->admin);
        // Akaun ejen tak boleh dinaikkan jadi staf melalui halaman tetapan.
        $this->put("/settings/staff/$u->id", ['name' => 'Nurain', 'role' => 'admin', 'active' => 1])->assertNotFound();
        $this->post('/commission/sellers', ['user' => $u->id, 'com_kind' => 'usual'])->assertSessionHasErrors('user');
        $this->put("/commission/sellers/$x->id", ['name' => 'Nurain Salleh', 'com_kind' => 'usual', 'active' => 1])->assertSessionHasNoErrors();
        $this->assertSame([$u->id, 'Nurain Salleh'], [$x->fresh()->user_id, $u->fresh()->name]);
        $this->delete("/commission/sellers/$x->id/login")->assertRedirect();
        $this->assertFalse((bool) $u->fresh()->active);
        $this->actingAs($u->fresh())->get('/')->assertRedirect('/login');

        $this->actingAs($s->admin)->post("/commission/sellers/$x->id/login")->assertRedirect();
        $this->assertTrue((bool) $u->fresh()->active);
        $this->assertSame(1, User::where('role', 'agent')->count());
        // Penjual yang ditutup juga tak boleh masuk.
        $this->put("/commission/sellers/$x->id", ['name' => 'Nurain Salleh', 'com_kind' => 'usual'])->assertSessionHasNoErrors();
        $this->actingAs($u->fresh())->get('/')->assertRedirect('/login');
        // Staf jualan guna akaun staf, bukan login ejen.
        $this->in($s->team);
        $staf = Seller::create(['user_id' => $s->sales->id, 'name' => 'Staf']);
        $this->actingAs($s->admin)->post("/commission/sellers/$staf->id/login")->assertNotFound();
        $this->delete("/commission/sellers/$staf->id/login")->assertNotFound();
        $this->assertTrue((bool) $s->sales->fresh()->active);
    }

    public function test_akaun_halaman_dan_kadar(): void
    {
        $s = $this->kedai();
        Product::create(['name' => 'Kerepek', 'sku' => 'KP', 'price' => 1000, 'cost' => 123, 'com_kind' => 'unit', 'com_value' => 250]);
        $this->actingAs($s->agent)->get('/my/products')->assertOk()->assertSee('RM2.50')->assertSee('RM1.89')->assertDontSee('RM1.23');
        $this->get('/my/products?search=tiada')->assertOk()->assertDontSee('Kerepek');
        $this->put('/account', ['name' => 'Nama Baru'])->assertSessionHasNoErrors();
        $this->assertSame('Ejen A', $s->agent->fresh()->name);
        $this->postJson('/my/orders/courier', ['qty' => [$s->p->id => 1], 'pay' => 'cod', 'channel' => 'whatsapp', 'state' => 'Selangor'])->assertOk()->assertJsonStructure(['name', 'fee']);
        $o = $this->order($s, 1, ['seller_id' => $s->seller->id]);
        foreach (['processing', 'ready', 'shipped', 'done'] as $x) {
            $o->update(['status' => $x, 'done_at' => $x === 'done' ? now() : null]);
            $this->get("/my/orders/$o->id")->assertOk();
        }
        OrderDesk::confirmPaid($o->fresh(), $s->admin);
        $p = Commission::pay($s->seller, now()->addDay(), ['token' => null, 'expected' => 189, 'extra' => 0, 'extra_note' => null, 'paid_on' => today(), 'ref' => null], $s->admin);
        $this->get("/commission/payments/$p->id")->assertOk()->assertSee("/my/orders/$o->id");
        $this->get("/commission/payments/$p->id/print")->assertOk();
        $this->post("/commission/payments/$p->id/undo")->assertForbidden();
    }
}
