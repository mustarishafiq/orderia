<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Seller;
use App\Models\User;
use App\Support\TwoStep;
use Tests\TestCase;

class TwoStepTest extends TestCase
{
    /** Hidupkan melalui halaman sebenar. @return list<string> kod simpanan */
    private function hidup(User $u): array
    {
        $this->actingAs($u)->get('/account/two-step')->assertOk()->assertSee('otpauth://totp/', false);
        $k = session('two.new');
        $this->post('/account/two-step', ['code' => TwoStep::code($k, TwoStep::now()), 'current' => 'rahsia123'])->assertRedirect('/account/two-step')->assertSessionHasNoErrors();
        $kod = session('codes');
        $u->refresh();
        $this->travel(31)->seconds();

        return $kod;
    }

    private function keluar(): void
    {
        $this->post('/logout');
        $this->assertGuest();
    }

    private function sandi(User $u)
    {
        return $this->post('/login', ['email' => $u->email, 'password' => 'rahsia123']);
    }

    private function kod(User $u): string
    {
        return TwoStep::code($u->two_secret, TwoStep::now());
    }

    public function test_kod_ikut_piawaian_rfc_6238(): void
    {
        // Kunci "12345678901234567890" dan jawapan 8 digit dalam lampiran B; kami guna 6 digit terakhir.
        $k = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $t => $kod) {
            $this->assertSame($kod, TwoStep::code($k, intdiv($t, 30)));
        }
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', TwoStep::secret());
    }

    public function test_hidupkan_dan_log_masuk_dengan_kod(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->get('/account/two-step')->assertSee('otpauth://totp/', false)->assertSee('<svg', false);
        $this->post('/account/two-step', ['code' => '000000', 'current' => 'rahsia123'])->assertSessionHasErrors('code');
        $this->post('/account/two-step', ['code' => TwoStep::code(session('two.new'), TwoStep::now()), 'current' => 'salah'])->assertSessionHasErrors('current');
        $this->assertNull($s->admin->fresh()->two_at);
        $kod = $this->hidup($s->admin);
        $this->assertCount(8, array_unique($kod));
        $this->get('/account/two-step')->assertSee($kod[0])->assertSee($kod[7]);
        // Kod ditunjuk sekali sahaja.
        $this->get('/account/two-step')->assertSee('Akaun kau dilindungi')->assertDontSee('otpauth')->assertDontSee($kod[0]);
        $this->keluar();
        $this->get('/orders');
        $this->sandi($s->admin)->assertRedirect('/login/code');
        $this->assertGuest();
        $this->get('/')->assertRedirect('/login');
        $this->get('/login/code')->assertOk()->assertSee('one-time-code');
        $this->post('/login/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $c = $this->kod($s->admin);
        $this->post('/login/code', ['code' => substr($c, 0, 3).' '.substr($c, 3)])->assertRedirect();
        $this->assertAuthenticatedAs($s->admin);
        // Kod yang sama tak boleh diguna sekali lagi.
        $this->keluar();
        $this->sandi($s->admin);
        $this->post('/login/code', ['code' => $c])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_kod_simpanan_sekali_guna(): void
    {
        $s = $this->shop();
        $kod = $this->hidup($s->sales);
        $this->keluar();
        $this->sandi($s->sales);
        $this->get('/login/code?backup=1')->assertSee('Kod simpanan');
        $this->post('/login/code', ['code' => strtoupper(str_replace('-', ' ', $kod[2])), 'backup' => 1])->assertRedirect('/account/two-step')->assertSessionHas('ok', 'Kau guna satu kod simpanan. Tinggal 7 lagi.');
        $this->assertAuthenticatedAs($s->sales);
        $this->keluar();
        $this->sandi($s->sales);
        $this->post('/login/code', ['code' => $kod[2], 'backup' => 1])->assertSessionHasErrors('code');
        $this->post('/login/code', ['code' => '-', 'backup' => 1])->assertSessionHasErrors('code');
        $this->assertGuest();
        // Set baru membatalkan yang lama.
        $this->actingAs($s->sales->fresh())->put('/account/two-step', ['current' => 'salah'])->assertSessionHasErrors('current');
        $this->put('/account/two-step', ['current' => 'rahsia123'])->assertSessionHas('codes');
        $this->assertNull(TwoStep::use($s->sales, $kod[0]));
        $this->in($s->team);
        $this->assertSame(['on', 'backup', 'codes'], Activity::orderBy('id')->pluck('kind')->all());
    }

    public function test_tekaan_dihadkan_dan_langkah_pertama_luput(): void
    {
        $s = $this->shop();
        $this->hidup($s->admin);
        $this->keluar();
        $this->sandi($s->admin);
        foreach (range(1, 8) as $i) {
            $this->post('/login/code', ['code' => '000000'])->assertSessionHasErrors('code');
        }
        // Peranti lain dengan kata laluan betul pun kena had yang sama, walaupun kodnya betul.
        $this->flushSession();
        $this->sandi($s->admin);
        $this->post('/login/code', ['code' => $this->kod($s->admin)])->assertSessionHasErrors(['code' => 'Terlalu banyak kod salah. Cuba lagi dalam 15 minit.']);
        $this->assertGuest();
        $this->in($s->team);
        $this->assertSame(1, Activity::where('kind', 'paused')->count());
        $this->travel(16)->minutes();
        $this->post('/login/code', ['code' => $this->kod($s->admin)])->assertRedirect('/login');
        $this->sandi($s->admin);
        $this->post('/login/code', ['code' => $this->kod($s->admin)])->assertRedirect('/');
        $this->assertAuthenticatedAs($s->admin);
    }

    public function test_tukar_kata_laluan_atau_akaun_ditutup_batalkan_langkah_pertama(): void
    {
        $s = $this->shop();
        $this->hidup($s->sales);
        $this->keluar();
        $this->sandi($s->sales);
        $s->sales->update(['password' => 'lainlagi1']);
        $this->post('/login/code', ['code' => $this->kod($s->sales)])->assertRedirect('/login');
        $this->post('/login', ['email' => $s->sales->email, 'password' => 'lainlagi1'])->assertRedirect('/login/code');
        $s->sales->update(['active' => false]);
        $this->post('/login/code', ['code' => $this->kod($s->sales)])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_pautan_jemputan_tak_melangkau_kod(): void
    {
        $s = $this->shop();
        $this->hidup($s->store);
        $url = $s->store->newInvite();
        $this->keluar();
        $this->post($url, ['email' => $s->store->email, 'password' => 'katabaru1'])->assertRedirect('/login/code');
        $this->assertGuest();
        $this->post('/login/code', ['code' => $this->kod($s->store->fresh())])->assertRedirect('/');
        $this->assertAuthenticatedAs($s->store);
    }

    public function test_peranti_lain_mesti_masuk_semula(): void
    {
        $s = $this->shop();
        $lama = $s->admin->password;
        $this->hidup($s->admin);
        $this->assertNotSame($lama, $s->admin->password);
        $this->get('/')->assertOk();
        // Sesi lama membawa hash kata laluan yang lama.
        $this->withSession(['password_hash_web' => $lama])->get('/')->assertRedirect('/login');
        $this->in($s->team);
        $this->assertSame(['two.on'], Activity::all()->map(fn ($a) => "$a->type.$a->kind")->all());
    }

    public function test_admin_mewajibkan_untuk_semua_staf(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin)->put('/settings/two-step', ['two' => 1])->assertRedirect('/account/two-step');
        $this->assertFalse(TwoStep::must($s->admin->fresh()));
        $this->hidup($s->admin);
        $this->put('/settings/two-step', ['two' => 1])->assertSessionHasNoErrors();
        $this->delete('/account/two-step', ['current' => 'rahsia123'])->assertSessionHasErrors('current');
        $this->get('/settings')->assertSee('1 daripada 3 staf');
        $this->actingAs($s->sales->fresh())->get('/orders')->assertRedirect('/account/two-step');
        $this->getJson('/alerts')->assertStatus(423);
        $this->post('/orders', $this->form(['qty' => [$s->p->id => 1]]))->assertRedirect('/account/two-step');
        $this->get('/account/two-step')->assertOk()->assertSee('Kedai kau minta semua orang');
        $this->hidup($s->sales);
        $this->get('/orders')->assertOk();
        // Simpan tetapan lain tak mematikannya.
        $this->actingAs($s->admin->fresh())->put('/settings', ['name' => 'Kedai A', 'couriers' => ['jt'], 'fee' => ['jt' => '9']]);
        $this->assertTrue($s->team->fresh()->settings['two']);
        $this->put('/settings/two-step', [])->assertSessionHasNoErrors();
        $this->actingAs($s->store->fresh())->get('/orders')->assertOk();
    }

    public function test_admin_tolong_staf_yang_hilang_telefon(): void
    {
        $s = $this->shop();
        $b = $this->shop('B');
        $this->hidup($s->sales);
        $this->hidup($b->sales);
        $u = "/settings/staff/{$s->sales->id}/two-step";
        $this->actingAs($s->store)->delete($u, ['current' => 'rahsia123'])->assertForbidden();
        $this->actingAs($s->admin)->get('/settings')->assertSee('Telefon mereka hilang?');
        $this->delete($u, ['current' => 'salah'])->assertSessionHasErrors('current');
        $this->delete("/settings/staff/{$b->sales->id}/two-step", ['current' => 'rahsia123'])->assertNotFound();
        $this->delete($u, ['current' => 'rahsia123'])->assertSessionHasNoErrors();
        $this->assertNull($s->sales->fresh()->two_at);
        $this->assertNull($s->sales->fresh()->two_secret);
        $this->get('/activity')->assertSee('Log masuk dua langkah dimatikan')->assertSee('Sales A');
        $this->keluar();
        $this->sandi($s->sales)->assertRedirect('/');
        $this->assertNotNull($b->sales->fresh()->two_at);
    }

    public function test_ejen_boleh_guna_tapi_tak_diwajibkan(): void
    {
        $s = $this->shop();
        $a = User::create(['team_id' => $s->team->id, 'name' => 'Ejen', 'role' => 'agent', 'email' => 'ejen@contoh.test', 'password' => 'rahsia123']);
        $j = Seller::create(['user_id' => $a->id, 'name' => 'Ejen', 'com_kind' => 'percent', 'com_value' => 500, 'active' => true]);
        $s->team->update(['settings' => ['two' => true]]);
        $this->actingAs($a)->get('/')->assertOk();
        $this->hidup($a);
        $s->team->update(['settings' => []]);
        $this->actingAs($s->admin->fresh())->get("/commission/$j->id")->assertSee('Telefon mereka hilang?');
        $this->delete("/settings/staff/$a->id/two-step", ['current' => 'rahsia123'])->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->two_at);
    }

    public function test_rahsia_disulitkan_dan_arahan_server(): void
    {
        $s = $this->shop();
        $kod = $this->hidup($s->admin);
        $raw = json_encode(User::toBase()->find($s->admin->id)).json_encode(Activity::withoutGlobalScopes()->toBase()->get());
        $this->assertStringNotContainsString($s->admin->two_secret, $raw);
        $this->assertStringNotContainsString($kod[0], $raw);
        $this->assertArrayNotHasKey('two_secret', $s->admin->toArray());
        $this->artisan('orderia:two-step-off', ['email' => 'tiada@contoh.test'])->assertFailed();
        $this->artisan('orderia:two-step-off', ['email' => strtoupper($s->admin->email)])->assertSuccessful();
        $this->artisan('orderia:two-step-off', ['email' => $s->admin->email])->assertFailed();
        $this->keluar();
        $this->sandi($s->admin)->assertRedirect('/');
    }
}
