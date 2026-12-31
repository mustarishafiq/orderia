<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatReply;
use App\Models\MarketShop;
use App\Models\Order;
use App\Support\Bell;
use App\Support\ChatDesk;
use App\Support\Market\MarketError;
use App\Support\MarketDesk;
use App\Support\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChatTest extends TestCase
{
    /** Mesej di marketplace palsu, yang terbaru dulu. */
    private array $notes = [];

    /** @var list<Request> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.shopee' => ['id' => '100', 'key' => 'kunci', 'push_key' => null, 'sandbox' => false, 'demo' => false], 'services.tiktok' => ['key' => 'kunci', 'secret' => 'rahsia', 'service' => '9', 'demo' => false], 'services.lazada' => ['key' => 'kunci', 'secret' => 'rahsia', 'demo' => false]]);
        Http::preventStrayRequests();
        $this->travelTo(now()->startOfDay()->addHours(14));
    }

    private function linked(string $market, string $n = 'A', array $x = []): object
    {
        $s = $this->shop($n);
        $s->m = MarketShop::create($x + ['user_id' => $s->admin->id, 'market' => $market, 'ext' => "7$n" === '7A' ? '77' : '78', 'claim' => "$market:7".($n === 'A' ? '7' : '8'), 'name' => "Kedai $n", 'access_token' => 'tok', 'refresh_token' => 'ref', 'cipher' => 'CIP', 'expires_at' => now()->addDays(3), 'relogin_at' => now()->addDays(80), 'since' => now()->subDay(), 'synced_at' => now(), 'listed_at' => now()]);

        return $s;
    }

    private function note(string $id, bool $buyer, string $text, int $ago, string $kind = 'text'): void
    {
        array_unshift($this->notes, ['id' => $id, 'buyer' => $buyer, 'text' => $text, 'at' => now()->subMinutes($ago)->timestamp, 'kind' => $kind]);
    }

    /** Tiga marketplace palsu dengan satu perbualan. $send boleh ganti jawapan masa menghantar. */
    private function api(?\Closure $send = null): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) use ($send) {
            $u = $r->url();
            $top = $this->notes[0] ?? ['id' => '0', 'at' => now()->timestamp];
            $is = fn (string $p) => str_contains($u, $p);
            if ($r->method() === 'POST') {
                $this->sent[] = $r;
            }
            if (($is('send_message') || $is('message/send') || $is('202606/')) && $send && ($x = $send($r))) {
                return $x;
            }

            return Http::response(match (true) {
                $is('get_conversation_list') => ['error' => '', 'response' => ['page_result' => ['more' => false], 'conversations' => $this->notes ? [['conversation_id' => 'C1', 'to_id' => 501, 'to_name' => 'siti88', 'unread_count' => 1, 'latest_message_id' => $top['id'], 'last_message_timestamp' => $top['at'] * 1_000_000_000]] : []]],
                $is('get_message') => ['error' => '', 'response' => ['messages' => array_map(fn ($m) => ['message_id' => $m['id'], 'message_type' => $m['kind'], 'from_id' => $m['buyer'] ? 501 : 9, 'created_timestamp' => $m['at'], 'content' => $m['kind'] === 'order' ? ['order_sn' => $m['text']] : ['text' => $m['text']]], $this->notes)]],
                $is('sellerchat/upload_image') => ['error' => '', 'response' => ['url' => 'https://cf.shopee.com.my/x.jpg']],
                $is('sellerchat/send_message') => ['error' => '', 'response' => ['message_id' => 'S1', 'conversation_id' => 'C1']],
                $is('sellerchat/') => ['error' => ''],
                $is('images/upload') => ['code' => 0, 'data' => ['url' => 'https://p16.tiktokcdn.com/x.jpg', 'width' => 40, 'height' => 30]],
                $is('202606/') => ['code' => 0, 'data' => ['message_id' => 'S1']],
                $is('C1/messages/read') => ['code' => 0, 'data' => []],
                $is('C1/messages') => ['code' => 0, 'data' => ['messages' => array_map(fn ($m) => ['id' => $m['id'], 'type' => strtoupper($m['kind']), 'is_visible' => true, 'create_time' => $m['at'], 'sender' => ['role' => $m['buyer'] ? 'BUYER' : 'CUSTOMER_SERVICE'], 'content' => json_encode(['content' => $m['text']])], $this->notes)]],
                $is('customer_service/202309/conversations') && $r->method() === 'POST' => ['code' => 0, 'data' => ['conversation_id' => 'C1']],
                $is('customer_service/202309/conversations') => ['code' => 0, 'data' => ['conversations' => $this->notes ? [['id' => 'C1', 'can_send_message' => true, 'unread_count' => 1, 'participants' => [['role' => 'SHOP'], ['role' => 'BUYER', 'user_id' => '501', 'nickname' => 'siti88']], 'latest_message' => ['id' => $top['id'], 'create_time' => $top['at']]]] : []]],
                $is('im/session/list') => ['code' => '0', 'success' => true, 'data' => ['has_more' => false, 'session_list' => $this->notes ? [['session_id' => 'C1', 'buyer_id' => 501, 'title' => 'siti88', 'unread_count' => 1, 'last_message_id' => $top['id'], 'last_message_time' => $top['at'] * 1000]] : []]],
                $is('im/message/list') => ['code' => '0', 'success' => true, 'data' => ['has_more' => false, 'message_list' => array_map(fn ($m) => ['message_id' => $m['id'], 'type' => 1, 'from_account_type' => $m['buyer'] ? 1 : 2, 'template_id' => 1, 'send_time' => $m['at'] * 1000, 'content' => json_encode(['txt' => $m['text']])], $this->notes)]],
                $is('image/upload') => ['code' => '0', 'data' => ['image' => ['url' => 'https://my-live.slatic.net/x.jpg']]],
                $is('im/session/open') => ['code' => '0', 'success' => true, 'session_id' => 'C1'],
                default => ['code' => '0', 'success' => true, 'err_code' => '0', 'data' => ['message_id' => 'S1']],
            });
        });
    }

    public static function markets(): array
    {
        return [['shopee'], ['tiktok'], ['lazada']];
    }

    #[DataProvider('markets')]
    public function test_chat_dibaca_dan_dijawab(string $m): void
    {
        $s = $this->linked($m);
        $this->note('1', true, 'Bila nak pos?', 30);
        $this->note('2', true, 'Nak cepat', 20);
        $this->api();
        $this->artisan('chats:sync')->assertSuccessful();
        $this->in($s->team);
        $c = Chat::sole();
        $this->assertSame(['C1', '501', 'siti88', 2], [$c->ext, $c->buyer, $c->name, $c->unread]);
        $this->assertSame(30, (int) $c->waiting_at->diffInMinutes(now()));
        $this->assertNull($s->m->fresh()->chat_error);

        $this->actingAs($s->sales)->get('/chats')->assertOk()->assertSee('siti88')->assertSee('Nak cepat');
        $this->get("/chats/$c->id")->assertOk()->assertSee('Bila nak pos?');
        $this->assertSame(0, $c->refresh()->unread);
        $this->assertNotNull($c->waiting_at, 'dibuka sahaja belum menjawab');

        $this->post("/chats/$c->id", ['token' => 'a1', 'text' => 'Petang ni ya'])->assertRedirect();
        // Tekan dua kali.
        $this->post("/chats/$c->id", ['token' => 'a1', 'text' => 'Petang ni ya'])->assertRedirect();
        $this->in($s->team);
        $mine = ChatMessage::where('from', 'shop')->sole();
        $this->assertSame(['S1', 'sent', $s->sales->id], [$mine->ext, $mine->status, $mine->user_id]);
        $this->assertNull($c->refresh()->waiting_at);
        $hantar = array_values(array_filter($this->sent, fn ($r) => str_contains($r->url(), ['shopee' => 'send_message', 'tiktok' => '202606/', 'lazada' => 'message/send'][$m])));
        $this->assertCount(1, $hantar);
        $this->assertStringContainsString('Petang', urldecode($hantar[0]->body()));

        // Dibaca balik dari marketplace, tak jadi dua.
        $this->note('S1', false, 'Petang ni ya', 0);
        $this->note('3', true, 'Terima kasih', 0);
        $this->notes[0]['at'] += 5;
        $this->travel(1)->minutes();
        ChatDesk::pull($s->m->fresh());
        $this->assertSame(4, ChatMessage::count());
        $this->assertNotNull($c->refresh()->waiting_at);
        $this->post("/chats/$c->id/done", ['on' => 1]);
        $this->assertNull($c->refresh()->waiting_at);
    }

    #[DataProvider('markets')]
    public function test_gambar_dan_kad_order(string $m): void
    {
        Storage::fake('local');
        $s = $this->linked($m);
        $this->note('1', true, 'Hai', 5);
        $this->api();
        ChatDesk::pull($s->m);
        $c = Chat::sole();
        $o = $this->order($s, 1, ['name' => 'Siti']);
        $o->update(['market_shop_id' => $s->m->id, 'channel' => $m, 'ext' => 'ORD12345678', 'ext_buyer' => '501']);
        $this->actingAs($s->sales)->post("/chats/$c->id", ['token' => 'g', 'photo' => UploadedFile::fake()->image('a.png', 40, 30)])->assertSessionHasNoErrors();
        $this->in($s->team);
        $g = ChatMessage::where('kind', 'image')->sole();
        $this->assertSame('sent', $g->status, (string) $g->error);
        $muat = array_values(array_filter($this->sent, fn ($r) => str_contains($r->url(), 'upload')));
        $this->assertCount(1, $muat);
        $this->assertStringContainsString("\xFF\xD8\xFF", $muat[0]->body(), 'dihantar sebagai JPG');
        ChatMessage::whereKey($g->id)->update(['ext' => 'G1']);
        $this->get("/chats/$c->id")->assertSee('ORD12345678')->assertSee(gambar($g->ref));
        $this->post("/chats/$c->id", ['token' => 'o', 'order' => $o->id])->assertSessionHasNoErrors();
        $this->in($s->team);
        $this->assertSame('ORD12345678', ChatMessage::where('kind', 'order')->sole()->ref);
        $this->assertStringContainsString('ORD12345678', urldecode(end($this->sent)->body()));
    }

    public function test_gagal_disimpan_dan_dihantar_semula_tanpa_ulang(): void
    {
        $s = $this->linked('tiktok');
        $this->note('1', true, 'Hai', 5);
        $this->api(fn () => throw new ConnectionException('lambat'));
        ChatDesk::pull($s->m);
        $c = Chat::sole();
        $this->actingAs($s->sales)->post("/chats/$c->id", ['token' => 'a', 'text' => 'Ada stok'])->assertSessionHasErrors('text');
        $this->in($s->team);
        $m = ChatMessage::where('from', 'shop')->sole();
        $this->assertSame('failed', $m->status);
        $this->assertNotNull($c->refresh()->waiting_at, 'mesej gagal belum menjawab');
        // Sebenarnya dah sampai: dijumpai masa cuba semula, jadi tak dihantar lagi.
        $this->note('99', false, 'Ada stok', 0);
        $this->sent = [];
        $this->api();
        $this->post("/chats/$c->id/again/$m->id")->assertRedirect();
        $this->in($s->team);
        $this->assertSame(['99', 'sent'], [$m->refresh()->ext, $m->status]);
        $this->assertSame([], $this->sent);
        // Yang betul-betul gagal dihantar semula.
        $m->update(['status' => 'failed', 'ext' => null, 'text' => 'Lain', 'sent_at' => now()->subHour()]);
        $this->post("/chats/$c->id/again/$m->id")->assertRedirect();
        $this->in($s->team);
        $this->assertSame(['S1', 'sent'], [$m->refresh()->ext, $m->status]);
        $this->assertCount(1, $this->sent);
    }

    public function test_tanpa_kebenaran_chat_order_tetap_jalan(): void
    {
        $s = $this->linked('lazada');
        Http::fake(['*im/*' => Http::response(['code' => 'InsufficientPermission', 'message' => 'App does not have permission'])]);
        $this->artisan('chats:sync')->assertSuccessful();
        $this->artisan('chats:sync')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertStringContainsString('permission', $s->m->fresh()->chat_error);
        $this->assertNull($s->m->fresh()->broken_at);
        $this->assertTrue($s->m->fresh()->works());
        $this->actingAs($s->sales)->get('/chats')->assertOk()->assertSee('does not have permission');
        $this->travel(6)->minutes();
        $this->artisan('chats:sync');
        Http::assertSentCount(2);
    }

    public function test_jawapan_lazada_yang_gagal_dikesan(): void
    {
        $s = $this->linked('lazada');
        $this->note('1', true, 'Hai', 5);
        $this->api(fn () => Http::response(['code' => '0', 'success' => false, 'err_code' => '1003', 'err_message' => 'Session closed']));
        ChatDesk::pull($s->m);
        $m = ChatDesk::reply(Chat::sole(), $s->sales, 'text', 'Hai', 't');
        $this->assertSame('failed', $m->refresh()->status);
        $this->assertStringContainsString('Session closed', $m->error);
    }

    public function test_push_ambil_chat_terus(): void
    {
        $s = $this->linked('tiktok');
        $this->note('1', true, 'Hai', 1);
        $this->api();
        $raw = json_encode(['type' => 14, 'shop_id' => '77', 'data' => ['conversation_id' => 'C1']]);
        $this->call('POST', '/webhooks/tiktok', [], [], [], ['HTTP_AUTHORIZATION' => hash_hmac('sha256', "kunci$raw", 'rahsia'), 'CONTENT_TYPE' => 'application/json'], $raw)->assertOk();
        $this->in($s->team);
        $this->assertSame(1, ChatMessage::count());
        $this->call('POST', '/webhooks/tiktok', [], [], [], ['HTTP_AUTHORIZATION' => 'palsu', 'CONTENT_TYPE' => 'application/json'], $raw)->assertUnauthorized();
    }

    public function test_push_shopee(): void
    {
        $s = $this->linked('shopee');
        $this->note('1', true, 'Hai', 1);
        $this->api();
        $raw = json_encode(['code' => 10, 'shop_id' => 77, 'data' => ['type' => 'message']]);
        $this->call('POST', '/webhooks/shopee', [], [], [], ['HTTP_AUTHORIZATION' => hash_hmac('sha256', route('webhooks.shopee')."|$raw", 'kunci'), 'CONTENT_TYPE' => 'application/json'], $raw)->assertOk();
        $this->in($s->team);
        $this->assertSame('siti88', Chat::sole()->name);
    }

    #[DataProvider('markets')]
    public function test_mulakan_chat_dari_order(string $m): void
    {
        $s = $this->linked($m);
        $this->api();
        $o = $this->order($s, 1, ['name' => 'Siti']);
        $o->update(['market_shop_id' => $s->m->id, 'channel' => $m, 'ext' => 'ORD12345678', 'ext_buyer' => $m === 'lazada' ? null : '501']);
        $this->actingAs($s->sales)->get("/orders/$o->id")->assertSee(route('chats.open', $o));
        $this->post("/chats/orders/$o->id")->assertRedirect();
        $this->in($s->team);
        $c = Chat::sole();
        $this->assertSame($m === 'shopee' ? null : 'C1', $c->ext);
        $this->get("/chats/$c->id")->assertOk()->assertSee("#$o->number");
        $this->post("/chats/orders/$o->id");
        $this->in($s->team);
        $this->assertSame(1, Chat::count());
        $this->post("/chats/$c->id", ['token' => 'a', 'text' => 'Hai Siti'])->assertSessionHasNoErrors();
        $this->assertSame('C1', $c->refresh()->ext);
        // Balasan pembeli masuk ke chat yang sama.
        $this->note('S1', false, 'Hai Siti', 0);
        $this->note('2', true, 'Ya?', 0);
        $this->in($s->team);
        ChatDesk::pull($s->m->fresh());
        $this->assertSame([1, 2], [Chat::count(), ChatMessage::count()]);
    }

    public function test_kedai_lain_dan_peranan(): void
    {
        $a = $this->linked('tiktok');
        $this->note('1', true, 'Rahsia A', 5);
        $this->api();
        ChatDesk::pull($a->m);
        $c = Chat::sole();
        $m = ChatMessage::sole();
        $b = $this->linked('tiktok', 'B');
        $this->actingAs($b->admin)->get("/chats/$c->id")->assertNotFound();
        $this->post("/chats/$c->id", ['token' => 'x', 'text' => 'x'])->assertNotFound();
        $this->post("/chats/$c->id/again/$m->id")->assertNotFound();
        $this->get('/chats')->assertOk()->assertDontSee('siti88');
        $this->actingAs($a->store)->get('/chats')->assertForbidden();
        $this->in($a->team);
        MarketDesk::off($a->m->fresh());
        $this->actingAs($a->sales)->get("/chats/$c->id")->assertNotFound();
    }

    public function test_loceng_dan_menu(): void
    {
        $s = $this->linked('tiktok');
        $this->note('1', true, 'Hai', 20);
        $this->api();
        ChatDesk::pull($s->m);
        $keys = function () use ($s) {
            $this->in($s->team);

            return Bell::away($s->sales, [])->rows()->pluck('tone', 'key')->all();
        };
        $this->assertSame('ku', $keys()['chat'] ?? null);
        $this->travel(9)->hours();
        $this->assertSame('me', $keys()['chat.late'] ?? null);
        $this->assertArrayNotHasKey('chat', $keys());
        $this->actingAs($s->sales)->get('/')->assertSee('data-bil-chat', false);
    }

    public function test_jawapan_pantas(): void
    {
        $s = $this->linked('tiktok');
        $this->note('1', true, 'Hai', 5);
        $this->api();
        ChatDesk::pull($s->m);
        $this->actingAs($s->sales)->post('/chats/replies', ['title' => 'Pos', 'text' => 'Hai {nama}, order {order}, {tracking}'])->assertSessionHasNoErrors();
        $this->in($s->team);
        $x = ChatReply::sole();
        $this->get('/chats/'.Chat::sole()->id)->assertSee('Hai siti88, order {order}, {tracking}');
        $o = new Order(['ext' => 'O9', 'tracking' => 'T9']);
        $this->in($s->team);
        $this->assertSame('Hai siti88, order O9, T9', $x->filled(Chat::sole(), $o));
        $this->put("/chats/replies/$x->id", ['title' => 'Pos', 'text' => 'Baru']);
        $this->assertSame('Baru', $x->refresh()->text);
        $this->delete("/chats/replies/$x->id");
        $this->in($s->team);
        $this->assertSame(0, ChatReply::count());
    }

    public function test_isi_chat_tak_jadi_kod_dan_pautan_bahaya_dibuang(): void
    {
        $s = $this->linked('tiktok');
        $this->note('1', true, '<script>alert(1)</script>', 5);
        $this->api();
        ChatDesk::pull($s->m);
        $c = Chat::sole();
        $this->actingAs($s->sales)->get("/chats/$c->id")->assertDontSee('<script>alert(1)', false)->assertSee('<script>alert(1)</script>');
        $this->getJson("/chats/$c->id")->assertOk()->assertJsonStructure(['list', 'talk', 'side', 'wait', 'tunggu']);
        $this->in($s->team);
        $f = new \ReflectionMethod(ChatDesk::class, 'link');
        foreach (['javascript:alert(1)', 'http://x.test/a.jpg', '/img/a.png', 'https://x.test/a"onerror=1', null] as $u) {
            $this->assertNull($f->invoke(null, $u, $s->m));
        }
    }

    public function test_mesej_tergantung_dan_chat_tertutup(): void
    {
        $s = $this->linked('tiktok');
        $this->note('1', true, 'Hai', 5);
        $this->api();
        ChatDesk::pull($s->m);
        $c = Chat::sole();
        $m = ChatMessage::create(['chat_id' => $c->id, 'from' => 'shop', 'kind' => 'text', 'text' => 'x', 'status' => 'sending', 'sent_at' => now()]);
        $this->travel(6)->minutes();
        ChatDesk::tidy();
        $this->assertNull(app(Tenant::class)->id);
        $this->in($s->team);
        $this->assertSame('failed', $m->refresh()->status);
        $c->update(['open' => false]);
        $this->actingAs($s->sales)->get("/chats/$c->id")->assertDontSee('data-ch-tulis', false);
        $this->postJson("/chats/$c->id", ['token' => 'a', 'text' => 'x'])->assertUnprocessable();
    }

    public function test_beberapa_chat_gagal_hentikan_pusingan(): void
    {
        $s = $this->linked('tiktok');
        Http::fake(fn (Request $r) => Http::response(str_contains($r->url(), '/messages') ? ['code' => 45109001, 'message' => 'no'] : ['code' => 0, 'data' => ['conversations' => array_map(fn ($i) => ['id' => "C$i", 'latest_message' => ['id' => "$i", 'create_time' => now()->timestamp]], [1, 2, 3, 4])]]));
        try {
            ChatDesk::pull($s->m);
            $this->fail();
        } catch (MarketError) {
            $this->assertNotNull($s->m->fresh()->chat_error);
            $this->assertNull($s->m->fresh()->chat_at);
        }
    }

    public function test_kedai_contoh_balas_sendiri(): void
    {
        foreach (['shopee', 'tiktok', 'lazada'] as $m) {
            $s = $this->linked($m, 'A'.$m, ['demo' => true, 'synced_at' => null, 'ext' => "d$m", 'claim' => "$m:d"]);
            MarketDesk::sync($s->m, true);
            ChatDesk::pull($s->m, true);
            $this->assertGreaterThan(2, Chat::count());
            $this->assertGreaterThan(0, Chat::waiting()->count());
            $c = Chat::waiting()->oldest('waiting_at')->first();
            $n = ChatMessage::where('chat_id', $c->id)->count();
            ChatDesk::reply($c, $s->sales, 'text', 'Baik', 't');
            $this->travel(1)->minutes();
            ChatDesk::pull($s->m, true);
            $this->assertSame($n + 2, ChatMessage::where('chat_id', $c->id)->count(), $m);
            $this->assertNotNull($c->refresh()->waiting_at);
            $this->assertNotEmpty(Chat::all()->flatMap->orders()->all(), $m);
        }
    }
}
