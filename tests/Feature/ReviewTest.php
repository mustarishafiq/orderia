<?php

namespace Tests\Feature;

use App\Mail\OrderMail;
use App\Models\Activity;
use App\Models\Message;
use App\Models\Order;
use App\Models\Review;
use App\Models\Shopfront;
use App\Support\Bell;
use App\Support\Message\BuyerText;
use App\Support\ReviewDesk;
use App\Support\ShopDesk;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    private function sampai(object $s, array $x = []): Order
    {
        $o = $this->order($s);
        $o->update($x + ['from_shop' => true, 'status' => 'done', 'done_at' => now()]);

        return $o;
    }

    private function kedai(string $n = 'A'): object
    {
        $s = $this->shop($n, 50);
        $s->f = Shopfront::create(['slug' => 'kedai-'.strtolower($n), 'open' => true, 'pickup' => true]);

        return $s;
    }

    private function url(object $s, Order $o): string
    {
        $this->in($s->team);

        return parse_url(ShopDesk::link($o, $s->f), PHP_URL_PATH);
    }

    public function test_pembeli_mengulas_dan_ia_keluar_selepas_kedai_luluskan(): void
    {
        $s = $this->kedai();
        $o = $this->sampai($s);
        $u = $this->url($s, $o);
        $this->get($u)->assertOk()->assertSee('Macam mana barang anda?')->assertSee('Siti H.');
        $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => 4, 'text' => 'Sedap <b>betul</b>']]])->assertRedirect("$u#reviews")->assertSessionHasNoErrors();
        $v = Review::sole();
        $this->assertSame([4, 'Sedap <b>betul</b>', 'Siti H.', null, $s->team->id], [$v->stars, $v->text, $v->name, $v->shown, $v->team_id]);
        // Belum lulus, jadi orang lain tak nampak langsung.
        $item = "/s/kedai-a/items/{$s->p->id}";
        $this->get($item)->assertOk()->assertDontSee('Sedap')->assertDontSee('Kata pembeli');
        $this->get('/s/kedai-a')->assertDontSee('(1)');
        $this->get($u)->assertSee('Kedai sedang menyemak');

        $this->actingAs($s->sales)->get('/reviews')->assertOk()->assertSee('Sedap &lt;b&gt;betul', false)->assertSee("#$o->number");
        $this->put("/reviews/$v->id", ['reply' => 'Terima kasih kak'])->assertSessionHas('ok');
        $this->put("/reviews/$v->id", ['shown' => 1])->assertSessionHas('ok');
        $this->assertSame(['shown', 'reply'], [array_key_first(Activity::where('type', 'review')->latest('id')->first()->changes), array_key_first(Activity::where('type', 'review')->oldest('id')->first()->changes)]);
        $this->actingAs($s->admin)->get('/activity')->assertOk()->assertSee('Ulasan diubah');
        auth()->logout();
        $this->get($item)->assertSee('Sedap &lt;b&gt;betul', false)->assertSee('Terima kasih kak')->assertSee('Siti H.')->assertDontSee('Siti Hajar')->assertSee('4.0');
        $this->get('/s/kedai-a')->assertSee('(1)');

        // Isi yang diubah perlu disemak semula. Hantar tanpa perubahan tak menyentuh apa-apa.
        $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => 4, 'text' => 'Sedap <b>betul</b>']]]);
        $this->assertTrue($v->fresh()->shown);
        $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => 1, 'text' => 'Tukar fikiran']]]);
        $this->assertNull($v->fresh()->shown);
        $this->get($item)->assertDontSee('Tukar fikiran')->assertDontSee('Kata pembeli');
        $this->assertSame(1, Review::count());
    }

    public function test_hanya_order_kedai_online_yang_dah_sampai_boleh_diulas(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $s = $this->kedai();
        foreach ([['status' => 'ready', 'done_at' => null], ['status' => 'shipped', 'done_at' => null, 'shipped_at' => now()], ['done_at' => now()->subDays(91)], ['status' => 'cancelled'], ['status' => 'returned']] as $x) {
            $o = $this->sampai($s, $x);
            $u = $this->url($s, $o);
            $this->get($u)->assertOk()->assertDontSee('Macam mana barang anda?');
            $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => 5]]])->assertSessionHasErrors('r');
        }
        $this->assertFalse(ReviewDesk::open($this->sampai($s, ['from_shop' => false])));
        // Courier tak semestinya memberitahu bila parcel sampai.
        $this->assertTrue(ReviewDesk::open($this->sampai($s, ['status' => 'shipped', 'done_at' => null, 'shipped_at' => now()->subDay()])));

        $o = $this->sampai($s);
        $u = $this->url($s, $o);
        $lain = $this->shop('B')->p;
        $this->in($s->team);
        $this->post("$u/reviews", ['r' => [$lain->id => ['stars' => 5]]])->assertSessionHasErrors('r');
        $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => 6]]])->assertSessionHasErrors();
        $this->post("$u/reviews", ['r' => [$s->p->id => ['text' => 'Tanpa bintang']]])->assertSessionHasErrors('r');
        $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => ['x']]]])->assertSessionHasErrors();
        $this->post("$u/reviews", ['r' => 'x'])->assertSessionHasErrors('r');
        $this->post(substr($u, 0, -12).'000000000000/reviews', ['r' => [$s->p->id => ['stars' => 5]]])->assertNotFound();
        $s->f->update(['reviews' => false]);
        $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => 5]]])->assertSessionHasErrors('r');
        $this->assertSame(0, Review::withoutGlobalScopes()->count());
    }

    public function test_gambar_ulasan_hanya_terbuka_selepas_lulus(): void
    {
        Storage::fake('local');
        $s = $this->kedai();
        $o = $this->sampai($s);
        $u = $this->url($s, $o);
        $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => 5, 'photo' => UploadedFile::fake()->image('a.jpg', 300, 200)]]])->assertSessionHasNoErrors();
        $v = Review::sole();
        $g = '/s/kedai-a/photos/'.basename($v->photo);
        $this->get($g)->assertNotFound();
        $v->update(['shown' => true]);
        $this->get($g)->assertOk();
        $s->f->update(['reviews' => false]);
        $this->get($g)->assertNotFound();
        $this->get("/s/kedai-a/items/{$s->p->id}")->assertDontSee('Kata pembeli');
        $s->f->update(['reviews' => true]);
        // Gambar lama dibuang dari simpanan bila pembeli membuangnya.
        $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => 5, 'drop' => 1]]]);
        $this->assertNull($v->fresh()->photo);
        Storage::disk('local')->assertMissing("photos/$v->photo");
        $this->post("$u/reviews", ['r' => [$s->p->id => ['stars' => 5, 'photo' => UploadedFile::fake()->create('a.pdf', 10)]]])->assertSessionHasErrors();
    }

    public function test_semakan_ikut_kedai_dan_peranan(): void
    {
        $a = $this->kedai();
        $v = Review::create(['order_id' => $this->sampai($a)->id, 'product_id' => $a->p->id, 'stars' => 2, 'text' => 'Rahsia A', 'sent_at' => now()]);
        $lama = Review::create(['order_id' => $this->sampai($a)->id, 'product_id' => $a->p->id, 'stars' => 5, 'sent_at' => now()]);
        $this->assertSame(2, Bell::away($a->sales, [])->nums['reviews']);
        $this->assertContains('review', Bell::away($a->sales, [])->rows()->pluck('key')->all());
        $this->assertNull(Bell::away($a->store, [])->nums['reviews']);
        $this->actingAs($a->store)->get('/reviews')->assertForbidden();
        $this->put("/reviews/$v->id", ['shown' => 1])->assertForbidden();
        $b = $this->kedai('B');
        $this->actingAs($b->admin)->get('/reviews')->assertOk()->assertDontSee('Rahsia A');
        $this->put("/reviews/$v->id", ['shown' => 1])->assertNotFound();
        $this->post('/reviews', ['ids' => [$v->id], 'until' => now()->timestamp]);
        $this->in($a->team);
        $this->assertNull($v->fresh()->shown);

        // Yang diubah pembeli selepas halaman dibuka tak ikut diluluskan.
        $this->travel(1)->minutes();
        $masa = now()->timestamp;
        $this->travel(1)->minutes();
        $lama->update(['text' => 'Baru ditukar']);
        $this->actingAs($a->admin)->post('/reviews', ['ids' => [$v->id, $lama->id], 'until' => $masa])->assertSessionHas('ok');
        $this->assertSame([true, null], [$v->fresh()->shown, $lama->fresh()->shown]);
        $this->get('/reviews?tab=shown&stars=2&search=rahsia')->assertOk()->assertSee('Rahsia A')->assertSee('Produk bawah 4 bintang');
        $this->get("/reviews?product={$a->p->id}")->assertOk()->assertSee('Rahsia A');
        $this->get('/reviews?search=%23'.$v->order->number.'&tab=shown')->assertSee('Rahsia A');
        $this->get('/reviews?tab[]=x&stars[]=1&product[]=2&search[]=q')->assertOk();
        $this->get("/orders/$v->order_id")->assertOk()->assertSee('Ulasan');
        $this->get('/orders/'.$this->sampai($a)->id)->assertSee('Minta ulasan');
    }

    public function test_nama_pembeli_dipendekkan_dan_email_ajak_mengulas(): void
    {
        foreach (['Hanis Rahim' => 'Hanis R.', 'aiman' => 'aiman', 'Lee  Mei Ling' => 'Lee M.', '0123456789' => null, 'a@b.test' => null, '' => null, 'Ali (kedai)' => 'Ali'] as $in => $out) {
            $this->assertSame($out, ReviewDesk::mask($in));
        }
        $s = $this->kedai();
        $o = $this->sampai($s);
        $m = Message::make(['kind' => 'delivered', 'data' => ['lang' => 'ms', 'v' => array_fill_keys(['name', 'no', 'shop', 'items', 'total', 'pay', 'courier', 'tracking', 'address'], 'x')]])->setRelation('order', $o);
        $this->assertSame('Ulas barang anda', (new OrderMail($m, $s->team))->go[0]);
        $this->assertStringEndsWith('#reviews', (new OrderMail($m, $s->team))->go[1]);
        $s->f->update(['reviews' => false]);
        $this->assertSame('Lihat order anda', (new OrderMail($m, $s->team))->go[0]);
        $this->assertNotEmpty(BuyerText::names());
    }
}
