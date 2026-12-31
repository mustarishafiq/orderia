<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Customer;
use App\Models\Message;
use App\Models\WhatsAppLink;
use App\Support\ChatDesk;
use App\Support\Message\BuyerText;
use App\Support\WaDemo;
use App\Support\WaDesk;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WaChatTest extends TestCase
{
    private const SECRET = '0123456789abcdef0123456789abcdef';

    private const ID = 'MY.13491208655302741918';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
    }

    private function ready(string $n = 'A'): object
    {
        $s = $this->shop($n, 100);
        $s->wa = WhatsAppLink::create(['phone_id' => '11111', 'account_id' => '22222', 'token' => 'TOKEN', 'secret' => self::SECRET, 'hook' => strtolower("hook$n"), 'verify' => 'semak', 'templates' => array_fill_keys(array_map(fn ($k) => "$k.ms", BuyerText::ALL), 'APPROVED')]);

        return $s;
    }

    private function hook(object $s, array $value)
    {
        $body = json_encode(['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '11111']] + $value]]]]]);

        return $this->call('POST', "/webhooks/whatsapp/{$s->wa->hook}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body);
    }

    /** Satu mesej pembeli. $phone null bermaksud nombornya disorok. */
    private function says(object $s, string $ext, array $m, ?string $phone = '60123456789', ?string $id = self::ID, int $ago = 0)
    {
        return $this->hook($s, ['contacts' => [array_filter(['wa_id' => $phone, 'user_id' => $id]) + ['profile' => ['name' => 'Siti Hajar']]], 'messages' => [array_filter(['from' => $phone, 'from_user_id' => $id]) + ['id' => $ext, 'timestamp' => (string) (time() - $ago)] + $m]]);
    }

    private function text(string $t): array
    {
        return ['type' => 'text', 'text' => ['body' => $t]];
    }

    /** Jawab dari inbox seperti staf. */
    private function answer(object $s, Chat $c, array $d)
    {
        return $this->actingAs($s->sales)->postJson(route('chats.reply', $c), $d + ['token' => uniqid()]);
    }

    public function test_mesej_pembeli_masuk_sekali_dan_boleh_dijawab(): void
    {
        $s = $this->ready();
        $this->order($s, 1);
        $o = $this->order($s, 1);
        $this->says($s, 'wamid.A', $this->text('Dah pos?'))->assertOk();
        $this->says($s, 'wamid.A', $this->text('Dah pos?'))->assertOk();
        $c = Chat::sole();
        $this->assertSame([1, '60123456789', self::ID, 1], [ChatMessage::count(), $c->phone, $c->ext, $c->unread]);
        Http::fake(['*/messages' => Http::response(['messages' => [['id' => 'wamid.B']]])]);
        $this->actingAs($s->sales)->get(route('chats.show', $c))->assertOk()->assertSee('Dah pos?')->assertSee("#$o->number")->assertSee('012-345 6789');
        $this->answer($s, $c, ['text' => 'Petang ni'])->assertOk();
        Http::assertSent(fn ($r) => ($r['to'] ?? '') === '60123456789' && $r['text']['body'] === 'Petang ni' && str_starts_with($r['biz_opaque_callback_data'], 'ch-'));
        $m = ChatMessage::where('from', 'shop')->sole();
        $this->assertSame(['wamid.B', 'sent'], [$m->ext, $m->status]);
        $this->assertNull($c->refresh()->waiting_at);
        // Status naik, dan berita yang tiba lambat tak turunkannya.
        foreach (['read', 'delivered'] as $st) {
            $this->hook($s, ['statuses' => [['id' => 'wamid.B', 'status' => $st]]])->assertOk();
        }
        $this->assertSame(3, $m->refresh()->step);
    }

    public function test_selepas_24_jam_hanya_templat_yang_diluluskan(): void
    {
        $s = $this->ready();
        $o = $this->order($s, 1);
        $this->says($s, 'wamid.A', $this->text('Hai'), ago: 90000);
        $c = Chat::sole();
        Http::fake(['*/messages' => Http::response(['messages' => [['id' => 'wamid.T']]])]);
        $this->answer($s, $c, ['text' => 'Hai'])->assertStatus(422);
        $this->actingAs($s->sales)->get(route('chats.show', $c))->assertSee('Minta pembeli balas')->assertDontSee('data-ch-tulis', false);
        $this->answer($s, $c, ['ask' => 'reply'])->assertOk();
        Http::assertSent(fn ($r) => ($r['template']['name'] ?? '') === 'orderia_ask_v1' && in_array("order #$o->number", array_column($r['template']['components'][0]['parameters'], 'text'), true));
        // Pembeli balas, jadi ruang menulis terbuka semula.
        $this->says($s, 'wamid.C', $this->text('Ya?'));
        $this->assertTrue($c->refresh()->can());
        // Yang minta berhenti tak boleh dikejar.
        Customer::where('phone', '60123456789')->update(['wa_stopped_at' => now()]);
        $this->travel(2)->days();
        $this->answer($s, $c, ['ask' => 'reply'])->assertStatus(422);
    }

    public function test_pembeli_tanpa_nombor_dibalas_melalui_id_dan_boleh_diminta_nombornya(): void
    {
        $s = $this->ready();
        $this->order($s, 1);
        $this->says($s, 'wamid.A', $this->text('Hai'), null);
        $c = Chat::sole();
        Http::fake(['*/messages' => Http::sequence()->push(['messages' => [['id' => 'wamid.1']]])->whenEmpty(Http::response(['messages' => [['id' => 'wamid.2']]]))]);
        $this->answer($s, $c, ['ask' => 'phone'])->assertOk();
        Http::assertSent(fn ($r) => ($r['recipient'] ?? '') === self::ID && ! isset($r['to']) && ($r['interactive']['type'] ?? '') === 'request_contact_info');
        // Kenalan orang lain bukan nombor pembeli.
        $card = fn (array $x) => ['type' => 'contacts', 'contacts' => [$x + ['name' => ['formatted_name' => 'Ali'], 'phones' => [['wa_id' => '60123456789']]]]];
        $this->says($s, 'wamid.K', $card([]), null);
        $this->assertNull($c->refresh()->phone);
        $this->says($s, 'wamid.L', $card(['origin' => 'contact_request']), null);
        $this->assertSame('60123456789', $c->refresh()->phone);
        $this->assertCount(1, $c->orders());
    }

    public function test_nombor_dan_id_pembeli_yang_sama_jadi_satu_chat(): void
    {
        $s = $this->ready();
        $this->says($s, 'wamid.A', $this->text('Lama'), '60123456789', null);
        $this->says($s, 'wamid.B', $this->text('Sorok'), null);
        $this->assertSame(2, Chat::count());
        $this->says($s, 'wamid.C', $this->text('Dua-dua'));
        $this->assertSame([1, 3], [Chat::count(), Chat::sole()->messages()->count()]);
        // Tukar nombor: chat yang sama, id baru.
        $this->hook($s, ['messages' => [['from' => '60123456789', 'id' => 'wamid.S', 'timestamp' => (string) time(), 'type' => 'system', 'system' => ['type' => 'user_changed_number', 'wa_id' => '60198887777', 'user_id' => 'MY.777', 'previous_user_id' => self::ID]]]])->assertOk();
        $this->assertSame(['60198887777', 'MY.777'], [Chat::sole()->phone, Chat::sole()->ext]);
        // Nombor lama dipakai orang lain.
        $this->says($s, 'wamid.D', $this->text('Orang baru'), '60123456789', 'MY.888');
        $this->assertSame(2, Chat::count());
    }

    public function test_gambar_dan_fail_diambil_disimpan_dan_dijaga(): void
    {
        $s = $this->ready();
        $png = UploadedFile::fake()->image('a.png', 40, 30)->getContent();
        Http::fake(fn ($r) => match (true) {
            str_contains($r->url(), 'IMG1') => Http::response(['url' => 'https://lookaside.fbsbx.com/i', 'file_size' => 900]),
            str_contains($r->url(), 'DOC1') => Http::response(['url' => 'https://lookaside.fbsbx.com/d', 'file_size' => 900]),
            str_contains($r->url(), 'BIG1') => Http::response(['url' => 'https://lookaside.fbsbx.com/b', 'file_size' => 90 * 1048576]),
            str_contains($r->url(), 'BAD1') => Http::response(['url' => 'https://contoh.test/curi', 'file_size' => 900]),
            str_ends_with($r->url(), '/i') => Http::response($png),
            // Kata ia PDF, tapi isinya HTML.
            str_ends_with($r->url(), '/d') => Http::response('<html><script>alert(1)</script></html>'),
            default => Http::response(['messages' => [['id' => 'x']]]),
        });
        $this->says($s, 'w.1', ['type' => 'image', 'image' => ['id' => 'IMG1', 'caption' => 'Pecah']]);
        $this->says($s, 'w.2', ['type' => 'document', 'document' => ['id' => 'DOC1', 'filename' => "../resit\n.pdf", 'mime_type' => 'application/pdf']]);
        $this->says($s, 'w.3', ['type' => 'video', 'video' => ['id' => 'BIG1']]);
        $this->says($s, 'w.4', ['type' => 'document', 'document' => ['id' => 'BAD1']]);
        [$i, $d, $b, $x] = ChatMessage::orderBy('id')->get()->all();
        $this->assertSame([null, 'Pecah'], [$i->media, $i->text]);
        Storage::disk('local')->assertExists("photos/$i->ref");
        $this->assertStringContainsString('30 MB', $b->error);
        $this->assertNotNull($x->error);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'contoh.test'));
        $c = Chat::sole();
        $this->actingAs($s->sales)->get(route('chats.file', [$c, $d]))->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment', $this->get(route('chats.file', [$c, $d]))->headers->get('Content-Disposition'));
        $this->get(route('chats.show', $c))->assertOk()->assertSee('Cuba lagi');
        $t = $this->shop('B', 100);
        $this->actingAs($t->sales)->get(route('chats.file', [$c->id, $d->id]))->assertNotFound();
    }

    public function test_ubah_padam_reaksi_dan_mesej_dari_app(): void
    {
        $s = $this->ready();
        $this->says($s, 'w.1', $this->text('Dua balang'));
        $this->says($s, 'w.2', ['type' => 'edit', 'edit' => ['original_message_id' => 'w.1', 'message' => $this->text('Tiga balang')]]);
        $this->says($s, 'w.3', ['type' => 'reaction', 'reaction' => ['message_id' => 'w.1', 'emoji' => 'x']]);
        $this->assertSame('Tiga balang', ChatMessage::sole()->text);
        $this->hook($s, ['message_echoes' => [['from' => '6031', 'to' => '60123456789', 'to_user_id' => self::ID, 'id' => 'w.4', 'timestamp' => (string) time()] + $this->text('Boleh')]])->assertOk();
        $c = Chat::sole();
        $this->assertNull($c->waiting_at);
        $this->assertSame('shop', ChatMessage::firstWhere('ext', 'w.4')->from);
        $this->says($s, 'w.5', ['type' => 'revoke', 'revoke' => ['original_message_id' => 'w.1']]);
        $this->assertSame(['gone', null], [ChatMessage::firstWhere('ext', 'w.1')->kind, ChatMessage::firstWhere('ext', 'w.1')->text]);
    }

    public function test_berhenti_tak_masuk_senarai_menunggu(): void
    {
        $s = $this->ready();
        $this->order($s, 1);
        $this->says($s, 'w.1', $this->text('BERHENTI'), ago: 5);
        $this->assertNull(Chat::sole()->waiting_at);
        $this->assertNotNull(Customer::firstWhere('phone', '60123456789')->wa_stopped_at);
        $this->says($s, 'w.2', $this->text('Eh, order saya mana?'));
        $this->assertNotNull(Chat::sole()->waiting_at);
    }

    public function test_mesej_yang_terputus_dibetulkan_oleh_berita_meta(): void
    {
        $s = $this->ready();
        $this->says($s, 'w.1', $this->text('Hai'));
        $c = Chat::sole();
        Http::fake(['*/messages' => Http::sequence()->pushFailedConnection()->push(['messages' => [['id' => 'w.OK']]])->whenEmpty(Http::response(['messages' => [['id' => 'w.z']]]))]);
        $this->answer($s, $c, ['text' => 'Ya']);
        $m = ChatMessage::where('from', 'shop')->sole();
        $this->assertSame('failed', $m->status);
        $this->hook($s, ['statuses' => [['id' => 'w.X', 'status' => 'sent', 'biz_opaque_callback_data' => "ch-$m->id"]]]);
        $this->assertSame(['sent', 'w.X'], [$m->refresh()->status, $m->ext]);
        $this->assertNull($c->refresh()->waiting_at);
        // Meta tolak kemudian: boleh cuba lagi, dan berita lama tak menutupnya.
        $this->hook($s, ['statuses' => [['id' => 'w.X', 'status' => 'failed', 'errors' => [['code' => 131047]]]]]);
        $this->hook($s, ['statuses' => [['id' => 'w.X', 'status' => 'sent']]]);
        $this->assertSame('failed', $m->refresh()->status);
        $this->assertStringContainsString('24 jam', $m->error);
        $this->actingAs($s->sales)->postJson(route('chats.again', [$c, $m]))->assertOk();
        $this->assertSame('sent', $m->refresh()->status);
        $this->assertNotSame('w.X', $m->ext);
    }

    public function test_order_dan_inbox_bersambung(): void
    {
        $s = $this->ready();
        $o = $this->order($s, 1);
        Message::create(['order_id' => $o->id, 'channel' => 'wa', 'to' => $o->phone, 'kind' => 'shipped', 'status' => 'read', 'data' => ['lang' => 'ms', 'v' => BuyerText::data($o, $s->team, 'ms')]]);
        $this->actingAs($s->sales)->get(route('orders.show', $o))->assertSee(route('chats.open', $o));
        $this->post(route('chats.open', $o))->assertRedirect();
        $c = Chat::sole();
        $this->assertSame([$o->phone, $o->id], [$c->phone, $c->order_id]);
        $this->get(route('chats.show', $c))->assertOk()->assertSee('automatik')->assertSee('dibaca');
        // Buka sekali lagi tak buat chat kedua.
        $this->post(route('chats.open', $o));
        $this->assertSame(1, Chat::count());
        $this->get(route('orders.create', ['chat' => $c->id]))->assertOk()->assertSee('value="Siti Hajar"', false)->assertSee('name="chat"', false);
        $this->assertStringContainsString("#$o->number", WaDesk::about($o));
    }

    public function test_tanpa_whatsapp_dan_kedai_lain_tak_nampak(): void
    {
        $s = $this->ready();
        $this->says($s, 'w.1', $this->text('Hai'));
        $c = Chat::sole();
        $t = $this->shop('B', 100);
        $this->assertFalse(ChatDesk::any());
        $this->actingAs($t->sales)->get(route('chats.show', $c->id))->assertNotFound();
        $this->actingAs($s->sales)->get(route('chats', ['shop' => 'wa']))->assertSee('Siti Hajar');
        WhatsAppLink::query()->delete();
        $this->actingAs($s->sales)->get(route('chats'))->assertDontSee('Siti Hajar');
    }

    public function test_mod_cuba_ada_chat_dan_pembeli_membalas(): void
    {
        $s = $this->ready();
        $this->order($s, 1);
        $s->wa->update(['demo' => true, 'phone_id' => '0']);
        WaDemo::run($s->wa->refresh());
        $n = Chat::count();
        $this->assertGreaterThan(3, $n);
        foreach (Chat::all() as $c) {
            $this->actingAs($s->sales)->get(route('chats.show', $c))->assertOk();
        }
        $c = Chat::whereNull('phone')->sole();
        $this->answer($s, $c, ['ask' => 'phone'])->assertOk();
        $this->travel(20)->seconds();
        WaDemo::run($s->wa);
        WaDemo::run($s->wa);
        $this->assertNotNull($c->refresh()->phone);
        $this->assertSame($n, Chat::count());
        Http::assertNothingSent();
    }
}
