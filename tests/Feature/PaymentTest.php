<?php

namespace Tests\Feature;

use App\Models\GatewayLink;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\Shopfront;
use App\Models\Team;
use App\Support\AutoDesk;
use App\Support\OrderDesk;
use App\Support\Pay\Billplz;
use App\Support\PayDesk;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    /** Kunci contoh yang diterbitkan dalam dokumen Billplz, bukan kunci sesiapa. */
    private const KUNCI = 'S-s7b4yWpp9h7rrkNM1i3Z_g';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.payments.demo' => false]);
        URL::forceRootUrl('https://kedai.test');
        URL::forceScheme('https');
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function sambung(object $s, array $x = []): GatewayLink
    {
        $this->in($s->team);

        return $s->l = GatewayLink::create($x + ['kind' => 'billplz', 'account' => 'kol1', 'secret' => 'rahsia', 'sign' => self::KUNCI, 'hook' => Str::lower(Str::random(40))]);
    }

    private function ada(object $s, array $x = [], int $qty = 1): Order
    {
        return $this->order($s, $qty, $x + ['pay' => 'online']);
    }

    /** Billplz palsu. $s->bil ialah keadaan setiap bil di sebelah mereka. */
    private function billplz(object $s): void
    {
        $s->bil = [];
        Http::fake(function (Request $r) use ($s) {
            $u = parse_url($r->url(), PHP_URL_PATH);
            if ($r->method() === 'POST') {
                $id = 'bil'.(count($s->bil) + 1);
                $s->bil[$id] = ['id' => $id, 'collection_id' => 'kol1', 'paid' => false, 'state' => 'due', 'amount' => (int) $r['amount'], 'paid_amount' => 0, 'url' => "https://www.billplz.com/bills/$id"];

                return Http::response($s->bil[$id]);
            }
            $id = Str::after($u, '/bills/');
            if (str_ends_with($id, '/transactions')) {
                return Http::response(['bill_id' => 'x', 'transactions' => [['id' => 't', 'status' => 'completed', 'payment_channel' => 'FPX']]]);
            }
            if (! isset($s->bil[$id])) {
                return Http::response(['error' => ['type' => 'RecordNotFound', 'message' => 'Not found']], 404);
            }
            if ($r->method() === 'DELETE') {
                if ($s->bil[$id]['paid']) {
                    return Http::response(['error' => ['message' => 'Bill cannot be deleted']], 422);
                }
                $s->bil[$id]['state'] = 'deleted';

                return Http::response([]);
            }

            return Http::response($s->bil[$id]);
        });
    }

    private function berita(string $ref, int $rm, array $x = [], ?string $kunci = self::KUNCI): array
    {
        $d = $x + ['id' => $ref, 'collection_id' => 'kol1', 'paid' => 'true', 'state' => 'paid', 'amount' => (string) $rm, 'paid_amount' => (string) $rm, 'due_at' => '2026-12-31', 'email' => '', 'mobile' => '+60123456789', 'name' => 'SITI HAJAR ', 'url' => "https://www.billplz.com/bills/$ref", 'paid_at' => now()->format('Y-m-d H:i:s O')];

        return $d + ['x_signature' => hash_hmac('sha256', Billplz::source($d), $kunci)];
    }

    private function hantar(GatewayLink $l, array $d)
    {
        return $this->call('POST', "/webhooks/payments/$l->hook", [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], http_build_query($d));
    }

    /** Pembeli tekan Bayar. */
    private function bayar(Order $o, array $d = []): Payment
    {
        $this->post("/pay/$o->pay_key", $d)->assertSessionHasNoErrors();

        return $o->payments()->first();
    }

    // ---------- Billplz ----------

    public function test_tandatangan_sama_dengan_contoh_dalam_dokumen_billplz(): void
    {
        $d = ['id' => 'zq0tm2wc', 'paid_at' => '2018-09-27 15:15:09 +0800', 'paid' => 'true'];
        $this->assertSame('billplzidzq0tm2wc|billplzpaid_at2018-09-27 15:15:09 +0800|billplzpaidtrue', Billplz::source($d, 'billplz'));
        $this->assertSame('4aab095fe5a39b1d534500988f9a0cb085cd1b6d5bbb55dd4e02ea6fa102b47b', hash_hmac('sha256', Billplz::source($d, 'billplz'), self::KUNCI));
    }

    public function test_pembeli_bayar_melalui_pautan_dan_order_sah_sendiri(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s);
        $this->billplz($s);
        $o = $this->ada($s);
        $this->assertSame(['unpaid', 24], [$o->hold, strlen($o->pay_key)]);
        $this->get("/pay/$o->pay_key")->assertOk()->assertSee('RM26.90')->assertSee('Bayar sekarang')->assertDontSee('22, Jalan Contoh 4')->assertDontSee('Siti Hajar')->assertHeader('X-Robots-Tag');
        $this->post("/pay/$o->pay_key")->assertRedirect('https://www.billplz.com/bills/bil1');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['amount'] === 2690 && $r['collection_id'] === 'kol1' && $r['mobile'] === '+60123456789' && $r['callback_url'] === "https://kedai.test/webhooks/payments/$l->hook" && $r['redirect_url'] === "https://kedai.test/pay/$o->pay_key/".Payment::sole()->id && $r->hasHeader('Authorization', 'Basic '.base64_encode('rahsia:')));
        // Tekan dua kali tak buat dua bil.
        $this->post("/pay/$o->pay_key")->assertRedirect('https://www.billplz.com/bills/bil1');
        $this->assertSame(1, Payment::count());

        $this->hantar($l, $this->berita('bil1', 2690))->assertOk();
        $o->refresh();
        $this->assertSame([null, 'online', 'new'], [$o->hold, $o->pay, $o->status]);
        $this->assertNotNull($o->paid_at);
        // Berita yang sama boleh sampai berkali-kali.
        $this->hantar($l, $this->berita('bil1', 2690))->assertOk();
        $this->assertSame(1, OrderEvent::where('kind', 'paidonline')->count());
        $this->assertNull(Payment::sole()->problem);
        $this->get("/pay/$o->pay_key")->assertOk()->assertSee('Bayaran diterima')->assertDontSee('Bayar sekarang');
        $this->post("/pay/$o->pay_key")->assertSessionHasErrors('pay');
        // Cara bayar diambil kemudian.
        PayDesk::sync();
        $this->assertSame('fpx', Payment::sole()->method);
        $this->actingAs($s->sales)->get("/orders/$o->id")->assertOk()->assertSee('Perbankan online')->assertSee('bil1');
    }

    public function test_berita_palsu_ditolak(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s);
        $this->billplz($s);
        $o = $this->ada($s);
        $this->bayar($o);
        $this->hantar($l, ['x_signature' => str_repeat('a', 64)] + $this->berita('bil1', 2690))->assertUnauthorized();
        $this->hantar($l, ['amount' => '1'] + $this->berita('bil1', 2690))->assertUnauthorized();
        $this->hantar($l, ['id' => 'bil1', 'paid' => 'true'])->assertUnauthorized();
        $this->hantar($l, [])->assertUnauthorized();
        $this->post('/webhooks/payments/'.Str::random(40))->assertNotFound();
        $this->assertNull($o->fresh()->paid_at);
        // Alamat balik yang direka pun tak mengesahkan apa-apa.
        $this->get("/pay/$o->pay_key/".Payment::sole()->id.'?billplz[id]=bil1&billplz[paid]=true&billplz[paid_at]=x&billplz[x_signature]=abc')->assertRedirect();
        $this->assertNull($o->fresh()->paid_at);
        // Berita sah untuk bil lain tak boleh dipakai untuk bil ni.
        $this->hantar($l, $this->berita('bil99', 2690))->assertOk();
        $this->assertNull($o->fresh()->paid_at);
    }

    public function test_kunci_tandatangan_silap_masih_disahkan_dengan_bertanya_billplz(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s, ['sign' => 'kunci-silap']);
        $this->billplz($s);
        $o = $this->ada($s);
        $this->bayar($o);
        $s->bil['bil1'] = ['paid' => true, 'state' => 'paid'] + $s->bil['bil1'];
        $this->hantar($l, $this->berita('bil1', 2690))->assertOk();
        $this->assertNotNull($o->fresh()->paid_at);
        $this->assertNotNull($l->fresh()->sign_bad_at);
        $this->actingAs($s->admin)->get('/settings/payments')->assertOk()->assertSee('tak sepadan dengan X Signature key');
    }

    public function test_pembeli_balik_dengan_bukti_atau_tanpa_bukti(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $this->billplz($s);
        $o = $this->ada($s);
        $p = $this->bayar($o);
        $balik = function (array $d) use ($o, $p) {
            $d['x_signature'] = hash_hmac('sha256', Billplz::source($d, 'billplz'), self::KUNCI);

            return $this->get("/pay/$o->pay_key/$p->id?".http_build_query(['billplz' => $d]));
        };
        $balik(['id' => 'bil1', 'paid' => 'false', 'paid_at' => ''])->assertSessionHasErrors('pay');
        // Bank belum menjawab: halaman tanya semula sendiri, dan berhenti selepas beberapa kali.
        $this->get("/pay/$o->pay_key/$p->id")->assertRedirect("/pay/$o->pay_key");
        $this->get("/pay/$o->pay_key")->assertHeader('Refresh', "4; url=https://kedai.test/pay/$o->pay_key/$p->id")->assertSee('Menyemak bayaran anda');
        for ($i = 0; $i < 7; $i++) {
            $this->get("/pay/$o->pay_key/$p->id");
            $r = $this->get("/pay/$o->pay_key");
        }
        $r->assertHeaderMissing('Refresh')->assertSee('Bayar sekarang')->assertSee('belum terima berita');
        $balik(['id' => 'bil1', 'paid' => 'true', 'paid_at' => now()->format('Y-m-d H:i:s O')])->assertSessionHas('ok');
        $this->assertNotNull($o->fresh()->paid_at);
    }

    public function test_dibayar_lewat_dua_kali_atau_jumlah_lain_diserahkan_kepada_kedai(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s);
        $this->billplz($s);
        $a = $this->ada($s);
        $this->bayar($a);
        OrderDesk::cancel($a, $s->admin, null);
        $this->hantar($l, $this->berita('bil1', 2690))->assertOk();
        $this->assertSame(['cancelled', null], [$a->fresh()->status, $a->fresh()->paid_at]);

        $b = $this->ada($s);
        $this->bayar($b);
        OrderDesk::confirmPaid($b, $s->admin);
        $this->hantar($l, $this->berita('bil2', 2690))->assertOk();

        $c = $this->ada($s);
        $this->bayar($c);
        $c->update(['total' => 5000]);
        $this->hantar($l, $this->berita('bil3', 2690))->assertOk();
        $this->assertNull($c->fresh()->paid_at);

        $this->assertSame(['late', 'twice', 'amount'], Payment::orderBy('id')->pluck('problem')->all());
        $this->travel(2)->days();
        PayDesk::sync();
        $this->assertSame('new', $c->fresh()->status);
        $this->travelBack();
        $this->actingAs($s->sales)->get('/payments?tab=stuck')->assertOk()->assertSee('Dibayar dua kali')->assertSee('Dibayar selepas order dibatalkan')->assertSee('Jumlahnya tak sama');
        $p = Payment::orderBy('id')->first();
        $this->post("/payments/$p->id/settle")->assertSessionHasNoErrors();
        $this->assertSame([true, $s->sales->id], [$p->fresh()->solved_at !== null, $p->fresh()->solved_by]);
        $this->assertSame(2, Payment::stuck()->count());
        // Order berbayar yang dibatalkan pun perlu dipulangkan duitnya.
        $d = $this->ada($s);
        $this->bayar($d);
        $this->hantar($l, $this->berita('bil4', 2690))->assertOk();
        OrderDesk::cancel($d->fresh(), $s->admin, null);
        $this->assertSame('void', Payment::latest('id')->first()->problem);
    }

    public function test_bil_lama_ditutup_bila_order_batal_atau_jumlah_berubah(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $this->billplz($s);
        $o = $this->ada($s);
        $this->bayar($o);
        $o->update(['total' => 3000]);
        $this->bayar($o);
        $this->assertSame([2, 'deleted', 3000], [count($s->bil), $s->bil['bil1']['state'], $s->bil['bil2']['amount']]);
        $this->actingAs($s->admin)->post("/orders/$o->id/cancel", ['why' => 'x'])->assertSessionHasNoErrors();
        $this->assertSame('deleted', $s->bil['bil2']['state']);
        $this->assertSame(['closed', 'closed'], Payment::pluck('status')->all());
        $this->post("/pay/$o->pay_key")->assertSessionHasErrors('pay');
        $this->get("/pay/$o->pay_key")->assertOk()->assertSee('sudah dibatalkan');
    }

    public function test_order_tak_dibayar_dibatalkan_tapi_billplz_ditanya_dulu(): void
    {
        $s = $this->shop();
        $this->sambung($s, ['hours' => 3]);
        $this->billplz($s);
        [$a, $b, $c] = [$this->ada($s), $this->ada($s), $this->ada($s)];
        $bank = $this->order($s, 1, ['pay' => 'bank']);
        $this->bayar($a);
        $this->bayar($b);
        $s->bil['bil2'] = ['paid' => true, 'state' => 'paid'] + $s->bil['bil2'];
        $this->travel(2)->hours();
        $this->artisan('payments:sync')->assertSuccessful();
        $this->in($s->team);
        $this->assertSame(['new', true, 'new'], [$a->fresh()->status, $b->fresh()->paid_at !== null, $c->fresh()->status]);
        $this->travel(2)->hours();
        $this->artisan('payments:sync');
        $this->in($s->team);
        $this->assertSame(['cancelled', 'new', 'cancelled', 'new'], [$a->fresh()->status, $b->fresh()->status, $c->fresh()->status, $bank->fresh()->status]);
        $this->assertSame('deleted', $s->bil['bil1']['state']);
        $this->assertSame('Tak dibayar selepas 3 jam', $a->events()->where('kind', 'cancelled')->value('note'));
    }

    public function test_billplz_tak_menjawab_order_tak_dibatalkan(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s, ['hours' => 1]);
        $o = $this->ada($s);
        Payment::create(['order_id' => $o->id, 'gateway_link_id' => $l->id, 'ref' => 'bil1', 'url' => 'https://www.billplz.com/bills/bil1', 'amount' => $o->total]);
        Http::fake(fn () => throw new ConnectionException('mati'));
        $this->travel(5)->hours();
        $this->artisan('payments:sync');
        $this->in($s->team);
        $this->assertSame('new', $o->fresh()->status);
        // Pembeli pun dapat ayat yang elok, bukan ralat.
        $o->payments()->delete();
        $this->post("/pay/$o->pay_key")->assertSessionHasErrors(['pay' => 'Bayaran online tidak dapat dibuat sekarang. Cuba sebentar lagi, atau hubungi kedai.']);
        $this->assertSame(0, Payment::count());
    }

    public function test_alamat_pelik_daripada_penyedia_tak_diikut(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $o = $this->ada($s);
        Http::fake(['*' => Http::response(['id' => 'x', 'amount' => 2690, 'url' => 'https://jahat.test/bills/x'])]);
        $this->post("/pay/$o->pay_key")->assertSessionHasErrors('pay');
        $this->assertSame(0, Payment::count());
    }

    public function test_mod_ujian_hanya_untuk_staf_kedai_tu(): void
    {
        $s = $this->shop();
        $b = $this->shop('B');
        $this->sambung($s, ['test' => true]);
        $this->billplz($s);
        $f = Shopfront::create(['slug' => 'kedai-a', 'open' => true, 'online' => true, 'cod' => true, 'pickup' => true]);
        $o = $this->ada($s);
        $this->get("/pay/$o->pay_key")->assertOk()->assertDontSee('Bayar sekarang');
        $this->post("/pay/$o->pay_key")->assertSessionHasErrors('pay');
        $this->actingAs($b->admin)->post("/pay/$o->pay_key")->assertSessionHasErrors('pay');
        $this->in($s->team);
        $this->assertSame(['cod'], $f->pays());
        $this->actingAs($s->sales)->get("/pay/$o->pay_key")->assertSee('Bayar sekarang');
        $this->in($s->team);
        $this->assertSame(['online', 'cod'], $f->fresh()->pays());
    }

    // ---------- CHIP ----------

    public function test_chip_dari_sambung_sampai_dibayar(): void
    {
        $s = $this->shop();
        $kunci = openssl_pkey_new(['private_key_bits' => 2048]);
        $pem = openssl_pkey_get_details($kunci)['key'];
        $jawab = [];
        Http::fake(function (Request $r) use ($pem, &$jawab) {
            $u = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                ! $r->hasHeader('Authorization', 'Bearer kunci-chip') => Http::response(['code' => 'authentication_failed', 'message' => 'x'], 401),
                str_ends_with($u, '/public_key/') => Http::response(json_encode($pem)),
                str_ends_with($u, '/payment_methods/') => Http::response(['available_payment_methods' => ['fpx']]),
                $u === '/api/v1/purchases/' => Http::response($jawab = ['id' => 'aa-bb', 'status' => 'created', 'is_test' => false, 'checkout_url' => 'https://gate.chip-in.asia/p/aa-bb/', 'purchase' => ['currency' => 'MYR', 'total' => $r['purchase']['products'][0]['price']]], 201),
                default => Http::response($jawab),
            };
        });
        $this->actingAs($s->admin)->post('/settings/payments', ['kind' => 'chip', 'mode' => 'live', 'account' => 'jenama-1', 'secret' => 'silap'])->assertSessionHasErrors(['secret' => 'CHIP tak terima secret key ni.']);
        $this->post('/settings/payments', ['kind' => 'chip', 'mode' => 'live', 'account' => 'jenama-1', 'secret' => ' kunci-chip '])->assertSessionHasNoErrors();
        $this->in($s->team);
        $l = GatewayLink::sole();
        $this->assertSame([$pem, 'kunci-chip'], [$l->sign, $l->secret]);
        $this->assertStringNotContainsString('kunci-chip', $this->get('/settings/payments')->assertOk()->getContent());

        $o = $this->ada($s);
        auth()->logout();
        // CHIP perlukan email pembeli.
        $this->get("/pay/$o->pay_key")->assertSee('name="email"', false);
        $this->post("/pay/$o->pay_key")->assertSessionHasErrors('email');
        $this->post("/pay/$o->pay_key", ['email' => 'siti@contoh.test'])->assertRedirect('https://gate.chip-in.asia/p/aa-bb/');
        $this->assertSame('siti@contoh.test', $o->fresh()->email);
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['client'] === ['email' => 'siti@contoh.test', 'full_name' => 'Siti Hajar', 'phone' => '+60 123456789'] && $r['purchase']['due_strict'] === true && $r['due'] === $o->created_at->copy()->addDay()->getTimestamp());

        $badan = json_encode(['event_type' => 'purchase.paid', 'status' => 'paid', 'payment' => ['paid_on' => now()->getTimestamp(), 'amount' => 2690], 'transaction_data' => ['payment_method' => 'fpx_b2b1']] + $jawab);
        openssl_sign($badan, $tt, $kunci, OPENSSL_ALGO_SHA256);
        $kirim = fn (string $b, string $x) => $this->call('POST', "/webhooks/payments/$l->hook", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SIGNATURE' => base64_encode($x)], $b);
        $kirim(str_replace('2690', '100', $badan), $tt)->assertUnauthorized();
        $kirim($badan, 'bukan')->assertUnauthorized();
        $this->assertNull($o->fresh()->paid_at);
        $kirim($badan, $tt)->assertOk();
        $this->in($s->team);
        $this->assertNotNull($o->fresh()->paid_at);
        $this->assertSame(['paid', 'fpx', null], [Payment::sole()->status, Payment::sole()->method, Payment::sole()->problem]);
    }

    public function test_kunci_ujian_chip_yang_ditanda_sebenar_dikesan(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s, ['kind' => 'chip', 'sign' => null]);
        $o = $this->ada($s, ['email' => 'siti@contoh.test']);
        Http::fake(['*' => Http::response(['id' => 'aa', 'status' => 'created', 'is_test' => true, 'checkout_url' => 'https://gate.chip-in.asia/p/aa/', 'purchase' => ['currency' => 'MYR', 'total' => 2690]])]);
        $this->post("/pay/$o->pay_key")->assertSessionHasErrors('pay');
        $this->assertTrue($l->fresh()->test);
        $this->assertNotSame('open', Payment::sole()->status);
        $this->assertNull($o->fresh()->paid_at);
    }

    // ---------- kedai online ----------

    public function test_checkout_kedai_online_terus_ke_halaman_bayaran(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $this->billplz($s);
        $s->team->update(['settings' => ['couriers' => ['jt' => 800, 'self' => 0]]]);
        Shopfront::create(['slug' => 'kedai-a', 'open' => true, 'online' => true, 'cod' => true, 'pickup' => true]);
        $this->postJson('/s/kedai-a/cart', ['add' => [$s->p->id => 1]])->assertOk();
        $this->get('/s/kedai-a/checkout')->assertOk()->assertSee('value="online"', false);
        $isi = ['qty' => [$s->p->id => 1], 'token' => Str::random(40), 'expected' => 1890, 'courier' => 'self', 'pay' => 'online', 'name' => 'Pembeli Baru', 'phone' => '019-876 5432'];
        $this->post('/s/kedai-a/checkout', $isi)->assertRedirect('https://www.billplz.com/bills/bil1');
        $o = Order::sole();
        $u = "/s/kedai-a/orders/$o->number/".$o->slip();
        $this->get("/pay/$o->pay_key")->assertRedirect("https://kedai.test$u");
        $this->get($u)->assertOk()->assertSee('Tinggal bayaran sahaja')->assertSee('Bayar sekarang');
        $this->get("/pay/$o->pay_key/".Payment::sole()->id)->assertRedirect("https://kedai.test$u");
        $this->get($u)->assertHeader('Refresh')->assertSee('Menyemak bayaran anda');
        $this->hantar($s->l, $this->berita('bil1', 1890));
        $this->get($u)->assertOk()->assertHeaderMissing('Refresh')->assertDontSee('Bayar sekarang');
        // Penyedia bermasalah: order tetap selamat, pembeli boleh cuba lagi.
        GatewayLink::query()->update(['account' => 'kol1']);
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 503)]);
        $this->post('/s/kedai-a/checkout', ['token' => Str::random(40)] + $isi)->assertSessionHasErrors('pay');
        $this->assertSame(2, Order::count());
    }

    // ---------- staf dan akses ----------

    public function test_putus_dan_tukar_akaun(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s);
        $this->billplz($s);
        $o = $this->ada($s);
        $this->bayar($o);
        $this->actingAs($s->admin)->delete('/settings/payments')->assertSessionHasNoErrors();
        $this->in($s->team);
        $this->assertNull(GatewayLink::mine());
        // Bayaran yang sedang berjalan masih diterima.
        $this->hantar($l, $this->berita('bil1', 2690))->assertOk();
        $this->in($s->team);
        $this->assertNotNull($o->fresh()->paid_at);
        $this->travel(2)->days();
        $this->artisan('payments:sync');
        $this->assertNull(GatewayLink::withoutGlobalScope('team')->sole()->secret);
        $this->hantar($l, $this->berita('bil1', 2690))->assertNotFound();
        $this->actingAs($s->admin)->get('/payments')->assertOk()->assertSee('Siti Hajar');
        $this->get('/orders/new')->assertOk()->assertDontSee('value="online"', false);
        $this->post('/orders', $this->form(['pay' => 'online', 'qty' => [$s->p->id => 1]]))->assertSessionHasErrors('pay');
    }

    public function test_kedai_lain_dan_peranan_lain_tak_nampak(): void
    {
        $s = $this->shop();
        $b = $this->shop('B');
        $l = $this->sambung($s);
        $this->billplz($s);
        $o = $this->ada($s);
        $p = $this->bayar($o);
        $this->hantar($l, $this->berita('bil1', 2690));
        $this->actingAs($b->admin)->get('/payments')->assertOk()->assertDontSee('Siti Hajar');
        $this->post("/payments/$p->id/settle")->assertNotFound();
        $this->post("/orders/$o->id/payment")->assertNotFound();
        $this->actingAs($s->store)->get('/payments')->assertForbidden();
        $this->actingAs($s->sales)->get('/settings/payments')->assertForbidden();
        $this->get('/payments/export.csv')->assertOk();
        // Kunci bayaran order lain tak boleh membuka bil ni.
        $lain = $this->ada($s);
        $this->get("/pay/$lain->pay_key/$p->id")->assertNotFound();
        $this->get('/pay/'.str_repeat('a', 24))->assertNotFound();
    }

    public function test_mod_cubaan_dengan_bank_contoh(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->post('/settings/payments', ['kind' => 'demo'])->assertSessionHasErrors('kind');
        config(['services.payments.demo' => true]);
        $this->post('/settings/payments', ['kind' => 'demo'])->assertSessionHasNoErrors();
        $o = $this->ada($s);
        auth()->logout();
        $u = "/pay/$o->pay_key/";
        $this->post("/pay/$o->pay_key")->assertRedirect();
        $id = Payment::sole()->id;
        $this->get("$u$id/demo")->assertOk()->assertSee('Bank contoh');
        $this->post("$u$id/demo", ['how' => 'no'])->assertRedirect();
        $this->get("$u$id")->assertSessionHasErrors('pay');
        $this->post("$u$id/demo", ['how' => 'card']);
        $this->get("$u$id")->assertSessionHas('ok');
        $this->assertSame(['card', true], [Payment::sole()->method, Payment::sole()->test]);
        $this->assertNotNull($o->fresh()->paid_at);
        config(['services.payments.demo' => false]);
        $this->get("$u$id/demo")->assertNotFound();
    }

    public function test_pembeli_diberitahu_dan_automasi_terima_bayaran_online(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s);
        $this->billplz($s);
        $s->team->update(['settings' => ['messages' => ['lang' => 'ms', 'on' => ['received' => ['mail' => true], 'paid' => ['mail' => true]]]]]);
        AutoDesk::save($s->team->fresh(), 'process', ['on' => true]);
        $o = OrderDesk::create(['shipping' => 0, 'discount' => 0, 'phone' => '60123456789', 'email' => 'siti@contoh.test', 'pay' => 'online', 'notify' => true] + $this->form(), [$s->p->id => 1], $s->sales->fresh());
        $this->bayar($o);
        $this->hantar($l, $this->berita('bil1', $o->total))->assertOk();
        $this->in($s->team);
        $this->assertSame('processing', $o->fresh()->status);
        $this->assertContains('paid', Message::pluck('kind')->all());
    }

    public function test_tetapan_disimpan_dan_nilai_pelik_ditolak(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        Shopfront::create(['slug' => 'kedai-a', 'online' => true]);
        $this->actingAs($s->admin)->put('/settings/payments', ['hours' => 5])->assertSessionHasErrors('hours');
        $this->put('/settings/payments', ['hours' => 0])->assertSessionHasNoErrors();
        $this->assertSame([0, false], [GatewayLink::sole()->hours, Shopfront::sole()->online]);
        $this->travel(30)->days();
        $o = $this->ada($s);
        $this->travel(30)->days();
        $this->artisan('payments:sync');
        $this->in($s->team);
        $this->assertSame('new', $o->fresh()->status);
        // Billplz hanya terima alamat https.
        URL::forceRootUrl('http://localhost:8000');
        URL::forceScheme('http');
        $this->post('/settings/payments', ['kind' => 'billplz', 'mode' => 'live', 'account' => 'kol', 'secret' => 'a', 'sign' => 'b'])->assertSessionHasErrors('secret');
        $this->assertSame(1, Team::count());
    }

    public function test_order_bank_tak_dibatalkan_kalau_dibayar_melalui_pautan(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $this->billplz($s);
        AutoDesk::save($s->team, 'cancel', ['on' => true, 'days' => 3]);
        $o = $this->order($s, 1, ['pay' => 'bank']);
        PayDesk::url($o);
        $this->bayar($o);
        // Dah dibayar di Billplz, tapi beritanya tak sampai.
        $s->bil['bil1'] = ['paid' => true, 'state' => 'paid', 'paid_amount' => 2690] + $s->bil['bil1'];
        Order::whereKey($o->id)->update(['created_at' => now()->subDays(4)]);
        $this->assertSame(0, AutoDesk::expire($s->team->fresh()));
        $this->assertNotSame('cancelled', $o->fresh()->status);
        $this->assertNotNull($o->fresh()->paid_at);

        // Duit masuk tapi jumlahnya lain: orang yang putuskan.
        $b = $this->order($s, 1, ['pay' => 'bank']);
        Order::whereKey($b->id)->update(['created_at' => now()->subDays(4)]);
        $this->assertSame(1, AutoDesk::unpaid(3)->count());
        Payment::create(['order_id' => $b->id, 'gateway_link_id' => Payment::first()->gateway_link_id, 'amount' => 100, 'status' => 'paid', 'problem' => 'amount', 'paid_at' => now()]);
        $this->assertSame(0, AutoDesk::unpaid(3)->count());
    }
}
