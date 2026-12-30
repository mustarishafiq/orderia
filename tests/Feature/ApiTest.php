<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Customer;
use App\Models\Hook;
use App\Models\HookSend;
use App\Models\Order;
use App\Models\Platform;
use App\Support\HookDesk;
use App\Support\HookUrl;
use App\Support\OrderDesk;
use App\Support\Tenant;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiTest extends TestCase
{
    private object $s;

    protected function setUp(): void
    {
        parent::setUp();
        $this->s = $this->shop('A', 10);
        Http::preventStrayRequests();
    }

    private function key(bool $write = true, ?object $s = null): array
    {
        $s ??= $this->s;
        $this->in($s->team);
        [, $k] = ApiKey::issue($s->admin, 'Laman web', $write);
        app(Tenant::class)->id = null;

        return ['Authorization' => "Bearer $k"];
    }

    private function body(array $x = []): array
    {
        return $x + ['reference' => 'WEB-1', 'name' => 'Siti', 'phone' => '012-345 6789', 'address' => 'No 1, Jalan A', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'SGR', 'payment' => 'paid', 'courier' => 'jt', 'shipping' => 8.5, 'items' => [['sku' => $this->s->p->sku, 'quantity' => 2]]];
    }

    private function hook(array $events = ['order.created', 'order.shipped', 'stock.changed'], string $url = 'https://web.contoh.my/hook'): Hook
    {
        $this->in($this->s->team);

        return Hook::create(['url' => $url, 'events' => $events, 'secret' => 'whsec_ujian']);
    }

    public function test_kunci_wajib_dan_hanya_untuk_kedai_sendiri(): void
    {
        $this->getJson('/api/v1/orders')->assertStatus(401)->assertJsonStructure(['message']);
        $this->get('/api/v1/orders', ['Authorization' => 'Bearer ord_salah'])->assertStatus(401)->assertHeader('Content-Type', 'application/json');
        $o = $this->order($this->s);
        $lain = $this->shop('B');
        $k = $this->key(true, $lain);
        $this->getJson('/api/v1/orders', $k)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/orders/$o->number", $k)->assertStatus(404);
        $this->postJson("/api/v1/orders/$o->number/cancel", [], $k)->assertStatus(404);
        $this->getJson('/api/v1/tiada', $k)->assertStatus(404)->assertJsonStructure(['message']);
        $this->getJson("/api/v1/orders/$o->number", $this->key())->assertOk()->assertJsonPath('data.number', $o->number);
    }

    public function test_order_masuk_menempah_stok_dan_rujukan_sama_tak_berganda(): void
    {
        $k = $this->key();
        $this->postJson('/api/v1/orders', $this->body(), $k)->assertStatus(201)
            ->assertJsonPath('data.reference', 'WEB-1')->assertJsonPath('data.status', 'new')->assertJsonPath('data.attention', null)
            ->assertJsonPath('data.customer.phone', '60123456789')->assertJsonPath('data.address.state', 'Selangor')
            ->assertJsonPath('data.shipping', 8.5)->assertJsonPath('data.total', round(2 * $this->s->p->price / 100 + 8.5, 2));
        $this->postJson('/api/v1/orders', $this->body(['name' => 'Lain']), $k)->assertStatus(200)->assertJsonPath('data.customer.name', 'Siti');
        $this->in($this->s->team);
        $o = Order::sole();
        $this->assertSame(['website', null, 'paid', false], [$o->channel, $o->user_id, $o->pay, $o->from_shop]);
        $this->assertSame(2, $this->s->p->fresh()->reserved);
        $this->assertSame(['api', 'Laman web, WEB-1'], [$o->events()->reorder('id')->first()->kind, $o->events()->reorder('id')->first()->note]);
        $this->getJson('/api/v1/orders?reference=WEB-1&status=new', $k)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/orders?reference=WEB-2', $k)->assertJsonCount(0, 'data');
        $this->actingAs($this->s->admin)->get('/orders?tab=all&search=WEB-1')->assertOk()->assertSee('Siti');
    }

    public function test_catatan_untuk_staf_ikut_bahasa_kedai_dan_ralat_ikut_permintaan(): void
    {
        config(['orderia.locale' => 'ms']);
        $this->postJson('/api/v1/orders', $this->body(['discount' => 9999]), $this->key())->assertStatus(422)
            ->assertJsonPath('errors.discount.0', 'The discount is more than the order total.');
        $this->postJson('/api/v1/orders', $this->body(['courier' => 'auto']), $this->key())->assertStatus(201);
        $this->in($this->s->team);
        $n = Order::sole()->events()->pluck('note')->implode('|');
        $this->assertStringContainsString(__('No rule matched', [], 'ms'), $n);
        $this->assertStringNotContainsString('No rule matched', $n);
    }

    public function test_harga_laman_web_dipakai_dan_stok_tak_cukup_tetap_diterima(): void
    {
        $k = $this->key();
        $r = $this->postJson('/api/v1/orders', $this->body(['items' => [['sku' => strtolower($this->s->p->sku), 'quantity' => 50, 'price' => 1.15]], 'discount' => 5, 'shipping' => 0]), $k);
        $r->assertStatus(201)->assertJsonPath('data.attention', 'stock')->assertJsonPath('data.subtotal', 57.5)->assertJsonPath('data.total', 52.5);
        $this->in($this->s->team);
        $this->assertSame(0, $this->s->p->fresh()->reserved);
    }

    public function test_pelanggan_sedia_ada_tak_diubah(): void
    {
        $this->in($this->s->team);
        Customer::create(['name' => 'Nama Asal', 'phone' => '60123456789']);
        $this->postJson('/api/v1/orders', $this->body(), $this->key())->assertStatus(201);
        $this->in($this->s->team);
        $this->assertSame('Nama Asal', Customer::sole()->name);
    }

    public function test_ralat_menyebut_medan_yang_salah(): void
    {
        $k = $this->key();
        $sku = $this->s->p->sku;
        $this->postJson('/api/v1/orders', $this->body(['items' => [['sku' => 'TIADA', 'quantity' => 1], ['sku' => $sku, 'quantity' => 1], ['sku' => $sku, 'quantity' => 1]]]), $k)->assertStatus(422)->assertJsonValidationErrors(['items.0.sku', 'items.2.sku']);
        $this->postJson('/api/v1/orders', ['items' => 'x', 'phone' => ['a'], 'state' => ['b'], 'payment' => 'online'], $k)->assertStatus(422)->assertJsonValidationErrors(['items', 'phone', 'state', 'payment', 'name']);
        $this->postJson('/api/v1/orders', $this->body(['state' => 'Bali']), $k)->assertStatus(422)->assertJsonPath('errors.state.0', 'Use the full name of the state, such as Selangor.');
        $this->postJson('/api/v1/orders', $this->body(['state' => 'Bali']), $k + ['Accept-Language' => 'ms'])->assertJsonPath('errors.state.0', 'Guna nama penuh negeri, contohnya Selangor.');
        $this->postJson('/api/v1/orders', $this->body(['discount' => 99999]), $k)->assertStatus(422)->assertJsonValidationErrors('discount');
        $this->in($this->s->team);
        $this->assertSame(0, Order::count());
    }

    public function test_kunci_baca_sahaja_dan_langganan_tamat(): void
    {
        $k = $this->key(false);
        $this->getJson('/api/v1/shop', $k)->assertOk()->assertJsonPath('data.can_write', false);
        $this->postJson('/api/v1/orders', $this->body(), $k)->assertStatus(403);
        $k = $this->key();
        Platform::mine()->update(['on' => true]);
        $this->s->team->update(['sub' => 'plan', 'trial_ends_at' => now()->subDays(60)]);
        $this->postJson('/api/v1/orders', $this->body(), $k)->assertStatus(402);
        $this->getJson('/api/v1/products', $k)->assertOk();
        $this->s->team->update(['blocked_at' => now()]);
        $this->getJson('/api/v1/products', $k)->assertStatus(403);
    }

    public function test_produk_dan_stok(): void
    {
        $k = $this->key();
        $p = $this->s->p;
        $this->getJson('/api/v1/products?per_page=1', $k)->assertOk()->assertJsonPath('data.0.sku', $p->sku)->assertJsonPath('data.0.available', 10)->assertJsonStructure(['data', 'page', 'next_page']);
        $this->putJson("/api/v1/stock/$p->sku", ['quantity' => 25], $k)->assertOk()->assertJsonPath('data.available', 25);
        $this->putJson("/api/v1/stock/$p->sku", ['quantity' => -1], $k)->assertStatus(422);
        $this->putJson("/api/v1/stock/$p->sku", ['quantity' => 5, 'warehouse' => 'Tiada'], $k)->assertStatus(422);
        $this->putJson('/api/v1/stock/TIADA', ['quantity' => 5], $k)->assertStatus(404);
        $this->in($this->s->team);
        $this->assertSame('API: Laman web', $p->moves()->latest('id')->first()->note);
    }

    public function test_bayar_dan_batal(): void
    {
        $k = $this->key();
        $n = $this->postJson('/api/v1/orders', $this->body(['payment' => 'bank']), $k)->assertJsonPath('data.attention', 'unpaid')->json('data.number');
        $this->postJson("/api/v1/orders/$n/paid", [], $k)->assertOk()->assertJsonPath('data.attention', null);
        $this->postJson("/api/v1/orders/$n/cancel", ['reason' => 'Silap'], $k)->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/v1/orders/$n/cancel", [], $k)->assertOk();
        $this->postJson("/api/v1/orders/$n/paid", [], $k)->assertStatus(422);
        $this->in($this->s->team);
        $this->assertSame(0, $this->s->p->fresh()->reserved);
    }

    public function test_webhook_dihantar_dengan_tandatangan_dan_keadaan_terkini(): void
    {
        $this->hook();
        Http::fake(['web.contoh.my/*' => Http::response('ok')]);
        $o = $this->order($this->s, 2);
        $this->in($this->s->team);
        $this->assertSame(['order.created', 'stock.changed'], HookSend::orderBy('event')->pluck('event')->all());
        // Stok berubah lagi sebelum dihantar: satu berita sahaja, dengan nombor terakhir.
        OrderDesk::adjust($this->s->p, 20, true, $this->s->admin);
        $this->assertSame(2, HookDesk::flush());
        $got = Http::recorded()->map(fn ($x) => $x[0]->data())->keyBy('event');
        $this->assertSame($o->number, $got['order.created']['data']['number']);
        $this->assertSame(18, $got['stock.changed']['data']['available']);
        Http::assertSent(function (Sent $r) {
            [$t, $v] = explode(',', $r->header('Orderia-Signature')[0]);

            return substr($v, 3) === hash_hmac('sha256', substr($t, 2).'.'.$r->body(), 'whsec_ujian') && $r->header('Orderia-Delivery')[0] === $r->data()['id'];
        });
        // Parcel keluar tak mengubah bilangan yang boleh dijual.
        OrderDesk::advance([$o->id], 'new', $this->s->admin);
        OrderDesk::advance([$o->id], 'processing', $this->s->admin);
        OrderDesk::advance([$o->id], 'ready', $this->s->admin);
        $this->assertSame(['order.shipped'], HookSend::where('status', 'queued')->pluck('event')->all());
        $this->assertSame(0, HookSend::where('team_id', '!=', $this->s->team->id)->count());
    }

    public function test_gagal_dicuba_lagi_kemudian_berhenti_dan_loceng_memberitahu(): void
    {
        $h = $this->hook(['order.created']);
        Http::fake(['web.contoh.my/*' => Http::response('<b>Rosak</b>', 500)]);
        $this->order($this->s);
        HookDesk::flush();
        $this->in($this->s->team);
        $s = HookSend::sole();
        $this->assertSame(['queued', 500, 1], [$s->status, $s->code, $s->attempts]);
        $this->assertStringContainsString('Rosak', $s->error);
        $this->assertStringNotContainsString('<b>', $s->error);
        $isi = $s->body;
        $this->assertSame(0, HookDesk::flush());
        $this->travel(25)->hours();
        HookDesk::flush();
        $this->assertNotNull($h->fresh()->broken_at);
        $this->assertSame('failed', $s->fresh()->status);
        $this->assertSame($isi, $s->fresh()->body);
        $this->actingAs($this->s->admin)->get('/alerts')->assertOk()->assertSee('web.contoh.my');
        // Order baru tak masuk giliran alamat yang terhenti.
        $this->order($this->s);
        $this->in($this->s->team);
        $this->assertSame(1, HookSend::count());
        $this->put("/settings/developer/webhooks/$h->id", ['active' => 1, 'events' => ['order.created']])->assertSessionHas('ok');
        $this->in($this->s->team);
        $this->assertNull($h->fresh()->broken_at);
        $this->post("/settings/developer/sends/$s->id")->assertSessionHas('ok');
        $this->in($this->s->team);
        $this->assertSame('queued', $s->fresh()->status);
    }

    /** Http::fake tak melalui curl, jadi pilihan curl yang ditolak hanya kelihatan dengan sambungan sebenar. */
    public function test_sambungan_sebenar_guna_pilihan_yang_sah(): void
    {
        config(['orderia.hooks_local' => true]);
        Http::preventStrayRequests(false);
        Exceptions::fake();
        $h = $this->hook(['order.created'], 'http://127.0.0.1:1/');
        $this->assertSame(__('Could not connect to the address.'), HookDesk::test($h)->error);
        Exceptions::assertNothingReported();
    }

    public function test_410_terus_berhenti(): void
    {
        $h = $this->hook(['order.created']);
        Http::fake(['web.contoh.my/*' => Http::response('', 410)]);
        $this->order($this->s);
        HookDesk::flush();
        $this->in($this->s->team);
        $this->assertNotNull($h->fresh()->broken_at);
        $this->assertSame('failed', HookSend::sole()->status);
    }

    public function test_alamat_dalaman_tak_boleh_dihubungi(): void
    {
        foreach (['http://contoh.my', 'https://localhost/x', 'https://127.0.0.1/', 'https://[::1]/', 'https://2130706433/', 'https://0x7f.1/', 'https://a:b@contoh.my/', 'https://contoh.my:22/', 'https://contoh.my\\@dalaman.my/', 'ftp://contoh.my', 'https://contoh.my/ x'] as $u) {
            $this->assertFalse(HookUrl::fine($u), $u);
        }
        $this->assertTrue(HookUrl::fine('https://contoh.my:8443/a?b=1'));
        foreach (['10.0.0.5', '127.0.0.1', '169.254.169.254', '192.168.1.1', '100.64.0.1', '0.0.0.0', '224.0.0.1'] as $ip) {
            config(['orderia.hooks_dns.dalaman_my' => ['93.184.216.34', $ip]]);
            $this->assertNull(HookUrl::pin('https://dalaman.my/'), $ip);
        }
        $this->assertSame(['contoh.my:443:93.184.216.34'], HookUrl::pin('https://contoh.my/x'));
        $h = $this->hook(['order.created'], 'https://dalaman.my/');
        Http::fake();
        $this->actingAs($this->s->admin)->post("/settings/developer/webhooks/$h->id/test")->assertSessionHasErrors('test');
        Http::assertNothingSent();
    }

    public function test_halaman_tetapan(): void
    {
        $this->actingAs($this->s->sales)->get('/settings/developer')->assertForbidden();
        $this->actingAs($this->s->admin)->get('/settings/developer')->assertOk()->assertSee('Belum ada kunci');
        $this->post('/settings/developer/keys', ['name' => 'Web', 'write' => 1, 'current' => 'salah'])->assertSessionHasErrors('current');
        $r = $this->post('/settings/developer/keys', ['name' => 'Web', 'write' => 1, 'current' => 'rahsia123']);
        $k = $r->getSession()->get('key')['full'];
        $this->get('/settings/developer')->assertSee($k);
        $this->get('/settings/developer')->assertDontSee($k)->assertSee(substr($k, -4));
        $this->in($this->s->team);
        $this->assertStringNotContainsString($k, json_encode(ApiKey::sole()->getAttributes()));
        $this->post('/settings/developer/webhooks', ['url' => 'http://x.my', 'events' => ['order.paid'], 'current' => 'rahsia123'])->assertSessionHasErrors('url');
        $this->post('/settings/developer/webhooks', ['url' => 'https://web.contoh.my/h', 'events' => ['lain'], 'current' => 'rahsia123'])->assertSessionHasErrors('events.0');
        $this->post('/settings/developer/webhooks', ['url' => 'https://web.contoh.my/h', 'events' => ['order.paid'], 'current' => 'rahsia123'])->assertSessionHas('ok');
        Http::fake(['web.contoh.my/*' => Http::response('', 204)]);
        $this->in($this->s->team);
        $h = Hook::sole();
        $this->post("/settings/developer/webhooks/$h->id/test")->assertSessionHas('ok');
        $this->get('/settings/developer')->assertOk()->assertSee('web.contoh.my')->assertSee('Diterima');
        $this->get('/settings')->assertSee('API dan webhook');
        $this->get('/activity')->assertOk()->assertSee('Kunci API')->assertDontSee('whsec_');
        $this->in($this->s->team);
        $this->delete('/settings/developer/keys/'.ApiKey::sole()->id)->assertSessionHas('ok');
        $this->delete("/settings/developer/webhooks/$h->id")->assertSessionHas('ok');
        Auth::logout();
        $this->getJson('/api/v1/shop', ['Authorization' => "Bearer $k"])->assertStatus(401);
        $this->in($this->s->team);
        $this->assertSame(0, HookSend::count());
        $lain = $this->shop('B');
        $x = $this->hook();
        $this->actingAs($lain->admin)->delete("/settings/developer/webhooks/$x->id")->assertNotFound();
    }

    public function test_kunci_boleh_dipadam_walaupun_langganan_tamat(): void
    {
        $this->key();
        Platform::mine()->update(['on' => true]);
        $this->s->team->update(['sub' => 'plan', 'trial_ends_at' => now()->subDays(60)]);
        $this->in($this->s->team);
        $id = ApiKey::sole()->id;
        $this->actingAs($this->s->admin->fresh())->delete("/settings/developer/keys/$id")->assertSessionHas('ok');
        $this->in($this->s->team);
        $this->assertSame(0, ApiKey::count());
    }

    public function test_sistem_luar_pasang_webhook_sendiri_dan_ia_mati_bersama_kunci(): void
    {
        $k = $this->key();
        $b = ['url' => 'https://web.contoh.my/wp-json/orderia/v1/webhook', 'events' => ['order.shipped', 'stock.changed']];
        $this->putJson('/api/v1/webhook', $b, $this->key(false))->assertStatus(403);
        $this->putJson('/api/v1/webhook', ['url' => 'http://10.0.0.1/x'] + $b, $k)->assertStatus(422)->assertJsonValidationErrors('url');
        $r = $this->putJson('/api/v1/webhook', $b, $k)->assertStatus(201)->json('data.secret');
        $this->assertStringStartsWith('whsec_', $r);
        $this->in($this->s->team);
        Hook::sole()->update(['broken_at' => now()]);
        $this->putJson('/api/v1/webhook', ['events' => ['order.shipped']] + $b, $k)->assertStatus(200)->assertJsonPath('data.secret', $r)->assertJsonPath('data.active', true);
        $this->in($this->s->team);
        $h = Hook::sole();
        $this->assertSame([null, ['order.shipped']], [$h->broken_at, $h->events]);
        // Alamat baru dapat rahsia baru.
        $this->assertNotSame($r, $this->putJson('/api/v1/webhook', ['url' => 'https://lain.contoh.my/h'] + $b, $k)->json('data.secret'));
        $this->actingAs($this->s->admin)->get('/settings/developer')->assertOk()->assertSee('Laman web. It keeps the secret by itself.');
        $this->post("/settings/developer/webhooks/$h->id/secret")->assertNotFound();
        $this->in($this->s->team);
        $h->fresh()->api_key_id && $this->delete("/settings/developer/keys/$h->api_key_id")->assertSessionHas('ok');
        $this->in($this->s->team);
        $this->assertSame(0, Hook::count());
        $k = $this->key();
        $this->putJson('/api/v1/webhook', $b, $k)->assertStatus(201);
        // Kunci baru untuk laman web yang sama menggantikan webhook kunci lama.
        $k = $this->key();
        $this->putJson('/api/v1/webhook', $b, $k)->assertStatus(201);
        $this->in($this->s->team);
        $this->assertSame(1, Hook::count());
        $this->deleteJson('/api/v1/webhook', [], $k)->assertOk();
        $this->in($this->s->team);
        $this->assertSame(0, Hook::count());
    }

    public function test_tapis_order_dari_api_sahaja(): void
    {
        $this->order($this->s);
        $k = $this->key();
        $this->postJson('/api/v1/orders', $this->body(), $k)->assertStatus(201);
        $this->getJson('/api/v1/orders', $k)->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/orders?from_api=1', $k)->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', 'WEB-1');
    }

    public function test_plugin_woocommerce_dimuat_turun_dengan_alamat_siap(): void
    {
        $r = $this->get('/docs/woocommerce.zip')->assertOk()->assertHeader('Content-Type', 'application/zip');
        $path = $r->baseResponse->getFile()->getPathname();
        $z = new \ZipArchive;
        $this->assertTrue($z->open($path));
        $this->assertStringContainsString(var_export(url('/'), true), $z->getFromName('orderia-for-woocommerce/address.php'));
        $this->assertStringContainsString('Plugin Name: Orderia for WooCommerce', $z->getFromName('orderia-for-woocommerce/orderia-for-woocommerce.php'));
        foreach (['src/Api.php', 'src/Admin.php', 'assets/admin.css', 'languages/orderia-for-woocommerce-ms_MY.l10n.php', 'uninstall.php'] as $f) {
            $this->assertNotFalse($z->locateName("orderia-for-woocommerce/$f"), $f);
        }
        $z->close();
        unlink($path);
    }

    public function test_panduan_awam(): void
    {
        $this->get('/docs/api')->assertOk()->assertSee('/api/v1')->assertSee('Orderia-Signature');
        $this->withCookie('bahasa', 'en')->get('/docs/api')->assertSee('Check the sender');
    }
}
