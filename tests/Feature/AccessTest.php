<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\WhatsAppLink;
use App\Support\DemoEnd;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccessTest extends TestCase
{
    public function test_kedai_lain_tak_nampak_apa_apa(): void
    {
        $a = $this->shop('A');
        $o = $this->order($a);
        $b = $this->shop('B');
        $this->actingAs($b->admin);
        foreach (["/orders/$o->id", "/customers/$o->customer_id", "/orders/labels?one=$o->id"] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->put(route('orders.update', $o), $this->form())->assertNotFound();
        $this->post(route('orders.cancel', $o))->assertNotFound();
        $this->put(route('products.update', $a->p), [])->assertNotFound();
        $this->post(route('stock.adjust', $a->p), ['kind' => 'in', 'qty' => 5])->assertNotFound();
        $this->put(route('staff.update', $a->sales), ['name' => 'x', 'role' => 'admin'])->assertNotFound();
        $this->post('/orders/move', ['from' => 'new', 'ids' => [$o->id]]);
        $this->post('/orders', $this->form(['qty' => [$a->p->id => 1]]))->assertSessionHasErrors('qty');
        $this->get('/customers/find?phone=0123456789')->assertExactJson([]);
        foreach (['/', '/orders?tab=all', '/products', '/stock', '/stock/history', '/customers', '/settings'] as $u) {
            $this->get($u)->assertOk()->assertDontSee('Sambal A')->assertDontSee('Siti Hajar')->assertDontSee('Kedai A');
        }
        $this->in($a->team);
        $this->assertSame('new', Order::sole()->status);
    }

    public function test_had_setiap_peranan(): void
    {
        $s = $this->shop();
        $o = $this->order($s);
        $this->get('/orders')->assertRedirect('/login');
        $this->actingAs($s->store);
        foreach (['/orders/new', '/customers', '/orders/export.csv', '/settings'] as $u) {
            $this->get($u)->assertForbidden();
        }
        $this->post(route('orders.paid', $o))->assertForbidden();
        $this->post(route('products.store'), [])->assertForbidden();
        $this->get('/products')->assertOk()->assertDontSee('RM9.00');
        $this->put(route('orders.tracking', $o), ['tracking' => 'AB12'])->assertSessionHasNoErrors();
        $this->assertSame('AB12', $o->fresh()->tracking);
        $this->actingAs($s->sales)->post(route('stock.adjust', $s->p), ['kind' => 'in', 'qty' => 5])->assertForbidden();
        $this->get('/settings')->assertForbidden();
        $this->get('/orders/new')->assertOk();
    }

    public function test_semua_halaman_terbuka(): void
    {
        $s = $this->shop();
        $o = $this->order($s, 1, ['pay' => 'bank', 'note' => '<script>alert(1)</script>']);
        $this->actingAs($s->admin);
        foreach (['/', '/orders', '/orders?tab=hold', '/orders?tab=hold&hold=unpaid&search=siti', '/orders?tab[]=x&search[]=y', '/orders?search=%23'.$o->number.'&tab=all', "/orders/$o->id", '/orders/new', '/orders/new?customer='.$o->customer_id, '/products', '/products?tab=off', '/stock?tab=low&search=sg', '/stock/history?product='.$s->p->id, '/customers?search=0123456789', "/customers/$o->customer_id", '/settings', '/account'] as $u) {
            $this->get($u)->assertOk()->assertDontSee('<script>alert(1)', false);
        }
        $this->get('/tiada')->assertNotFound();
    }

    public function test_daftar_jemput_dan_tutup_akaun(): void
    {
        $this->post('/register', ['team' => 'Kedai Baru', 'name' => 'Bos', 'email' => 'bos@contoh.test', 'password' => 'rahsia123'])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Orderia');
        $this->post(route('staff.store'), ['name' => 'Ani', 'role' => 'store'])->assertSessionHas('invite');
        $url = session('invite')['url'];
        $this->post('/logout');
        $this->get($url)->assertOk();
        $this->post($url, ['email' => 'ani@contoh.test', 'password' => 'rahsia123'])->assertRedirect();
        $this->assertSame('Ani', auth()->user()->name);
        $this->post('/logout');
        $this->get($url)->assertNotFound();
        $ani = User::firstWhere('name', 'Ani');
        $this->actingAs(User::firstWhere('name', 'Bos'))->put(route('staff.update', $ani), ['name' => 'Ani', 'role' => 'store']);
        $this->assertFalse($ani->fresh()->active);
        $this->put(route('staff.update', auth()->user()), ['name' => 'Bos', 'role' => 'sales', 'active' => 1])->assertSessionHasErrors('role');
        $this->actingAs($ani->fresh())->get('/')->assertRedirect('/login');
    }

    public function test_produk_dan_gambar(): void
    {
        Storage::fake('local');
        $s = $this->shop();
        $this->actingAs($s->admin)->post(route('products.store'), ['name' => 'Tart', 'sku' => 'tn-1', 'price' => '32.10', 'cost' => '', 'on_hand' => 12, 'photo' => UploadedFile::fake()->image('a.jpg', 900, 900)])->assertSessionHasNoErrors();
        $p = Product::firstWhere('sku', 'TN-1');
        $this->assertSame([3210, 12], [$p->price, $p->on_hand]);
        $this->get(route('photo', $p->photo))->assertOk();
        $this->post(route('products.store'), ['name' => 'Lain', 'sku' => 'TN-1', 'price' => 1])->assertSessionHasErrors('sku');
        $b = $this->shop('B');
        $this->actingAs($b->admin)->get(route('photo', $p->photo))->assertNotFound();
        $this->post(route('products.store'), ['name' => 'Lain', 'sku' => 'TN-1', 'price' => 1])->assertSessionHasNoErrors();
    }

    public function test_tetapan_courier(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->put('/settings', ['name' => 'Kedai X', 'phone' => '03-1234 5678', 'couriers' => ['jt'], 'fee' => ['jt' => '6.50', 'dhl' => '']])->assertSessionHasNoErrors();
        $this->assertSame(['jt'], array_keys($s->team->fresh()->couriers()));
        $f = $this->form(['qty' => [$s->p->id => 1]]);
        unset($f['shipping']);
        $this->post('/orders', $f);
        $this->assertSame(650, Order::sole()->shipping);
        $this->post('/orders', $this->form(['qty' => [$s->p->id => 1], 'courier' => 'dhl']))->assertSessionHasErrors('courier');
    }

    public function test_admin_lain_tak_boleh_ambil_alih_akaun_pemilik_sistem(): void
    {
        $s = $this->shop();
        $s->admin->forceFill(['operator' => true, 'two_at' => now()])->save();
        $lain = User::create(['team_id' => $s->team->id, 'name' => 'Admin dua', 'role' => 'admin', 'email' => 'dua@contoh.test', 'password' => 'rahsia123']);
        $this->actingAs($lain)->post(route('staff.invite', $s->admin))->assertForbidden();
        $this->put(route('staff.update', $s->admin), ['name' => 'X', 'role' => 'sales', 'active' => 0])->assertForbidden();
        $this->assertSame(['admin', true, null], [$s->admin->fresh()->role, $s->admin->fresh()->active, $s->admin->fresh()->invite_hash]);
        $this->post(route('staff.invite', $s->sales))->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_sambungan_cubaan_tamat_bila_sistem_dibuka(): void
    {
        $s = $this->shop();
        WhatsAppLink::create(['demo' => true, 'account_id' => '1', 'number' => '1', 'name' => 'X', 'phone_id' => '1', 'token' => 't', 'secret' => 's', 'verify' => 'v', 'hook' => 'h']);
        $this->assertSame(0, DemoEnd::run());
        $this->app['env'] = 'production';
        $this->assertSame(1, DemoEnd::run());
        $this->assertFalse(WhatsAppLink::sole()->works());
        $this->assertSame(0, DemoEnd::run());
    }
}
