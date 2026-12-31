<?php

namespace Tests\Feature;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\User;
use App\Models\WhatsAppLink;
use App\Support\ChatDesk;
use App\Support\ChatShare;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatShareTest extends TestCase
{
    /** Kedai dengan WhatsApp mod cuba, jadi menghantar tak perlu internet. */
    private function ready(string $n = 'A'): object
    {
        Http::preventStrayRequests();
        $s = $this->shop($n);
        WhatsAppLink::create(['phone_id' => '0', 'account_id' => '0', 'token' => 'demo', 'secret' => 'demo', 'hook' => "hook$n", 'verify' => 'x', 'demo' => true]);

        return $s;
    }

    /** Pembeli baru yang menunggu jawapan. */
    private function ask(string $phone, string $name = 'Siti'): Chat
    {
        $c = Chat::firstOrCreate(['wa' => '0', 'phone' => $phone], ['name' => $name]);
        ChatMessage::create(['chat_id' => $c->id, 'from' => 'buyer', 'kind' => 'text', 'text' => "Hai $phone", 'sent_at' => now()->subMinute()]);
        ChatDesk::settle($c);

        return $c->refresh();
    }

    private function answer(User $u, Chat $c)
    {
        return $this->actingAs($u)->postJson(route('chats.reply', $c), ['text' => 'Ya', 'token' => uniqid()])->assertOk();
    }

    public function test_siapa_jawab_dulu_dia_yang_urus(): void
    {
        $s = $this->ready();
        $c = $this->ask('60111111111');
        $this->assertNull($c->user_id);
        $this->answer($s->sales, $c);
        $this->answer($s->admin, $c);
        $this->assertSame($s->sales->id, $c->refresh()->user_id);
        $this->actingAs($s->admin)->get(route('chats.show', $c))->assertOk()->assertSee('Sales urus chat ni')->assertSee('Ambil alih');
        $this->actingAs($s->sales)->get(route('chats.show', $c))->assertDontSee('Ambil alih')->assertSee('Admin sedang buka chat ni');
    }

    public function test_serah_ambil_dan_lepaskan(): void
    {
        $s = $this->ready();
        $c = $this->ask('60111111111');
        $give = fn (User $by, $to) => $this->actingAs($by)->postJson(route('chats.hold', $c), ['user' => $to]);
        $give($s->admin, $s->sales->id)->assertOk();
        $this->assertNotNull($c->refresh()->given_at);
        $this->actingAs($s->sales)->get(route('chats', ['show' => 'mine']))->assertSee('Siti')->assertSee('Chat diberi kepada kau');
        $this->get(route('chats.show', $c))->assertSee('Admin A beri chat ni kepada Sales A');
        $this->assertNull($c->refresh()->given_at);
        $give($s->sales, null)->assertOk();
        $this->assertNull($c->refresh()->user_id);
        // Stor tak jawab chat, dan orang kedai lain tak boleh dipilih.
        $give($s->admin, $s->store->id)->assertStatus(422);
        $t = $this->shop('B');
        $this->in($s->team);
        $give($s->admin, $t->sales->id)->assertStatus(422);
        $this->actingAs($t->sales)->postJson(route('chats.hold', $c->id), ['user' => $t->sales->id])->assertNotFound();
        $this->actingAs($s->store)->postJson(route('chats.hold', $c->id), ['user' => $s->sales->id])->assertForbidden();
        // Berita serahan tak mengubah senarai dan tak dikira jawapan.
        $this->in($s->team);
        $this->assertNotNull($c->refresh()->waiting_at);
        $this->assertSame('buyer', $c->last->from);
    }

    public function test_nota_hanya_untuk_staf_dan_boleh_serah_sekali(): void
    {
        $s = $this->ready();
        $c = $this->ask('60111111111');
        $d = ['note' => 'Janji ganti balang', 'user' => $s->sales->id, 'token' => 'satu'];
        $this->actingAs($s->admin)->postJson(route('chats.note', $c), $d)->assertOk();
        $this->postJson(route('chats.note', $c), $d)->assertOk();
        $n = ChatMessage::where('from', 'note')->sole();
        $this->assertSame($s->sales->id, $c->refresh()->user_id);
        $this->assertNotNull($c->waiting_at);
        ChatDesk::settle($c);
        $this->assertSame('buyer', $c->refresh()->last->from);
        $this->actingAs($s->sales)->get(route('chats.show', $c))->assertSee('Janji ganti balang');
        $this->deleteJson(route('chats.unnote', [$c, $n]))->assertForbidden();
        // Mesej sebenar tak boleh dibuang melalui jalan nota.
        $this->actingAs($s->admin)->deleteJson(route('chats.unnote', [$c, ChatMessage::where('from', 'buyer')->first()]))->assertNotFound();
        $this->deleteJson(route('chats.unnote', [$c, $n]))->assertOk();
        $this->assertSame(0, ChatMessage::where('from', 'note')->count());
    }

    public function test_chat_baru_dibahagi_sama_rata(): void
    {
        $s = $this->ready();
        $lama = $this->ask('60110000000');
        $this->actingAs($s->sales)->put(route('chats.staff'), ['staff' => [$s->sales->id]])->assertForbidden();
        $this->actingAs($s->admin)->put(route('chats.staff'), ['staff' => [$s->store->id]])->assertSessionHasErrors();
        $this->put(route('chats.staff'), ['staff' => [$s->admin->id, $s->sales->id]])->assertSessionHasNoErrors();
        $this->in($s->team);
        $this->assertNotNull($lama->refresh()->user_id);
        foreach (range(1, 5) as $i) {
            $this->ask("6011000000$i");
        }
        $this->assertSame([3, 3], [Chat::where('user_id', $s->admin->id)->count(), Chat::where('user_id', $s->sales->id)->count()]);
        // Pembeli lama kekal dengan orang yang sama.
        $c = Chat::where('user_id', $s->sales->id)->first();
        $this->answer($s->sales, $c);
        $this->ask($c->phone);
        $this->assertSame($s->sales->id, $c->refresh()->user_id);
        // Staf berhenti: chatnya lepas, dan tak dapat yang baru.
        $s->sales->update(['active' => false]);
        $this->assertSame(0, Chat::where('user_id', $s->sales->id)->count());
        $this->assertSame($s->admin->id, $this->ask('60119999999')->user_id);
    }

    public function test_tapis_ikut_pemegang(): void
    {
        $s = $this->ready();
        $a = $this->ask('60111111111', 'Pembeli Satu');
        $this->ask('60122222222', 'Pembeli Dua');
        ChatShare::give($a, $s->sales, null);
        $this->actingAs($s->admin)->get(route('chats', ['show' => 'mine', 'who' => $s->sales->id]))->assertSee('Pembeli Satu')->assertDontSee('Pembeli Dua');
        $this->get(route('chats', ['show' => 'mine', 'who' => 'none']))->assertSee('Pembeli Dua')->assertDontSee('Pembeli Satu');
        $this->get(route('chats', ['show' => 'mine']))->assertDontSee('Pembeli Satu')->assertSee('Kau tiada chat');
    }

    public function test_kedai_seorang_tak_nampak_agihan(): void
    {
        $s = $this->ready();
        $c = $this->ask('60111111111');
        $s->sales->update(['active' => false]);
        $this->actingAs($s->admin)->get(route('chats.show', $c))->assertOk()->assertDontSee('p-agih')->assertDontSee('Diurus oleh')->assertSee('p-nota');
    }
}
