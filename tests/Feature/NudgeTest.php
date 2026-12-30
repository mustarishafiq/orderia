<?php

namespace Tests\Feature;

use App\Mail\AlertMail;
use App\Models\MarketShop;
use App\Models\Platform;
use App\Models\PushDevice;
use App\Models\User;
use App\Support\Nudge;
use App\Support\OrderDesk;
use App\Support\Push\WebPush;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NudgeTest extends TestCase
{
    /** Contoh rasmi dalam RFC 8291, Lampiran A. */
    private const UA = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';

    private const AUTH = 'BTBZMqHH6r4Tts7J_aSIgg';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(10, 0));
        Http::preventStrayRequests();
        Mail::fake();
    }

    private function hidup(User $u, string $end = 'https://fcm.googleapis.com/fcm/send/abc')
    {
        return $this->actingAs($u->fresh())->postJson('/alerts/devices', ['endpoint' => $end, 'keys' => ['p256dh' => self::UA, 'auth' => self::AUTH]]);
    }

    public function test_isi_disulitkan_sama_seperti_contoh_rfc(): void
    {
        $pair = ['public' => 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8', 'private' => 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'];
        $out = WebPush::seal('When I grow up, I want to be a watermelon', WebPush::bin(self::UA), WebPush::bin(self::AUTH), $pair, WebPush::bin('DGv6ra1nlYgDCS1FRnbzlw'));
        $this->assertSame('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', WebPush::text($out));
    }

    public function test_tandatangan_pelayan_boleh_disahkan(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $h = WebPush::vapid('https://web.push.apple.com/abc');
            $this->assertMatchesRegularExpression('/^vapid t=[\w-]+\.[\w-]+\.[\w-]{86}, k=[\w-]{87}$/', $h);
        }
        preg_match('/t=(([\w-]+)\.([\w-]+))\.([\w-]+), k=([\w-]+)/', $h, $m);
        $this->assertSame('https://web.push.apple.com', json_decode(WebPush::bin($m[3]), true)['aud']);
        $int = function (string $b) {
            $b = ltrim($b, "\0");
            $b = ord($b[0]) > 127 ? "\0$b" : $b;

            return "\x02".chr(strlen($b)).$b;
        };
        [$r, $s] = str_split(WebPush::bin($m[4]), 32);
        $der = $int($r).$int($s);
        $pem = "-----BEGIN PUBLIC KEY-----\n".base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').WebPush::bin($m[5]))."\n-----END PUBLIC KEY-----";
        $this->assertSame(1, openssl_verify($m[1], "\x30".chr(strlen($der)).$der, $pem, OPENSSL_ALGO_SHA256));
        // Kunci kekal sama dan disimpan bersulit.
        $this->assertSame($m[5], WebPush::keys()['public']);
        $this->assertStringNotContainsString($m[5], Platform::toBase()->value('push_keys'));
    }

    public function test_hanya_pelayan_push_yang_dikenali_diterima(): void
    {
        $s = $this->shop();
        foreach (['http://fcm.googleapis.com/x', 'https://localhost/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.jahat.test/x', 'https://fcm.googleapis.com:8080/x', 'https://a@fcm.googleapis.com/x', 'https://jahatpush.apple.com/x', 'ftp://web.push.apple.com/x'] as $u) {
            $this->hidup($s->admin, $u)->assertUnprocessable();
        }
        $this->postJson('/alerts/devices', ['endpoint' => 'https://web.push.apple.com/x', 'keys' => ['p256dh' => WebPush::text("\x04".str_repeat('a', 64)), 'auth' => self::AUTH]])->assertUnprocessable();
        $this->hidup($s->admin, 'https://wns2-pn1p.notify.windows.com/w/?token=x')->assertOk();
        $this->hidup($s->admin)->assertOk();
        $this->assertSame(2, $s->admin->devices()->count());
        // Browser sama yang dihidupkan oleh orang lain bertukar milik.
        $this->hidup($s->store)->assertOk();
        $this->assertSame([1, 1], [$s->admin->devices()->count(), $s->store->devices()->count()]);
    }

    public function test_amaran_segera_dihantar_sekali_dan_tak_berulang(): void
    {
        $s = $this->shop();
        $m = MarketShop::create(['market' => 'shopee', 'name' => 'Kedai Shopee', 'ext' => '1', 'claim' => 'shopee:1', 'broken_at' => now()->subDay()]);
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
        $this->hidup($s->admin)->assertOk();
        $this->put('/alerts/send', ['way' => 'mail', 'on' => ['urgent']])->assertRedirect();
        // Yang dah terputus sebelum ini tak dihantar.
        $this->assertSame(0, Nudge::run());
        $m->update(['broken_at' => now()]);
        $this->assertSame(2, Nudge::run());
        $this->assertSame(0, Nudge::run());
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->hasHeader('Content-Encoding', 'aes128gcm') && $r->hasHeader('Urgency', 'high') && strlen($r->body()) > 100);
        Mail::assertSent(AlertMail::class, function ($x) use ($s) {
            $x->assertSeeInHtml('Kedai Shopee dah terputus')->assertSeeInText('/alerts/settings');

            return $x->hasTo($s->admin->email) && $x->envelope()->subject === 'Kedai Shopee dah terputus, Kedai A';
        });

        // Stok yang naik turun: sekali sahaja dalam tiga jam.
        $this->in($s->team);
        $jual = function (int $n) use ($s) {
            $this->in($s->team);
            OrderDesk::adjust($s->p->fresh(), $n, false, $s->admin);

            return Nudge::run();
        };
        $this->assertSame(2, $jual(-10));
        $this->assertSame(0, $jual(5));
        $this->assertSame(0, $jual(-5));
        $this->travel(181)->minutes();
        $this->assertSame(2, Nudge::run());
        $this->travel(181)->minutes();
        $this->assertSame(0, Nudge::run());
    }

    public function test_yang_dah_dilihat_dalam_loceng_tak_dihantar(): void
    {
        $s = $this->shop();
        $this->hidup($s->admin);
        Nudge::run();
        $this->in($s->team);
        OrderDesk::adjust($s->p, -10, false, $s->admin);
        $h = $this->actingAs($s->admin->fresh())->getJson('/alerts')->json('html');
        preg_match('/data-tanda="([^"]+)"/', $h, $m);
        $this->postJson('/alerts/seen', ['seen' => json_decode(html_entity_decode($m[1]), true)]);
        $this->assertSame(0, Nudge::run());
        Http::assertNothingSent();
    }

    public function test_order_baru_dikumpul_setiap_30_minit(): void
    {
        $s = $this->shop('A', 100);
        Http::fake(['*' => Http::response('', 201)]);
        $this->hidup($s->sales);
        $masuk = function (int $n) use ($s) {
            for ($i = 0; $i < $n; $i++) {
                $this->order($s)->forceFill(['channel' => 'website', 'from_shop' => true])->save();
            }
        };
        $masuk(2);
        Nudge::run();
        $masuk(3);
        $this->assertSame(1, Nudge::run());
        $this->assertSame(3, $s->sales->fresh()->told['in.shop'][0]);
        $masuk(4);
        $this->assertSame(0, Nudge::run());
        $this->travel(31)->minutes();
        $masuk(1);
        $this->assertSame(1, Nudge::run());
        $this->assertSame(5, $s->sales->fresh()->told['in.shop'][0]);
        $this->travel(31)->minutes();
        $this->assertSame(0, Nudge::run());
    }

    public function test_waktu_senyap_dan_ringkasan_pagi(): void
    {
        $s = $this->shop('A', 5);
        Http::fake(['*' => Http::response('', 201)]);
        $this->hidup($s->admin);
        $this->put('/alerts/send', ['way' => 'mail', 'on' => ['daily']]);
        Nudge::run();
        $this->order($s, 2, ['address' => null]);
        $this->travelTo(now()->setTime(23, 30));
        $this->in($s->team);
        OrderDesk::adjust($s->p, -3, false, $s->admin);
        $this->assertSame(0, Nudge::run());
        $this->travelTo(now()->addDay()->setTime(8, 0));
        $this->assertSame(2, Nudge::run(true));
        $this->assertSame(0, Nudge::run(true));
        Mail::assertSent(AlertMail::class, function ($x) {
            $x->assertSeeInHtml('Selamat pagi, Admin A')->assertSeeInHtml('1 order alamat tak lengkap')->assertSeeInHtml('Order semalam');

            return str_starts_with($x->envelope()->subject, 'Semalam: 1 order, RM');
        });
        // Dah disebut dalam ringkasan, jadi tak diulang sebagai amaran.
        $this->assertSame(0, Nudge::run());
    }

    public function test_peranti_mati_dibuang_dan_log_keluar_menghentikan_notis(): void
    {
        $s = $this->shop();
        $this->hidup($s->admin);
        Http::fake(['*' => Http::sequence()->push('', 503)->push('', 201)->push('', 410)]);
        $this->post('/alerts/test', ['way' => 'push'])->assertSessionHasErrors('push');
        $this->assertNotNull(PushDevice::sole()->failed_at);
        $this->post('/alerts/test', ['way' => 'push'])->assertSessionHas('ok');
        $this->assertNull(PushDevice::sole()->failed_at);
        $this->post('/alerts/test', ['way' => 'push'])->assertSessionHasErrors('push');
        $this->assertSame(0, PushDevice::count());

        $id = $this->hidup($s->admin)->assertCookie(PushDevice::COOKIE)->json('id');
        $this->hidup($s->admin, 'https://web.push.apple.com/lain');
        $this->actingAs($s->store)->delete("/alerts/devices/$id");
        $this->assertSame(2, PushDevice::count());
        $this->actingAs($s->admin)->withCookie(PushDevice::COOKIE, (string) $id)->post('/logout')->assertCookieExpired(PushDevice::COOKIE);
        $this->assertSame(['https://web.push.apple.com/lain'], PushDevice::all()->pluck('endpoint')->all());
    }

    public function test_akaun_ditutup_dan_kedai_terkunci_tak_dihantar(): void
    {
        $s = $this->shop();
        $this->hidup($s->admin);
        $this->hidup($s->store, 'https://web.push.apple.com/stor');
        Nudge::run();
        $this->in($s->team);
        OrderDesk::adjust($s->p, -10, false, $s->admin);
        $s->store->update(['active' => false]);
        Platform::mine()->update(['on' => true]);
        $s->team->update(['sub' => 'plan', 'trial_ends_at' => now()->subDays(60)]);
        $this->assertSame(0, Nudge::run());
        Http::assertNothingSent();
    }

    public function test_pilihan_hanya_untuk_yang_dibenarkan(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->get('/alerts/settings')->assertOk()->assertSee('Hidupkan di peranti ni');
        $this->put('/alerts/send', ['way' => 'mail', 'on' => ['new']])->assertSessionHasErrors();
        $this->put('/alerts/send', ['way' => 'quiet'])->assertSessionHasNoErrors();
        $this->put('/alerts/send', ['way' => 'mail', 'on' => ['daily']]);
        $this->assertSame(['push' => ['urgent', 'new', 'daily'], 'mail' => ['daily'], 'quiet' => false], collect(Nudge::prefs($s->admin->fresh()))->only(['push', 'mail', 'quiet'])->sortKeysUsing(fn ($a, $b) => array_search($a, ['push', 'mail', 'quiet']) <=> array_search($b, ['push', 'mail', 'quiet']))->all());
        $this->post('/alerts/test', ['way' => 'mail'])->assertSessionHas('ok');
        Mail::assertSent(AlertMail::class, 1);
    }
}
