<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\MarketShop;
use App\Models\Team;
use App\Models\User;
use App\Models\WhatsAppLink;
use App\Support\Away;
use App\Support\Bell;
use App\Support\ChatDesk;
use App\Support\ChatReport;
use App\Support\Hours;
use App\Support\Report;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HoursTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    /** Rabu 10 Mac 2027. Buka Isnin hingga Jumaat 09:00 - 18:00, Sabtu 20:00 - 02:00. */
    private function ready(string $now = '2027-03-10 22:00', array $x = []): object
    {
        Carbon::setTestNow($now);
        $s = $this->shop('A', 50);
        $s->wa = WhatsAppLink::create(['phone_id' => '11111', 'account_id' => '2', 'token' => 'TOKEN', 'secret' => 'demo', 'hook' => 'hooka', 'verify' => 'x']);
        Hours::save($s->team, $x + ['on' => true, 'days' => [6 => ['20:00', '02:00']] + Hours::WEEK, 'away' => ['wa' => true, 'market' => true, 'text' => null]]);

        return $s;
    }

    private function asks(string $at, string $phone = '60111111111', string $from = 'buyer', array $x = []): Chat
    {
        $c = Chat::firstOrCreate(['wa' => '11111', 'phone' => $phone], ['name' => 'Siti']);
        ChatMessage::create($x + ['chat_id' => $c->id, 'from' => $from, 'kind' => 'text', 'text' => 'Hai', 'sent_at' => Carbon::parse($at)]);
        ChatDesk::settle($c);

        return $c;
    }

    private function fake(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::sequence()->push(['messages' => [['id' => 'wamid.1']]])->push(['messages' => [['id' => 'wamid.2']]])->push(['messages' => [['id' => 'wamid.3']]])]);
    }

    public function test_kira_waktu_buka_malam_dan_hari_tutup(): void
    {
        $s = $this->ready(x: ['off' => [['from' => '2027-03-12', 'to' => '2027-03-12', 'name' => 'Cuti']]]);
        $h = Hours::of($s->team);
        $n = fn ($a, $b) => $h->secs(strtotime($a), strtotime($b)) / 3600;
        $this->assertEquals([1.5, 0, 1, 9, 6, 1, 0], [$n('2027-03-10 17:00', '2027-03-11 09:30'), $n('2027-03-10 20:00', '2027-03-11 08:00'), $n('2027-03-11 17:00', '2027-03-12 15:00'), $n('2027-03-10 00:00', '2027-03-11 00:00'),
            $n('2027-03-13 12:00', '2027-03-14 12:00'), $n('2027-03-14 01:00', '2027-03-14 09:00'), $n('2027-03-10 12:00', '2027-03-10 11:00')]);
        $this->assertFalse($h->open());
        $this->assertTrue($h->open(Carbon::parse('2027-03-14 01:59')));
        $this->assertFalse($h->open(Carbon::parse('2027-03-14 02:00')));
        $this->assertSame(['2027-03-11 09:00', '2027-03-13 20:00', '2027-03-15 09:00'], array_map(fn ($t) => $h->next(Carbon::parse($t))->format('Y-m-d H:i'), ['2027-03-10 22:00', '2027-03-11 18:00', '2027-03-14 03:00']));
        $this->assertSame('2027-03-10 18:00', $h->since()->format('Y-m-d H:i'));
        $this->assertSame('2027-03-14 02:00', $h->until(Carbon::parse('2027-03-13 21:00'))->format('Y-m-d H:i'));
        // Lapan jam waktu buka sebelum 10:00 Khamis bermula 11:00 Rabu.
        Carbon::setTestNow('2027-03-11 10:00');
        $this->assertSame('2027-03-10 11:00', $h->ago(8)->format('Y-m-d H:i'));
        $this->assertSame('Isnin hingga Jumaat 09:00 - 18:00, Sabtu 20:00 - 02:00', $h->says());
        // Tanpa waktu kerja, semuanya ikut jam biasa.
        $x = Hours::of(null);
        $this->assertTrue($x->open());
        $this->assertSame([7200, '2027-03-11 02:00'], [$x->secs(0, 7200), $x->ago(8)->format('Y-m-d H:i')]);
        // Buka setiap masa.
        Hours::save($s->team, ['days' => array_fill(1, 7, ['00:00', '00:00']), 'off' => []]);
        $x = Hours::of($s->team);
        $this->assertTrue($x->open());
        $this->assertNull($x->until());
        $this->assertEquals(86400 * 3, $x->secs(strtotime('2027-03-01'), strtotime('2027-03-04')));
    }

    public function test_balas_sekali_setiap_kali_tutup_dan_pembeli_kekal_menunggu(): void
    {
        $s = $this->ready();
        $this->fake();
        $c = $this->asks('2027-03-10 21:50');
        $this->artisan('chats:sync')->assertSuccessful();
        $this->artisan('chats:sync')->assertSuccessful();
        $this->in($s->team);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['text']['body'] === 'Terima kasih atas mesej anda. Kedai A sedang tutup dan dibuka semula esok pukul 09:00. Kami akan jawab selepas itu.');
        $c->refresh();
        $this->assertSame(['2027-03-10 21:50', 1, 'buyer'], [$c->waiting_at->format('Y-m-d H:i'), $c->unread, $c->last->from]);
        $this->actingAs($s->sales)->get(route('chats.show', $c))->assertOk()->assertSee('dibuka semula esok')->assertSee('automatik')->assertSee('Tanya waktu tutup')->assertSee('Sedang tutup, buka esok pukul 09:00');
        // Menulis lagi pada malam yang sama tak dibalas lagi, malam esoknya ya.
        $this->asks('2027-03-10 21:58');
        $this->assertSame(0, Away::run($s->team));
        Carbon::setTestNow('2027-03-11 19:00');
        $this->asks('2027-03-11 18:55');
        $this->assertSame(1, Away::run($s->team));
    }

    public function test_bila_tak_perlu_dibalas(): void
    {
        $s = $this->ready();
        $this->fake();
        // Sebelum tutup, dah lama, staf baru menjawab, dan dah dibalas marketplace sendiri.
        $this->asks('2027-03-10 17:59', '60111111111');
        $this->asks('2027-03-10 20:30', '60122222222');
        $this->asks('2027-03-10 21:30', '60133333333', 'shop');
        $this->asks('2027-03-10 21:40', '60133333333');
        $this->asks('2027-03-10 21:40', '60144444444');
        $this->asks('2027-03-10 21:41', '60144444444', 'auto');
        $this->assertSame(0, Away::run($s->team));
        $c = $this->asks('2027-03-10 21:45', '60155555555');
        ChatDesk::done($c, true, $s->sales);
        $this->assertSame(0, Away::run($s->team));
        $this->asks('2027-03-10 21:45', '60166666666');
        Hours::save($s->team, ['away' => ['wa' => false, 'market' => true, 'text' => null]]);
        $this->assertSame(0, Away::run($s->team));
        Hours::save($s->team, ['on' => false, 'away' => ['wa' => true, 'market' => true, 'text' => null]]);
        $this->assertSame(0, Away::run($s->team));
        Http::assertNothingSent();
        Hours::save($s->team, ['on' => true]);
        $this->assertSame(1, Away::run($s->team));
    }

    public function test_balasan_yang_ditolak_tak_diulang(): void
    {
        $s = $this->ready();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 131047, 'message' => 'x']], 400)]);
        $c = $this->asks('2027-03-10 21:50');
        $this->assertSame(0, Away::run($s->team));
        $this->assertSame(0, Away::run($s->team));
        Http::assertSentCount(1);
        $this->assertSame('failed', ChatMessage::where('from', 'auto')->sole()->status);
        $this->actingAs($s->sales)->get(route('chats.show', $c))->assertOk()->assertDontSee('Hantar semula');
    }

    public function test_marketplace_dibalas_dan_salinannya_tak_jadi_jawapan_staf(): void
    {
        $s = $this->ready(x: ['away' => ['wa' => false, 'market' => true, 'text' => 'Hai {name}, {kedai} buka {OPEN}. {lain}']]);
        $shop = MarketShop::create(['market' => 'shopee', 'ext' => '9', 'claim' => 'shopee:9', 'access_token' => 'x', 'name' => 'Kedai', 'demo' => true]);
        $c = Chat::create(['market_shop_id' => $shop->id, 'ext' => 'k1', 'buyer' => '7', 'name' => 'ainaz']);
        ChatMessage::create(['chat_id' => $c->id, 'from' => 'buyer', 'kind' => 'text', 'text' => 'Ada?', 'sent_at' => now()->subMinute()]);
        ChatDesk::settle($c);
        $this->assertSame(0, Away::run($s->team));
        $this->assertSame(1, Away::run($s->team, true));
        $m = ChatMessage::where('from', 'auto')->sole();
        $this->assertSame('Hai ainaz, Kedai A buka esok pukul 09:00. {lain}', $m->text);
        $this->assertNotNull($c->refresh()->waiting_at);
    }

    public function test_laporan_dan_loceng_hanya_kira_waktu_buka(): void
    {
        $s = $this->ready('2027-03-11 12:00');
        $c = $this->asks('2027-03-10 17:30');
        $this->asks('2027-03-11 09:30', '60111111111', 'shop', ['user_id' => $s->sales->id]);
        $rep = Report::between(today()->subDays(6), today());
        $this->assertSame(3600, ChatReport::both($rep, Hours::of($s->team))[0]->total()->speed);
        $this->assertSame(16 * 3600, ChatReport::both($rep, Hours::of(null))[0]->total()->speed);
        $this->actingAs($s->admin)->get('/reports?tab=chats')->assertOk()->assertSee('Hanya waktu kedai buka dikira');
        // Dua puluh jam sejak bertanya, tapi baru 4 jam waktu buka.
        $c = $this->asks('2027-03-10 17:00', '60122222222');
        $h = Hours::of($s->team);
        $this->assertSame(['Menunggu 4 jam', false], [$c->waited($h), $c->late($h)]);
        $bell = fn () => Bell::away(User::find($s->sales->id), [])->rows()->pluck('key')->intersect(['chat', 'chat.late'])->values()->all();
        $this->in($s->team);
        $this->assertSame(['chat'], $bell());
        Carbon::setTestNow('2027-03-11 16:30');
        $this->assertTrue($c->late($h));
        $this->assertSame(['chat.late'], $bell());
    }

    public function test_halaman_tetapan(): void
    {
        $s = $this->ready();
        $s->team->update(['settings' => ['receipt' => 'Terima kasih']]);
        $this->actingAs($s->sales)->get('/settings/hours')->assertForbidden();
        $this->actingAs($s->admin)->get('/settings/hours')->assertOk()->assertSee('Belum hidup');
        $days = array_fill(1, 7, ['on' => 1, 'a' => '10:00', 'b' => '19:00']);
        unset($days[7]['on']);
        $this->put('/settings/hours', ['days' => $days])->assertSessionHasNoErrors();
        $t = Team::find($s->team->id);
        $this->assertSame(['Isnin hingga Sabtu 10:00 - 19:00', 'Terima kasih'], [Hours::of($t)->says(), $t->settings['receipt']]);
        $days[2]['b'] = '';
        $this->put('/settings/hours', ['days' => $days])->assertSessionHasErrors('days.2');
        $this->put('/settings/hours', ['days' => [1 => ['a' => '10:00', 'b' => '11:00']]])->assertSessionHasErrors('days');
        $this->post('/settings/hours/closed', ['name' => 'Raya', 'from' => '2027-03-20', 'to' => '2027-03-19'])->assertSessionHasErrors('to');
        $this->post('/settings/hours/closed', ['name' => 'Raya', 'from' => '2027-03-20', 'to' => '2027-03-22']);
        $this->post('/settings/hours/closed', ['from' => '2027-03-01']);
        $this->get('/settings/hours')->assertSee('Raya')->assertSee('20 Mac hingga 22 Mac')->assertSee('1 hari tutup yang dah lepas');
        $this->delete('/settings/hours/closed', ['i' => 1, 'from' => '2027-03-01']);
        $this->assertCount(2, Hours::of(Team::find($t->id))->off);
        $this->delete('/settings/hours/closed', ['i' => 1, 'from' => '2027-03-20']);
        $this->assertSame(['2027-03-01'], array_column(Hours::of(Team::find($t->id))->off, 'from'));
        $this->put('/settings/hours/away', ['wa' => 1, 'text' => Away::usual('ms')]);
        $this->assertSame(['wa' => true, 'market' => false, 'text' => null], Away::prefs(Team::find($t->id)));
        $this->put('/settings/hours', ['flip' => 1]);
        $this->assertFalse(Hours::of(Team::find($t->id))->on);
        $this->get('/settings')->assertSee('Waktu kerja');
        $this->get('/activity')->assertSee('Waktu kerja');
    }
}
