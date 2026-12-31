<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\Order;
use App\Models\Team;
use App\Models\User;
use App\Models\WhatsAppLink;
use App\Support\ChatDesk;
use App\Support\ChatReport;
use App\Support\Hours;
use App\Support\OrderDesk;
use App\Support\Report;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ChatReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-10 18:00:00');
    }

    private function ready(string $n = 'A'): object
    {
        $s = $this->shop($n, 50);
        WhatsAppLink::create(['phone_id' => '0', 'account_id' => '0', 'token' => 'demo', 'secret' => 'demo', 'hook' => "hook$n", 'verify' => 'x', 'demo' => true]);

        return $s;
    }

    private function chat(string $phone = '60111111111'): Chat
    {
        return Chat::create(['wa' => '0', 'phone' => $phone, 'name' => 'Siti']);
    }

    private function say(Chat $c, string $from, string $at, ?User $by = null, array $x = []): ChatMessage
    {
        return ChatMessage::create($x + ['chat_id' => $c->id, 'user_id' => $by?->id, 'from' => $from, 'kind' => 'text', 'text' => 'Hai', 'status' => 'sent', 'sent_at' => Carbon::parse($at)]);
    }

    private function bought(object $s, string $phone, string $at, array $x = []): Order
    {
        $o = $this->order($s, 1, ['phone' => $phone]);
        $o->forceFill(['created_at' => Carbon::parse($at)] + $x)->save();

        return $o;
    }

    private function read(int $days = 7): ChatReport
    {
        return ChatReport::both(Report::between(today()->subDays($days - 1), today()), Hours::of(Team::find(app(Tenant::class)->id)))[0];
    }

    public function test_masa_dikira_dari_soalan_pertama_hingga_jawapan_pertama(): void
    {
        $s = $this->ready();
        $c = $this->chat();
        $this->say($c, 'buyer', '2027-03-09 10:00');
        // Balasan automatik, nota dan mesej yang gagal belum menjawab.
        $this->say($c, 'auto', '2027-03-09 10:01');
        $this->say($c, 'note', '2027-03-09 10:02', $s->admin);
        $this->say($c, 'shop', '2027-03-09 10:03', $s->admin, ['status' => 'failed']);
        $this->say($c, 'buyer', '2027-03-09 10:10');
        $this->say($c, 'shop', '2027-03-09 10:30', $s->sales);
        $this->say($c, 'shop', '2027-03-09 10:40', $s->admin);
        $this->say($c, 'buyer', '2027-03-10 02:00');
        $this->say($c, 'shop', '2027-03-10 11:00', $s->admin);
        // Belum dijawab, jadi belum masuk kiraan.
        $this->say($c, 'buyer', '2027-03-10 17:00');
        $t = $this->read()->total();
        $this->assertSame([1, 2, 50, 1], [$t->chats, $t->asked, $t->quick, $t->late]);
        $staff = $this->read()->staff();
        $this->assertSame([1800, 9 * 3600], [$staff[$s->sales->id]->speed, $staff[$s->admin->id]->speed]);
        $this->assertSame(1, $this->read()->hours()[2]);
    }

    public function test_chat_yang_ditanda_siap_tak_melambatkan_soalan_seterusnya(): void
    {
        $s = $this->ready();
        $c = $this->chat();
        $this->say($c, 'buyer', '2027-03-08 10:00');
        ChatDesk::settle($c);
        Carbon::setTestNow('2027-03-08 11:00');
        $this->actingAs($s->sales)->postJson(route('chats.done', $c), ['on' => 1])->assertOk();
        $this->get(route('chats.show', $c))->assertSee('Sales A tanda chat ni siap');
        $this->assertNull($c->refresh()->waiting_at);
        Carbon::setTestNow('2027-03-10 18:00');
        $this->say($c, 'buyer', '2027-03-10 09:00');
        $this->say($c, 'shop', '2027-03-10 09:20', $s->sales);
        // done_at yang baru tak memadam yang lama.
        $c->update(['done_at' => now()]);
        $t = $this->read()->total();
        $this->assertSame([1, 1200], [$t->asked, $t->speed]);
        // Tanda yang ditarik balik membuka semula soalan.
        $this->say($c, 'buyer', '2027-03-10 17:30');
        $c->update(['done_at' => null]);
        ChatDesk::settle($c);
        ChatDesk::done($c, true, $s->sales);
        ChatDesk::done($c->refresh(), false, $s->sales);
        $this->assertNotNull($c->refresh()->waiting_at);
        $this->assertSame(1, ChatMessage::where('kind', 'done')->count());
    }

    public function test_order_milik_jawapan_terakhir_sebelum_ia_dibuat(): void
    {
        $s = $this->ready();
        $c = $this->chat();
        $this->bought($s, '60111111111', '2027-03-08 09:00');
        $this->say($c, 'buyer', '2027-03-08 10:00');
        $this->say($c, 'shop', '2027-03-08 10:05', $s->sales);
        $this->say($c, 'buyer', '2027-03-09 10:00');
        $this->say($c, 'shop', '2027-03-09 10:05', $s->admin);
        $a = $this->bought($s, '60111111111', '2027-03-08 12:00');
        $b = $this->bought($s, '60111111111', '2027-03-09 12:00');
        OrderDesk::cancel($this->bought($s, '60111111111', '2027-03-09 13:00'), $s->admin);
        $this->bought($s, '60122222222', '2027-03-09 13:00');
        // Order kedua selepas jawapan yang sama.
        $this->bought($s, '60111111111', '2027-03-09 15:00');
        $r = $this->read();
        $this->assertSame([$b->id, $a->id], $r->orders->pluck('id')->all());
        $this->assertSame([$s->admin->id, $s->sales->id], $r->orders->pluck('user')->all());
        $this->assertSame((int) $a->total + $b->total, $r->total()->sales);
        // Lebih seminggu selepas dijawab.
        $d = $this->chat('60133333333');
        $this->say($d, 'buyer', '2027-03-01 10:00');
        $this->say($d, 'shop', '2027-03-01 10:05', $s->sales);
        $this->bought($s, '60133333333', '2027-03-09 10:00');
        $this->assertSame(2, $this->read(20)->total()->orders);
    }

    public function test_orang_jualan_hanya_nampak_angkanya_sendiri(): void
    {
        $s = $this->ready();
        $c = $this->chat();
        $this->say($c, 'buyer', '2027-03-09 10:00');
        $this->say($c, 'shop', '2027-03-09 10:05', $s->admin);
        $d = $this->chat('60122222222');
        $this->say($d, 'buyer', '2027-03-09 11:00');
        $this->say($d, 'shop', '2027-03-09 11:05', $s->sales);
        $this->say($d, 'buyer', '2027-03-09 12:00');
        $this->say($d, 'shop', '2027-03-09 12:05');
        $this->actingAs($s->admin)->get('/reports?tab=chats')->assertOk()->assertSee('<strong>Sales A</strong>', false)->assertSee('<strong>Admin A</strong>', false)->assertSee('Di luar Orderia');
        $this->assertStringContainsString('"Sales A",1,1,5,100,0,0,0.00', $this->get('/reports/export.csv?tab=chats')->assertOk()->streamedContent());
        $this->actingAs($s->sales)->get('/reports?tab=chats')->assertOk()->assertSee('Chat kau')->assertSee('<strong>Sales A</strong>', false)->assertDontSee('<strong>Admin A</strong>', false)->assertDontSee('Di luar Orderia');
        $this->assertStringNotContainsString('Admin A', $this->get('/reports/export.csv?tab=chats')->streamedContent());
        $this->actingAs($s->store)->get('/reports?tab=chats')->assertForbidden();
    }

    public function test_kedai_lain_tak_bercampur_dan_tab_hanya_bila_ada_chat(): void
    {
        $a = $this->ready();
        $c = $this->chat();
        $this->say($c, 'buyer', '2027-03-09 10:00');
        $this->say($c, 'shop', '2027-03-09 10:05', $a->sales);
        $b = $this->shop('B', 50);
        $this->bought($b, '60111111111', '2027-03-09 11:00');
        $this->actingAs($b->admin)->get('/reports')->assertDontSee('tab=chats', false);
        $this->get('/reports?tab=chats')->assertOk()->assertSee('data-pilih-graf="sales"', false);
        $this->in($a->team);
        $this->assertSame([1, 0], [$this->read()->total()->chats, $this->read()->total()->orders]);
        $this->actingAs($a->admin)->get('/reports?tab=chats&range=today')->assertOk()->assertSee('Tiada chat dijawab dalam tempoh ni');
        $this->get('/reports?tab=chats&from=2026-04-01&to=2027-03-10')->assertOk();
    }

    public function test_tempoh_dalam_ayat(): void
    {
        $this->assertSame(['-', '1 minit', '59 minit', '1 jam', '3 jam 20 min', '12 jam', '2 hari'], array_map(ChatReport::took(...), [null, 5, 3540, 3600, 12000, 43000, 172800]));
    }
}
