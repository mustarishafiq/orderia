<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shopfront;
use App\Models\Wait;
use App\Support\OrderDesk;
use App\Support\WaitDesk;
use Tests\TestCase;

class WaitTest extends TestCase
{
    /** Kedai dengan satu produk yang dah habis. */
    private function kedai(string $n = 'A'): object
    {
        $s = $this->shop($n, 0);
        $s->f = Shopfront::create(['slug' => 'kedai-'.strtolower($n), 'open' => true, 'cod' => true, 'bank' => false, 'pickup' => true]);
        $s->u = '/s/kedai-'.strtolower($n);
        $s->i = "$s->u/items/{$s->p->id}";

        return $s;
    }

    public function test_pembeli_minta_stok_masuk_diberitahu_dan_beli(): void
    {
        $s = $this->kedai();
        $this->get($s->u)->assertOk()->assertSee('Beritahu saya');
        $this->get($s->i)->assertOk()->assertSee('Beritahu saya bila ada stok')->assertDontSee('data-masuk', false);
        $this->post("$s->i/wait", ['name' => 'Hana', 'phone' => '019-876 5432'])->assertRedirect($s->i);
        $this->get($s->i)->assertSee('Kami akan beritahu anda')->assertSee('019-876 5432');
        // Minta dua kali tak menambah baris, dan giliran asal kekal.
        $w = Wait::sole();
        $this->travel(1)->days();
        $this->post("$s->i/wait", ['phone' => '0198765432']);
        $this->assertTrue($w->asked_at->eq(Wait::sole()->asked_at));
        $this->assertSame('Hana', Wait::sole()->name);

        $this->actingAs($s->sales)->get('/waiting')->assertOk()->assertSee('1 pembeli')->assertDontSee('019-876 5432');
        $this->actingAs($s->sales)->post("/waiting/$w->id")->assertSessionHasErrors('wait');
        $this->assertNull($w->fresh()->told_at);

        $this->in($s->team);
        OrderDesk::adjust($s->p->fresh(), 5, false, $s->admin);
        $this->actingAs($s->sales)->get('/waiting')->assertOk()->assertSee('019-876 5432')->assertSee('Stok 5');
        $this->actingAs($s->sales)->get('/alerts')->assertSee('Stok dah masuk, beritahu pembeli');
        $to = rawurldecode($this->actingAs($s->sales)->post("/waiting/$w->id")->headers->get('Location'));
        $this->assertStringStartsWith('https://wa.me/60198765432?text=Hai Hana, Sambal A 240 g dah ada stok', $to);
        $this->assertStringContainsString($s->i, $to);
        $this->actingAs($s->sales)->get('/waiting?tab=told')->assertOk()->assertSee('019-876 5432');

        $this->app['auth']->forgetGuards();
        $this->get($s->i)->assertSee('data-masuk', false)->assertDontSee('Kami akan beritahu anda');
        $this->post("$s->u/checkout", ['qty' => [$s->p->id => 1], 'token' => str_repeat('a', 40), 'expected' => 1890, 'courier' => 'self', 'pay' => 'cod', 'name' => 'Hana', 'phone' => '0198765432'])->assertSessionHasNoErrors();
        $w->refresh();
        $this->assertSame([Order::sole()->id, null, null], [$w->order_id, $w->phone, $w->name]);
        $this->actingAs($s->sales)->get('/waiting?tab=won')->assertOk()->assertSee('#'.Order::sole()->number);
        $this->actingAs($s->sales)->post("/waiting/$w->id")->assertRedirect('/waiting');
    }

    public function test_batal_dan_permintaan_yang_tak_sah(): void
    {
        $s = $this->kedai();
        $this->post("$s->i/wait", ['phone' => '12'])->assertSessionHasErrors('phone');
        $this->post("$s->i/wait", ['phone' => ['a']])->assertSessionHasErrors('phone');
        $this->post("$s->i/wait", ['phone' => '0198765432', 'website' => 'x']);
        $this->assertSame(0, Wait::count());
        $this->post("$s->i/wait", ['phone' => '0198765432']);
        // Orang lain tak boleh membatalkan permintaan ni.
        $kod = session()->all();
        $this->flushSession();
        $this->delete("$s->i/wait")->assertRedirect();
        $this->assertSame(1, Wait::count());
        $this->withSession($kod)->delete("$s->i/wait")->assertRedirect($s->i);
        $this->assertSame(0, Wait::count());

        $s->f->update(['waits' => false]);
        $this->get($s->i)->assertOk()->assertDontSee('Beritahu saya');
        $this->post("$s->i/wait", ['phone' => '0198765432'])->assertNotFound();
        $s->f->update(['waits' => true]);
        $this->in($s->team);
        OrderDesk::adjust($s->p->fresh(), 5, false, $s->admin);
        $this->post("$s->i/wait", ['phone' => '0198765432'])->assertRedirect($s->i);
        $this->assertSame(0, Wait::count());
    }

    public function test_kedai_dan_peranan_lain_tak_nampak(): void
    {
        $a = $this->kedai();
        $this->post("$a->i/wait", ['phone' => '0198765432']);
        $w = Wait::sole();
        $this->actingAs($a->store)->get('/waiting')->assertForbidden();
        $b = $this->kedai('B');
        $this->actingAs($b->sales)->get('/waiting')->assertOk()->assertDontSee('Sambal A');
        $this->actingAs($b->sales)->post("/waiting/$w->id")->assertNotFound();
        $this->actingAs($b->sales)->delete("/waiting/$w->id")->assertNotFound();
        $this->post("$b->u/items/{$a->p->id}/wait", ['phone' => '0198765432'])->assertNotFound();
        $this->actingAs($a->sales)->delete("/waiting/$w->id")->assertRedirect();
        $this->assertSame(0, Wait::withoutGlobalScopes()->count());
    }

    public function test_nombor_dipadam_sendiri(): void
    {
        $s = $this->kedai();
        $this->post("$s->i/wait", ['phone' => '0198765432']);
        $this->post("$s->i/wait", ['phone' => '0198765433']);
        Wait::latest('id')->first()->update(['told_at' => now()]);
        $this->travel(WaitDesk::AFTER + 1)->days();
        $this->assertSame(1, WaitDesk::prune());
        $this->travel(WaitDesk::KEEP)->days();
        $this->assertSame(1, WaitDesk::prune());
    }
}
