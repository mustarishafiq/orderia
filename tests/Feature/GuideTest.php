<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Guide;
use Tests\TestCase;

class GuideTest extends TestCase
{
    private function daftar(): User
    {
        $this->post('/register', ['team' => 'Kedai Baru', 'name' => 'Ali Contoh', 'email' => 'ali@contoh.test', 'password' => 'rahsia123'])->assertRedirect('/');
        $u = User::where('email', 'ali@contoh.test')->sole();
        $this->in($u->team);

        return $u;
    }

    public function test_langkah_siap_sendiri_dari_daftar_sampai_parcel_pertama(): void
    {
        $u = $this->daftar();
        $g = fn () => Guide::of($u->team->fresh());
        $this->get('/')->assertOk()->assertSee('Selamat datang, Ali')->assertSee('0 daripada 5 siap')->assertDontSee('Jualan hari ini');
        $this->get('/products')->assertDontSee('Langkah seterusnya');

        $this->put('/settings', ['name' => 'Kedai Baru', 'phone' => '0123456789', 'couriers' => ['jt']]);
        $this->assertFalse($g()->done['shop']);
        $this->put('/settings', ['name' => 'Kedai Baru', 'phone' => '0123456789', 'address' => '1, Jalan Contoh', 'couriers' => ['jt'], 'receipt' => 'Terima kasih']);
        $this->assertTrue($g()->done['shop']);
        $this->get('/settings')->assertSee('Seterusnya: tambah produk kau')->assertSee('1/5');
        // Sekali sahaja untuk setiap langkah.
        $this->get('/settings')->assertDontSee('Seterusnya: tambah produk kau');

        $this->post('/products', ['name' => 'Kek', 'sku' => 'KEK', 'price' => '25', 'on_hand' => 5])->assertSessionHasNoErrors();
        $this->get('/products')->assertSee('Seterusnya: sambung marketplace');
        $this->post('/guide', ['do' => 'skip'])->assertRedirect('/?guide=1');
        $t = $u->team->fresh();
        $this->assertSame([true, 'Terima kasih', 'order'], [$t->settings['guide']['on'], $t->settings['receipt'], $g()->next()]);

        $this->post('/orders', $this->form(['qty' => [Product::sole()->id => 5]]))->assertSessionHasNoErrors();
        $o = Order::sole();
        $this->assertSame('send', $g()->next());
        $this->get('/')->assertSee('4 daripada 5 langkah siap')->assertSee("/orders/$o->id")->assertSee('Jualan hari ini');
        $this->get('/?guide=1')->assertSee('Selamat datang, Ali')->assertSee('Jualan hari ini');
        $o->update(['status' => 'shipped']);
        $this->get('/')->assertSee('Kedai kau dah berjalan');
        $this->post('/guide', ['do' => 'on'])->assertRedirect('/');
        $this->get('/')->assertDontSee('Kedai kau dah berjalan');
        $this->get('/settings')->assertDontSee('Panduan mula');
    }

    public function test_panduan_boleh_disembunyi_dan_dibuka_semula(): void
    {
        $this->daftar();
        $this->post('/guide', ['do' => 'on']);
        $this->get('/')->assertDontSee('Selamat datang, Ali')->assertSee('Jualan hari ini');
        $this->get('/settings')->assertSee('Panduan mula');
        $this->get('/?guide=1')->assertSee('Selamat datang, Ali')->assertDontSee('Sembunyi panduan');
        $this->post('/guide', ['do' => 'lain'])->assertSessionHasErrors('do');
    }

    public function test_kedai_lama_dan_staf_biasa_tak_nampak_panduan(): void
    {
        $s = $this->shop();
        $this->order($s);
        $this->actingAs($s->admin)->get('/')->assertOk()->assertDontSee('langkah siap')->assertDontSee('Selamat datang');
        $this->get('/settings')->assertDontSee('Panduan mula');
        $b = $this->shop('B', 0);
        $this->actingAs($b->sales)->get('/?guide=1')->assertOk()->assertDontSee('Selamat datang, Sales')->assertSee('Jualan hari ini');
        $this->post('/guide', ['do' => 'on'])->assertForbidden();
        $b->p->delete();
        $this->get('/')->assertSee('Admin kedai masih buat persediaan');
        // Order kedai lain tak dikira.
        $this->actingAs($b->admin)->get('/')->assertSee('Selamat datang, Admin')->assertSee('0 daripada 5 siap');
    }
}
