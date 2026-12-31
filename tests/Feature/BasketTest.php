<?php

namespace Tests\Feature;

use App\Models\Basket;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Shopfront;
use App\Support\AutoDesk;
use App\Support\BasketDesk;
use Tests\TestCase;

class BasketTest extends TestCase
{
    private function kedai(string $n = 'A'): object
    {
        $s = $this->shop($n, 10);
        $s->team->update(['settings' => ['couriers' => ['jt' => 800, 'self' => 0]]]);
        AutoDesk::save($s->team, 'courier', 'jt');
        $s->f = Shopfront::create(['slug' => 'kedai-'.strtolower($n), 'open' => true, 'cod' => true, 'bank' => false, 'pickup' => true]);
        $s->u = '/s/kedai-'.strtolower($n);

        return $s;
    }

    private function taip(object $s, array $x = []): array
    {
        return $x + ['token' => str_repeat('a', 40), 'name' => 'Pembeli Baru', 'phone' => '019-876 5432', 'lang' => 'ms', 'remind' => 1, 'qty' => [$s->p->id => 2]];
    }

    private function hantar(object $s, array $x = []): array
    {
        return $x + ['qty' => [$s->p->id => 2], 'token' => str_repeat('a', 40), 'expected' => 3780, 'courier' => 'self', 'pay' => 'cod', 'name' => 'Pembeli Baru', 'phone' => '019-876 5432'];
    }

    public function test_troli_disimpan_diingatkan_dan_jadi_order(): void
    {
        $s = $this->kedai();
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 2]]);
        $this->get("$s->u/checkout")->assertOk()->assertSee('data-ingat', false);
        $this->post("$s->u/keep", $this->taip($s))->assertNoContent();
        $b = Basket::sole();
        $this->assertSame(['60198765432', 'Pembeli Baru', 3780, [$s->p->id => 2]], [$b->phone, $b->name, $b->total, $b->items]);
        // Mungkin masih mengisi borang, jadi belum disenaraikan.
        $this->actingAs($s->sales)->get('/carts')->assertOk()->assertDontSee('019-876 5432');
        $this->travel(61)->minutes();
        $this->actingAs($s->sales)->get('/carts')->assertOk()->assertSee('019-876 5432')->assertSee('RM37.80');
        $this->actingAs($s->sales)->get('/alerts')->assertOk()->assertSee('Troli tertinggal');
        $to = $this->actingAs($s->sales)->post("/carts/$b->id")->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/60198765432?text=', $to);
        $teks = rawurldecode($to);
        $this->assertStringContainsString('Hai Pembeli Baru, barang anda', $teks);
        $this->assertStringContainsString("2 x {$s->p->name}", $teks);
        $this->assertStringContainsString("$s->u/carts/$b->key", $teks);
        $this->actingAs($s->sales)->get('/carts?tab=sent')->assertOk()->assertSee('019-876 5432');

        // Telefon lain, tanpa troli dalam sesi.
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get("$s->u/carts/$b->key")->assertRedirect("$s->u/checkout");
        $this->get("$s->u/checkout")->assertOk()->assertSee('value="019-876 5432"', false)->assertSee('value="2"', false);
        $this->post("$s->u/checkout", $this->hantar($s))->assertSessionHasNoErrors();
        $b->refresh();
        $this->assertSame([Order::sole()->id, null, null], [$b->order_id, $b->phone, $b->name]);
        $this->actingAs($s->sales)->get('/carts?tab=won')->assertOk()->assertSee('#'.Order::sole()->number);
        $this->assertSame(1, BasketDesk::sums()['n']);
        $this->get("$s->u/carts/$b->key")->assertRedirect($s->u);
        $this->actingAs($s->sales)->post("/carts/$b->id")->assertRedirect('/carts');
    }

    public function test_pembeli_boleh_tolak_dan_nombor_tak_berganda(): void
    {
        $s = $this->kedai();
        $this->post("$s->u/keep", $this->taip($s, ['remind' => 0]));
        $this->assertSame(0, Basket::count());
        $this->post("$s->u/keep", $this->taip($s));
        // Nombor dibetulkan dalam borang yang sama, dan nombor yang sama dari borang lain.
        $this->post("$s->u/keep", $this->taip($s, ['phone' => '019-876 5433']));
        $this->post("$s->u/keep", $this->taip($s, ['phone' => '019-876 5433', 'token' => str_repeat('b', 40), 'qty' => [$s->p->id => 1]]));
        $this->assertSame(['60198765433', 1890], [Basket::sole()->phone, Basket::sole()->total]);
        $this->post("$s->u/keep", $this->taip($s, ['remind' => 0, 'token' => str_repeat('b', 40)]));
        $this->assertSame(0, Basket::count());
        foreach ([['phone' => '12'], ['token' => 'x'], ['qty' => []], ['qty' => [99999 => 1]], ['website' => 'x'], ['phone' => ['a']], ['qty' => 'x']] as $x) {
            $this->post("$s->u/keep", $this->taip($s, $x))->assertNoContent();
        }
        $this->assertSame(0, Basket::count());
        // Pembeli yang dah minta berhenti menerima WhatsApp.
        Customer::create(['name' => 'X', 'phone' => '60198765432', 'wa_stopped_at' => now()]);
        $this->post("$s->u/keep", $this->taip($s));
        $this->assertSame(0, Basket::count());
        $s->f->update(['baskets' => false]);
        $this->post("$s->u/keep", $this->taip($s, ['phone' => '0112223334']));
        $this->assertSame(0, Basket::count());
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 1]]);
        $this->get("$s->u/checkout")->assertOk()->assertDontSee('data-ingat', false);
    }

    public function test_order_tanpa_peringatan_memadam_troli(): void
    {
        $s = $this->kedai();
        $this->post("$s->u/keep", $this->taip($s));
        // Nombor lain masa hantar, tapi borang yang sama.
        $this->post("$s->u/checkout", $this->hantar($s, ['phone' => '0112223334']))->assertSessionHasNoErrors();
        $this->assertSame(0, Basket::count());
        // Permintaan simpan yang sampai lewat.
        $this->post("$s->u/keep", $this->taip($s));
        $this->assertSame(0, Basket::count());
    }

    public function test_kedai_lain_dan_peranan_lain_tak_nampak(): void
    {
        $a = $this->kedai();
        $this->post("$a->u/keep", $this->taip($a));
        $b = Basket::sole();
        $this->travel(2)->hours();
        $this->actingAs($a->store)->get('/carts')->assertForbidden();
        $lain = $this->kedai('B');
        $this->actingAs($lain->sales)->get('/carts')->assertOk()->assertDontSee('019-876 5432');
        $this->actingAs($lain->sales)->post("/carts/$b->id")->assertNotFound();
        $this->actingAs($lain->sales)->delete("/carts/$b->id")->assertNotFound();
        $this->get("$lain->u/carts/$b->key")->assertRedirect($lain->u);
        $this->actingAs($a->sales)->delete("/carts/$b->id")->assertRedirect();
        $this->assertSame(0, Basket::withoutGlobalScopes()->count());
    }

    public function test_troli_lama_dipadam_sendiri(): void
    {
        $s = $this->kedai();
        $this->post("$s->u/keep", $this->taip($s));
        $this->travel(BasketDesk::KEEP - 1)->days();
        $this->assertSame(0, BasketDesk::prune());
        $this->travel(2)->days();
        $this->assertSame(0, Basket::left()->count());
        $this->assertSame(1, BasketDesk::prune());
    }
}
