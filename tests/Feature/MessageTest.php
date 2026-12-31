<?php

namespace Tests\Feature;

use App\Mail\OrderMail;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Order;
use App\Models\WhatsAppLink;
use App\Support\BuyerDesk;
use App\Support\Message\BuyerText;
use App\Support\OrderDesk;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MessageTest extends TestCase
{
    private const SECRET = '0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** Kedai dengan WhatsApp disambung dan semua berita dihidupkan. */
    private function ready(string $n = 'A', array $ch = ['wa', 'mail'], array $link = []): object
    {
        $s = $this->shop($n, 100);
        $s->team->update(['settings' => ['messages' => ['lang' => 'ms', 'reply' => 'kedai@contoh.test', 'on' => array_fill_keys(BuyerText::KINDS, array_fill_keys($ch, true))]]]);
        $s->wa = WhatsAppLink::create($link + ['phone_id' => '11111', 'account_id' => '22222', 'token' => 'TOKEN', 'secret' => self::SECRET, 'hook' => strtolower("hook$n"), 'verify' => 'semak', 'templates' => array_fill_keys(array_map(fn ($k) => "$k.ms", BuyerText::KINDS), 'APPROVED')]);

        return $s;
    }

    private function meta(int $code = 0, int $http = 400): void
    {
        $n = 0;
        Http::fake(function ($r) use ($code, $http, &$n) {
            return $code ? Http::response(['error' => ['code' => $code, 'message' => 'x']], $http) : Http::response(['messages' => [['id' => 'wamid.'.++$n]]]);
        });
    }

    private function hook(object $s, array $value, ?string $secret = null)
    {
        $body = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '11111']] + $value]]]]]);

        return $this->call('POST', "/webhooks/whatsapp/{$s->wa->hook}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret ?? self::SECRET)], $body);
    }

    public function test_tiada_mesej_selagi_admin_tak_hidupkan(): void
    {
        $s = $this->shop();
        $this->order($s, 1, ['email' => 'siti@contoh.test']);
        $this->assertSame(0, Message::count());
    }

    public function test_order_baru_dihantar_ke_whatsapp_dan_email_sekali_sahaja(): void
    {
        Mail::fake();
        $this->meta();
        $s = $this->ready();
        $o = $this->order($s, 2, ['email' => 'siti@contoh.test']);
        BuyerDesk::tell([$o->id], 'received');
        $this->assertSame(2, Message::count());
        $this->assertSame(2, BuyerDesk::flush());
        BuyerDesk::flush();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['to'] === '60123456789' && $r['template']['name'] === 'orderia_received_v1' && $r['template']['language']['code'] === 'ms'
            && array_column($r['template']['components'][0]['parameters'], 'text') === ['Siti Hajar', 'Kedai A', "#$o->number", '2 x Sambal A 240 g', 'RM45.80', 'Bayar RM45.80 kepada courier'] && $r->hasHeader('Authorization', 'Bearer TOKEN'));
        Mail::assertSent(OrderMail::class, function ($m) use ($o) {
            $m->assertHasSubject("Order #$o->number diterima, Kedai A");
            $m->assertSeeInHtml('RM45.80');
            $m->assertSeeInText('2 x Sambal A 240 g');

            return $m->hasTo('siti@contoh.test') && $m->hasReplyTo('kedai@contoh.test') && $m->envelope()->from->name === 'Kedai A';
        });
        $this->assertSame(['sent'], Message::distinct()->pluck('status')->all());
    }

    public function test_order_tanpa_email_atau_dimatikan(): void
    {
        $s = $this->ready();
        $this->order($s);
        $this->assertSame(['wa'], Message::pluck('channel')->all());
        $this->order($s, 1, ['notify' => false, 'email' => 'a@contoh.test']);
        $this->assertSame(1, Message::count());
    }

    public function test_berita_ikut_perjalanan_order(): void
    {
        $s = $this->ready('A', ['wa']);
        $o = $this->order($s, 1, ['pay' => 'bank']);
        $kinds = fn () => Message::where('order_id', $o->id)->orderBy('id')->pluck('kind')->all();
        OrderDesk::confirmPaid($o, $s->sales);
        foreach (['new', 'processing', 'ready'] as $f) {
            OrderDesk::advance([$o->id], $f, $s->store);
        }
        // Belum ada tracking, jadi tunggu.
        $this->assertSame(['received', 'paid'], $kinds());
        $this->actingAs($s->store)->put("/orders/$o->id/tracking", ['tracking' => 'JT123'])->assertSessionHasNoErrors();
        $this->in($s->team);
        OrderDesk::advance([$o->id], 'shipped', null);
        $this->assertSame(['received', 'paid', 'shipped', 'delivered'], $kinds());
        $this->assertSame('JT123', Message::where('kind', 'shipped')->first()->data['v']['tracking']);
    }

    public function test_ambil_sendiri_dan_batal(): void
    {
        $s = $this->ready('A', ['wa']);
        $o = $this->order($s, 1, ['courier' => 'self', 'shipping' => 0]);
        foreach (['new', 'processing', 'ready', 'shipped'] as $f) {
            OrderDesk::advance([$o->id], $f, $s->store);
        }
        $this->assertSame(['received', 'pickup'], Message::orderBy('id')->pluck('kind')->all());
        $b = $this->order($s);
        OrderDesk::cancel($b, $s->sales);
        $this->assertSame(['received', 'cancelled'], Message::where('order_id', $b->id)->orderBy('id')->pluck('kind')->all());
    }

    public function test_order_lama_dan_order_marketplace_tak_diganggu(): void
    {
        $s = $this->ready('A', ['wa']);
        $o = $this->order($s);
        Message::query()->delete();
        $o->update(['status' => 'shipped', 'shipped_at' => now()->subDays(5)]);
        OrderDesk::edit($o, ['tracking' => 'LAMA'], $s->sales);
        $m = $this->order($s);
        Message::query()->delete();
        $m->update(['ext' => 'SP1', 'channel' => 'shopee']);
        BuyerDesk::tell([$o->id, $m->id], 'shipped');
        BuyerDesk::tell([$m->id], 'received');
        $this->assertSame(0, Message::count());
    }

    public function test_serah_beratus_order_sekali_gus(): void
    {
        $s = $this->ready('A', ['wa']);
        $ids = collect(range(1, 60))->map(fn () => $this->order($s)->id);
        Order::whereIn('id', $ids)->update(['status' => 'ready', 'tracking' => 'T1']);
        DB::enableQueryLog();
        $this->assertSame(60, OrderDesk::advance($ids, 'ready', $s->store));
        $this->assertLessThan(30, count(DB::getQueryLog()));
        $this->assertSame(60, Message::where('kind', 'shipped')->count());
        $this->meta();
        $this->assertSame(120, BuyerDesk::flush());
    }

    public function test_gangguan_dicuba_lagi_dan_penolakan_tetap_tidak(): void
    {
        $s = $this->ready('A', ['wa']);
        $this->order($s);
        $this->meta(131000, 500);
        BuyerDesk::flush();
        $m = Message::first();
        $this->assertSame('queued', $m->status);
        $this->assertTrue($m->next_at->isFuture());
        BuyerDesk::flush();
        Http::assertSentCount(1);
        foreach ([2, 6, 31, 121] as $min) {
            $this->travel($min)->minutes();
            BuyerDesk::flush();
        }
        $this->assertSame('failed', $m->refresh()->status);
        Http::assertSentCount(5);
    }

    public function test_nombor_tanpa_whatsapp_terus_gagal_dan_boleh_dihantar_semula(): void
    {
        $s = $this->ready('A', ['wa']);
        $o = $this->order($s);
        $this->meta(131026);
        BuyerDesk::flush();
        $m = Message::first();
        $this->assertSame('failed', $m->status);
        $this->actingAs($s->sales)->get("/orders/$o->id")->assertSee('Hantar semula')->assertSee('131026');
        $this->get('/messages?show=failed')->assertSee("#$o->number");
        // Nombor dibetulkan dalam order, jadi mesej pergi ke nombor baru.
        $o->update(['phone' => '60111111111']);
        $this->post("/messages/$m->id/again")->assertSessionHasNoErrors();
        $this->assertSame('60111111111', $m->refresh()->to);
        $this->actingAs($s->store)->post("/messages/$m->id/again")->assertForbidden();
    }

    public function test_sambungan_terputus_tak_dihantar_dua_kali(): void
    {
        $s = $this->ready('A', ['wa']);
        $this->order($s);
        Http::fake(fn () => Http::failedConnection('cURL error 28: Operation timed out'));
        BuyerDesk::flush();
        $this->assertSame('failed', Message::first()->status);
        Message::query()->update(['status' => 'sending', 'updated_at' => now()->subMinutes(11)]);
        BuyerDesk::flush();
        $this->assertSame('failed', Message::first()->status);
    }

    public function test_token_ditolak_simpan_mesej_sehingga_disambung_semula(): void
    {
        $s = $this->ready('A', ['wa']);
        $this->order($s);
        $this->order($s);
        $this->meta(190, 401);
        BuyerDesk::flush();
        $this->assertFalse($s->wa->refresh()->works());
        $this->assertSame(2, Message::where('status', 'queued')->count());
        BuyerDesk::flush();
        Http::assertSentCount(2);
        $this->travel(25)->hours();
        BuyerDesk::flush();
        $this->assertSame(2, Message::where('status', 'failed')->count());
    }

    public function test_templat_belum_lulus_tak_masuk_giliran(): void
    {
        $s = $this->ready('A', ['wa'], ['templates' => ['received.ms' => 'PENDING', 'received.en' => 'APPROVED']]);
        $this->order($s);
        $this->assertSame(0, Message::count());
    }

    public function test_webhook_status_ikut_susunan(): void
    {
        $s = $this->ready('A', ['wa']);
        $this->order($s);
        $this->meta();
        BuyerDesk::flush();
        $m = Message::first();
        $this->hook($s, ['statuses' => [['id' => $m->external_id, 'status' => 'read']]])->assertOk();
        $this->hook($s, ['statuses' => [['id' => $m->external_id, 'status' => 'delivered']]])->assertOk();
        $this->assertSame('read', $m->refresh()->status);
        $this->hook($s, ['statuses' => [['id' => $m->external_id, 'status' => 'failed']]], 'salah')->assertUnauthorized();
        $m->update(['status' => 'sending', 'external_id' => null]);
        $this->hook($s, ['statuses' => [['id' => 'wamid.x', 'status' => 'failed', 'biz_opaque_callback_data' => "or-$m->id", 'errors' => [['code' => 131026]]]]])->assertOk();
        $this->assertSame('failed', $m->refresh()->status);
    }

    public function test_pembeli_balas_berhenti_dan_mula(): void
    {
        $s = $this->ready('A', ['wa']);
        $this->order($s);
        $lain = $this->ready('B', ['wa'], ['phone_id' => '99999']);
        $this->order($lain);
        $this->in($s->team);
        $this->hook($s, ['messages' => [['from' => '60123456789', 'id' => uniqid('wamid.'), 'type' => 'text', 'text' => ['body' => ' Berhenti. ']]]])->assertOk();
        $this->in($s->team);
        $this->assertNotNull(Customer::first()->wa_stopped_at);
        // Mesej yang sedang menunggu pun tak jadi dihantar.
        Http::fake();
        BuyerDesk::flush(50, $s->team->id);
        Http::assertNothingSent();
        $this->order($s);
        $this->assertSame(1, Message::count());
        $this->in($lain->team);
        $this->assertNull(Customer::first()->wa_stopped_at);
        $this->hook($s, ['messages' => [['from' => '60123456789', 'id' => uniqid('wamid.'), 'type' => 'text', 'text' => ['body' => 'MULA']]]])->assertOk();
        $this->in($s->team);
        $this->assertNull(Customer::first()->wa_stopped_at);
    }

    public function test_meta_semak_alamat_webhook(): void
    {
        $s = $this->ready();
        $q = '?hub_mode=subscribe&hub_challenge=4455&hub_verify_token=';
        $this->get("/webhooks/whatsapp/hooka{$q}salah")->assertForbidden();
        $this->get("/webhooks/whatsapp/tiada{$q}semak")->assertNotFound();
        $this->get("/webhooks/whatsapp/hooka{$q}semak")->assertOk()->assertContent('4455');
        $this->assertNotNull($s->wa->refresh()->hook_at);
    }

    public function test_admin_sambung_whatsapp_dan_hantar_templat(): void
    {
        config(['services.whatsapp.demo' => false]);
        $s = $this->shop();
        $made = [];
        Http::fake(function ($r) use (&$made) {
            if (str_ends_with($r->url(), '/subscribed_apps')) {
                return Http::response(['success' => true]);
            }
            if (str_contains($r->url(), 'message_templates')) {
                if ($r->method() === 'POST') {
                    $made[] = $r->data();

                    return Http::response(['id' => '1', 'status' => 'PENDING']);
                }

                return Http::response(['data' => [['name' => 'orderia_shipped_v1', 'language' => 'ms', 'status' => 'APPROVED']]]);
            }

            return Http::response(['display_phone_number' => '+60 12-345 6789', 'verified_name' => 'Kedai A']);
        });
        $d = ['phone_id' => '11111', 'account_id' => '22222', 'token' => 'EAATOKEN', 'secret' => self::SECRET];
        $this->actingAs($s->sales)->post('/settings/messages/whatsapp', $d)->assertForbidden();
        $this->actingAs($s->admin)->post('/settings/messages/whatsapp', $d)->assertSessionHasNoErrors();
        $this->in($s->team);
        $l = WhatsAppLink::first();
        $this->assertCount(count(BuyerText::ALL) - 1, $made);
        foreach ($made as $t) {
            // Bilangan contoh mesti sama dengan bilangan medan, dan teks tak boleh bermula atau tamat dengan medan.
            $body = $t['components'][0];
            $this->assertSame(preg_match_all('/\{\{\d+\}\}/', $body['text']), count($body['example']['body_text'][0]));
            $this->assertDoesNotMatchRegularExpression('/^\{\{|\}\}$/', $body['text']);
        }
        $this->assertTrue($l->approved('shipped', 'ms'));
        $this->assertStringNotContainsString('EAATOKEN', DB::table('whatsapp_links')->value('token'));
        $this->get('/settings/messages')->assertOk()->assertDontSee('EAATOKEN')->assertDontSee(self::SECRET)->assertSee('Menunggu Meta')->assertSee($l->hook);
        // Tekan sekali lagi: yang dah ada di Meta tak dihantar semula, tapi yang tiada di sana dihantar.
        $this->put('/settings/messages', ['lang' => 'en', 'on' => ['shipped' => ['wa' => 1]]])->assertSessionHasNoErrors();
        $this->assertTrue($s->team->refresh()->settings['messages']['on']['shipped']['wa']);
        $this->assertSame([], BuyerDesk::plan($s->team));
    }

    public function test_token_salah_tak_disimpan(): void
    {
        config(['services.whatsapp.demo' => false]);
        $s = $this->shop();
        $this->meta(190, 401);
        $this->actingAs($s->admin)->from('/settings/messages')->post('/settings/messages/whatsapp', ['phone_id' => '11111', 'account_id' => '22222', 'token' => 'X', 'secret' => self::SECRET])->assertSessionHasErrors('wa');
        $this->in($s->team);
        $this->assertSame(0, WhatsAppLink::count());
    }

    public function test_mod_cuba_tak_hantar_apa_apa(): void
    {
        config(['services.whatsapp.demo' => true]);
        Http::fake();
        $s = $this->shop();
        $this->actingAs($s->admin)->post('/settings/messages/whatsapp')->assertSessionHasNoErrors();
        $this->put('/settings/messages', ['lang' => 'ms', 'on' => ['received' => ['wa' => 1]]]);
        $this->order($s);
        $this->assertSame(1, BuyerDesk::flush());
        Http::assertNothingSent();
        $this->assertTrue(Message::first()->demo);
        $this->post('/settings/messages/test', ['channel' => 'wa', 'kind' => 'shipped', 'to' => '012-999 8888'])->assertRedirect('/messages');
        $this->in($s->team);
        $this->assertDatabaseHas('messages', ['to' => '60129998888', 'order_id' => null]);
        // Mesej contoh yang menunggu tak boleh terlepas bila nombor sebenar disambung.
        $this->delete('/settings/messages/whatsapp')->assertSessionHasNoErrors();
        $this->in($s->team);
        $this->assertSame(0, WhatsAppLink::count());
        $this->assertSame(0, Message::where('status', 'queued')->count());
    }

    public function test_kedai_lain_tak_nampak_mesej(): void
    {
        $a = $this->ready('A', ['wa']);
        $this->order($a);
        $id = Message::value('id');
        $b = $this->ready('B', ['wa'], ['phone_id' => '99999']);
        $this->actingAs($b->sales)->get('/messages')->assertDontSee('60 12');
        $this->post("/messages/$id/again")->assertNotFound();
        $this->actingAs($b->store)->get('/messages')->assertForbidden();
        $this->actingAs($b->sales)->get('/settings/messages')->assertForbidden();
    }

    public function test_borang_order_simpan_email_dan_kenal_pelanggan(): void
    {
        $s = $this->ready();
        $this->actingAs($s->sales)->get('/orders/new')->assertSee('name="notify"', false);
        $this->post('/orders', $this->form(['email' => 'salah', 'qty' => [$s->p->id => 1]]))->assertSessionHasErrors('email');
        $this->post('/orders', $this->form(['email' => 'siti@contoh.test', 'notify' => '0', 'qty' => [$s->p->id => 1]]))->assertSessionHasNoErrors();
        $this->getJson('/customers/find?phone=0123456789')->assertJson(['email' => 'siti@contoh.test']);
        $this->in($s->team);
        $this->assertFalse(Order::first()->notify);
        $this->assertSame(0, Message::count());
        // Order kemudian tanpa email tak memadam email pelanggan.
        $this->order($s);
        $this->assertSame('siti@contoh.test', Customer::first()->email);
    }

    public function test_page_order_dengan_beberapa_mesej_tunjuk_sebab_gagal(): void
    {
        $s = $this->ready();
        $o = $this->order($s, 1, ['email' => 'siti@contoh.test']);
        $this->assertSame(2, $o->messages()->count());
        Message::where('channel', 'wa')->update(['status' => 'failed', 'error' => 'Nombor tak guna WhatsApp']);
        $this->actingAs($s->sales)->get(route('orders.show', $o))->assertOk()->assertSee('Nombor tak guna WhatsApp')->assertSee('id="p-sebab"', false);
        $this->get('/messages')->assertOk()->assertSee('Nombor tak guna WhatsApp');
    }
}
