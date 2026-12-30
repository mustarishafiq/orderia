<?php

namespace Tests\Feature;

use App\Mail\SubMail;
use App\Models\BillingLink;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Platform;
use App\Models\Shopfront;
use App\Models\SubBill;
use App\Models\Team;
use App\Models\User;
use App\Support\BillDesk;
use App\Support\Pay\Billplz;
use App\Support\Pay\Fact;
use App\Support\Sub;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        config(['services.payments.demo' => false]);
        URL::forceRootUrl('https://orderia.test');
        URL::forceScheme('https');
        $this->withoutMiddleware(ThrottleRequests::class);
        Carbon::setTestNow('2027-03-10 10:00');
    }

    private function hidup(array $x = []): void
    {
        Platform::mine()->update($x + ['on' => true, 'trial_days' => 14, 'grace_days' => 7]);
    }

    /** Kedai yang mendaftar selepas langganan dihidupkan. */
    private function baru(string $n = 'B', ?string $tamat = '2027-03-25'): object
    {
        $s = $this->shop($n);
        $s->team->update(['sub' => 'plan', 'trial_ends_at' => $tamat]);

        return $s;
    }

    private function pemilik(): object
    {
        $s = $this->shop('P');
        $this->artisan('orderia:owner', ['email' => $s->admin->email])->assertSuccessful();
        $s->admin->refresh();

        return $s;
    }

    private function pelan(string $n): Plan
    {
        return Plan::where('name', $n)->sole();
    }

    private function rekod(object $s, string $pelan, int $bulan = 1): SubBill
    {
        $p = $this->pelan($pelan);

        return BillDesk::record($s->team, $s->admin, $p, $bulan, $p->price($bulan) ?? $p->month * $bulan, 'bank', null);
    }

    private function sub(object $s): Sub
    {
        return Sub::of($s->team->fresh());
    }

    private function akaun(array $x = []): BillingLink
    {
        return BillingLink::create($x + ['kind' => 'billplz', 'account' => 'kol1', 'secret' => 'rahsia', 'sign' => 'kunci-ujian', 'hook' => Str::lower(Str::random(40))]);
    }

    private function billplz(): void
    {
        $n = 0;
        $bil = [];
        Http::fake(function (Request $r) use (&$n, &$bil) {
            if ($r->method() === 'POST') {
                $id = 'bil'.(++$n);

                return Http::response($bil[$id] = ['id' => $id, 'collection_id' => 'kol1', 'paid' => false, 'state' => 'due', 'amount' => (int) $r['amount'], 'paid_amount' => 0, 'url' => "https://www.billplz.com/bills/$id"]);
            }
            $id = Str::afterLast(parse_url($r->url(), PHP_URL_PATH), '/');

            return isset($bil[$id]) ? Http::response($bil[$id]) : Http::response(['error' => ['message' => 'Not found']], 404);
        });
    }

    private function berita(BillingLink $l, string $id, int $amaun, array $x = [])
    {
        $d = ['id' => $id, 'collection_id' => 'kol1', 'paid' => 'true', 'state' => 'paid', 'amount' => (string) $amaun, 'paid_amount' => (string) $amaun, 'due_at' => '2027-3-11', 'email' => '', 'mobile' => '', 'name' => 'A', 'url' => "https://www.billplz.com/bills/$id", 'paid_at' => '2027-03-10 09:59:00 +0800'];
        $d['x_signature'] = hash_hmac('sha256', Billplz::source($d), 'kunci-ujian');

        return $this->call('POST', "/webhooks/billing/$l->hook", [], [], [], ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], http_build_query($x + $d));
    }

    public function test_dimatikan_bermaksud_semua_percuma_dan_tiada_halaman_harga(): void
    {
        $s = $this->baru('B', '2027-01-01');
        $this->assertSame('free', $this->sub($s)->state);
        $this->get('/pricing')->assertNotFound();
        $this->get('/register')->assertOk()->assertDontSee('Percuma 14 hari');
        $this->actingAs($s->admin)->get('/billing')->assertOk()->assertSee('Percuma tanpa had')->assertDontSee('Lite');
        $this->get('/billing/checkout?plan='.$this->pelan('Lite')->id)->assertNotFound();
        $this->get('/settings')->assertOk()->assertDontSee('Pelan kau');
        $this->post('/orders', $this->form(['qty' => [$s->p->id => 1]]))->assertSessionHasNoErrors();
    }

    public function test_daftar_selepas_dihidupkan_dapat_tempoh_percuma_dan_kedai_lama_kekal_percuma(): void
    {
        $lama = $this->shop('A');
        $this->hidup();
        $plus = $this->pelan('Plus');
        $this->get('/pricing')->assertOk()->assertSee('Lite')->assertSee('RM129.00')->assertSee('RM1,290.00')->assertSee('Cuba percuma 14 hari');
        $this->get("/register?plan=$plus->id")->assertOk()->assertSee('Kau pilih pelan Plus');
        $this->post('/register', ['team' => 'Kedai Baru', 'name' => 'Ali', 'email' => 'ali@contoh.test', 'phone' => '012-345 6789', 'password' => 'rahsia123', 'password_confirmation' => 'rahsia123', 'plan' => $plus->id, 'operator' => 1, 'sub' => 'free'])->assertSessionHasNoErrors()->assertRedirect();
        $t = Team::where('name', 'Kedai Baru')->sole();
        $this->assertSame(['plan', '2027-03-25 00:00', $plus->id, '60123456789'], [$t->sub, $t->trial_ends_at->format('Y-m-d H:i'), $t->wants_plan_id, $t->phone]);
        $this->assertFalse((bool) User::where('email', 'ali@contoh.test')->sole()->operator);
        $x = Sub::of($t);
        $this->assertSame(['trial', 15, '24', null], [$x->state, $x->days(), Sub::last($x->end)->format('d'), $x->plan]);
        $this->assertSame('free', $this->sub($lama)->state);
        $this->get('/')->assertOk()->assertDontSee('hari percuma');
        Carbon::setTestNow('2027-03-21 09:00');
        $this->get('/')->assertOk()->assertSee('Tinggal 4 hari percuma');
    }

    public function test_tamat_boleh_baca_dan_muat_turun_tapi_tak_boleh_ubah(): void
    {
        $this->hidup();
        $s = $this->baru();
        $o = $this->order($s);
        Carbon::setTestNow('2027-03-24 23:59');
        $this->assertSame('trial', $this->sub($s)->state);
        Carbon::setTestNow('2027-03-25 00:01');
        $this->assertSame('locked', $this->sub($s)->state);
        $this->actingAs($s->admin);
        foreach (['/', '/orders?tab=all', "/orders/$o->id", '/orders/export.csv', '/products', '/reports', '/settings', '/billing', '/account'] as $u) {
            $this->get($u)->assertOk();
        }
        $this->get('/orders')->assertSee('Baca saja')->assertSee('Lihat pelan');
        $this->post('/orders', $this->form(['qty' => [$s->p->id => 1]]))->assertRedirect('/billing')->assertSessionHasErrors('plan');
        $this->put(route('orders.update', $o), $this->form())->assertRedirect('/billing');
        $this->postJson(route('orders.cancel', $o))->assertStatus(423);
        $this->in($s->team);
        $this->assertSame([1, 'new'], [Order::count(), $o->fresh()->status]);
        $this->actingAs($s->sales)->from('/orders')->post(route('orders.cancel', $o))->assertRedirect('/orders')->assertSessionHasErrors('plan');
        $this->get('/orders')->assertSee('Minta admin kedai')->assertDontSee('Lihat pelan');
        $this->get('/billing')->assertForbidden();
        $this->post('/logout')->assertRedirect();
    }

    public function test_kedai_online_tutup_dan_marketplace_berhenti_bila_tamat(): void
    {
        $this->hidup();
        $s = $this->baru();
        $f = Shopfront::create(['slug' => 'kedai-b', 'open' => true, 'cod' => true, 'pickup' => true]);
        MarketShop::create(['market' => 'shopee', 'ext' => '9', 'claim' => 'shopee:9', 'name' => 'S', 'access_token' => 'a', 'refresh_token' => 'b', 'access_expires_at' => now()->addYear(), 'refresh_expires_at' => now()->addYear(), 'demo' => true]);
        $this->get('/s/kedai-b')->assertOk();
        Carbon::setTestNow('2027-03-26 10:00');
        $this->assertTrue(Sub::shut($s->team->id));
        $this->post('/s/kedai-b/cart', ['id' => $s->p->id, 'qty' => 1])->assertNotFound();
        $this->get('/s/kedai-b')->assertNotFound();
        $this->assertTrue($f->fresh()->open);
        // Kalau penyegerakan tak dilangkau, permintaan keluar akan gagalkan ujian ni.
        $this->artisan('market:sync')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_bayar_online_dari_mula_sampai_resit(): void
    {
        $this->hidup();
        $s = $this->baru();
        $l = $this->akaun();
        $this->billplz();
        $p = $this->pelan('Lite');
        $this->actingAs($s->admin)->get('/billing')->assertOk()->assertSee('Pilih Lite');
        $this->get("/billing/checkout?plan=$p->id&months=1")->assertOk()->assertSee('RM49.00')->assertSee('Bayar sekarang')->assertSee('24 Apr');
        $this->get("/billing/checkout?plan=$p->id&months=3")->assertNotFound();
        $this->post('/billing/checkout', ['plan' => $p->id, 'months' => 1])->assertRedirect('https://www.billplz.com/bills/bil1');
        $this->post('/billing/checkout', ['plan' => $p->id, 'months' => 1])->assertRedirect('https://www.billplz.com/bills/bil1');
        $b = SubBill::sole();
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['amount'] === 4900 && $r['redirect_url'] === "https://orderia.test/billing/$b->id" && $r['callback_url'] === "https://orderia.test/webhooks/billing/$l->hook");
        $this->get("/billing/$b->id")->assertRedirect('/billing');
        $this->get('/billing')->assertSee('Menyemak bayaran')->assertHeader('Refresh');

        $this->berita($l, 'bil1', 4900, ['amount' => '1'])->assertUnauthorized();
        $this->berita($l, 'bil99', 4900)->assertOk();
        $this->assertSame('trial', $this->sub($s)->state);
        $this->berita($l, 'bil1', 4900)->assertOk();
        $this->berita($l, 'bil1', 4900)->assertOk();
        $b->refresh();
        // Baki percuma sampai 24 Mac tak hilang.
        $this->assertSame(['paid', 1, '2027-04-25'], [$b->status, $b->number, $b->until_at->format('Y-m-d')]);
        $this->assertSame('active', $this->sub($s)->state);
        $this->assertSame(1, Platform::mine()->receipts);
        Mail::assertSent(SubMail::class, 1);
        $this->get("/billing/$b->id")->assertRedirect('/billing')->assertSessionHas('ok');
        $this->get("/billing/$b->id/receipt")->assertOk()->assertSee('OR-000001')->assertSee('RM49.00')->assertSee('Kedai B');

        $lain = $this->baru('C');
        $this->actingAs($lain->admin)->get("/billing/$b->id/receipt")->assertNotFound();
        $this->get("/billing/$b->id")->assertNotFound();
        $this->get('/billing')->assertOk()->assertDontSee('OR-000001')->assertSee('Belum ada bayaran');
    }

    public function test_sambung_naik_dan_turun_pelan(): void
    {
        $this->hidup();
        $s = $this->baru('B', '2027-03-10');
        $a = $this->rekod($s, 'Plus');
        $this->assertSame(['2027-03-10', '2027-04-11'], [$a->from_at->format('Y-m-d'), $a->until_at->format('Y-m-d')]);
        // Sambung awal menyambung hujung tempoh.
        $b = $this->rekod($s, 'Plus');
        $this->assertSame(['2027-04-11', '2027-05-11'], [$b->from_at->format('Y-m-d'), $b->until_at->format('Y-m-d')]);
        // Turun pelan bermula selepas semua yang dah dibayar.
        $c = $this->rekod($s, 'Lite');
        $this->assertSame('2027-05-11', $c->from_at->format('Y-m-d'));
        $this->assertSame('Plus', $this->sub($s)->plan->name);
        Carbon::setTestNow('2027-05-12 10:00');
        $this->assertSame('Lite', $this->sub($s)->plan->name);

        $t = $this->baru('C', '2027-05-12');
        $this->rekod($t, 'Lite');
        Carbon::setTestNow('2027-05-27 10:00');
        // Separuh bulan Lite berbaki, kira-kira RM25, bersamaan 2 hari Max.
        $m = $this->rekod($t, 'Max');
        $this->assertSame(['2027-05-27', '2027-06-30', 2], [$m->from_at->format('Y-m-d'), $m->until_at->format('Y-m-d'), $m->extra_days]);
        $x = $this->sub($t);
        $this->assertSame(['Max', 1], [$x->plan->name, $x->live->count()]);
    }

    public function test_tangguh_hanya_untuk_yang_pernah_bayar(): void
    {
        $this->hidup();
        $s = $this->baru('B', '2027-03-10');
        $this->rekod($s, 'Lite');
        Carbon::setTestNow('2027-04-11 00:01');
        $x = $this->sub($s);
        $this->assertSame(['grace', '2027-04-18'], [$x->state, $x->lock->format('Y-m-d')]);
        $this->actingAs($s->admin)->post('/orders', $this->form(['qty' => [$s->p->id => 1]]))->assertSessionHasNoErrors();
        $this->get('/orders')->assertSee('Pelan kau dah tamat');
        Carbon::setTestNow('2027-04-18 00:01');
        $this->assertSame('locked', $this->sub($s)->state);
        $this->rekod($s, 'Lite');
        $this->assertSame('active', $this->sub($s)->state);
    }

    public function test_had_staf_kedai_dan_pelan_terlalu_kecil(): void
    {
        $this->hidup();
        $s = $this->baru('B', '2027-03-10');
        $lite = $this->pelan('Lite');
        $this->rekod($s, 'Lite');
        $this->actingAs($s->admin)->post('/settings/staff', $d = ['name' => 'Baru', 'role' => 'sales', 'email' => 'baru@contoh.test'])->assertSessionHasErrors('staff');
        $lite->update(['staff' => 4]);
        $this->post('/settings/staff', $d)->assertSessionHasNoErrors();
        $lite->update(['staff' => 3]);
        $this->get('/billing')->assertSee('Ada 4 akaun staf');
        $this->get("/billing/checkout?plan=$lite->id&months=1")->assertRedirect('/billing')->assertSessionHasErrors('plan');
        // Order tak pernah ditahan.
        $lite->update(['orders' => 1]);
        $this->in($s->team);
        $this->order($s);
        $this->order($s);
        $this->post('/orders', $this->form(['qty' => [$s->p->id => 1]]))->assertSessionHasNoErrors();
        $this->get('/')->assertSee('Order kau dah lebih had pelan Lite');
    }

    public function test_jumlah_lain_tak_memberi_tempoh_sampai_pemilik_putuskan(): void
    {
        $this->hidup();
        $o = $this->pemilik();
        $s = $this->baru('B', '2027-03-10');
        $l = $this->akaun();
        $p = $this->pelan('Lite');
        $b = SubBill::create(['team_id' => $s->team->id, 'plan_id' => $p->id, 'plan_name' => 'Lite', 'months' => 1, 'amount' => 4900, 'billing_link_id' => $l->id, 'ref' => 'x1']);
        BillDesk::settle($b, new Fact('x1', paid: true, amount: 100, test: false));
        $this->assertSame(['amount', null], [$b->fresh()->problem, $b->fresh()->until_at]);
        $this->assertSame('locked', $this->sub($s)->state);
        $this->actingAs($s->admin)->get('/billing')->assertSee('Jumlahnya tak sama');
        $this->post("/owner/payments/$b->id/settle", ['do' => 'accept'])->assertForbidden();
        $this->actingAs($o->admin)->get('/owner/payments')->assertOk()->assertSee('Kedai B bayar jumlah yang tak sama');
        $this->post("/owner/payments/$b->id/settle", ['do' => 'accept'])->assertSessionHas('ok');
        $this->post("/owner/payments/$b->id/settle", ['do' => 'accept']);
        $this->assertSame('active', $this->sub($s)->state);
        $this->assertSame(1, Platform::mine()->receipts);
    }

    public function test_ruang_pemilik_hanya_untuk_pemilik(): void
    {
        $this->hidup();
        $s = $this->baru();
        $o = $this->pemilik();
        $ru = ['/owner', "/owner/shops/{$s->team->id}", '/owner/payments', '/owner/plans', '/owner/settings', '/owner/payments/export.csv'];
        foreach ([$s->admin, $s->sales, $o->sales] as $u) {
            $this->actingAs($u);
            foreach ($ru as $x) {
                $this->get($x)->assertForbidden();
            }
            $this->post('/owner/settings/power')->assertForbidden();
        }
        // Tiada borang yang boleh melantik pemilik.
        $this->actingAs($s->admin)->put(route('staff.update', $s->sales), ['name' => 'X', 'role' => 'admin', 'email' => $s->sales->email, 'active' => 1, 'operator' => 1]);
        $this->assertFalse((bool) $s->sales->fresh()->operator);
        $this->actingAs($o->admin);
        foreach ($ru as $x) {
            $this->get($x)->assertOk();
        }
        $this->get('/owner?tab=trial&search=Kedai')->assertSee('admin.b@contoh.test')->assertDontSee('admin.p@contoh.test');
        $this->get('/owner?tab=free')->assertSee('admin.p@contoh.test')->assertDontSee('admin.b@contoh.test');
        $or = $this->order($s);
        $this->get("/orders/$or->id")->assertNotFound();
        $this->artisan('orderia:owner', ['email' => $s->store->email])->assertFailed();
    }

    public function test_pemilik_rekod_pindahan_beri_percuma_dan_gantung(): void
    {
        $this->hidup();
        $s = $this->baru('B', '2027-03-10');
        $o = $this->pemilik();
        $u = "/owner/shops/{$s->team->id}";
        $lite = $this->pelan('Lite');
        $this->actingAs($o->admin)->post("$u/payments", ['plan' => $lite->id, 'months' => 2, 'how' => 'bank'])->assertSessionHasErrors('amount');
        $this->post("$u/payments", ['plan' => $lite->id, 'months' => 2, 'how' => 'bank', 'amount' => '98', 'note' => 'FT1'])->assertSessionHas('ok');
        $this->post("$u/payments", ['plan' => $lite->id, 'months' => 1, 'how' => 'gift'])->assertSessionHas('ok');
        $this->assertSame([[1, 9800], [null, 0]], SubBill::withoutGlobalScope('team')->orderBy('id')->get()->map(fn ($b) => [$b->number, $b->amount])->all());
        Mail::assertSent(SubMail::class, 1);
        $this->get('/owner')->assertOk()->assertSee('RM49.00');
        $this->get($u)->assertOk()->assertSee('FT1')->assertSee('Masa percuma');
        $this->put("$u/terms", ['sub' => 'free'])->assertSessionHas('ok');
        $this->assertSame('free', $this->sub($s)->state);
        $this->put("$u/terms", ['sub' => 'plan', 'trial' => '2027-03-20']);
        $this->assertSame('2027-03-21', $s->team->fresh()->trial_ends_at->format('Y-m-d'));

        $this->post("/owner/shops/{$o->team->id}/pause")->assertNotFound();
        $this->post("$u/pause")->assertSessionHas('ok');
        $this->assertTrue(Sub::shut($s->team->id));
        $this->actingAs($s->admin->fresh())->get('/orders')->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->actingAs($o->admin)->post("$u/pause");
        $this->actingAs($s->admin->fresh())->get('/orders')->assertOk();
    }

    public function test_pelan_dan_tetapan_pemilik(): void
    {
        $o = $this->pemilik();
        $this->actingAs($o->admin)->post('/owner/settings/power')->assertSessionHasErrors('on');
        $this->assertFalse(Platform::running());
        $d = ['trial_days' => 7, 'grace_days' => 3, 'name' => 'Syarikat', 'phone' => '012-345 6789'];
        $this->put('/owner/settings', $d + ['bank_account' => '12345678'])->assertSessionHasErrors(['bank_name', 'bank_holder']);
        $this->put('/owner/settings', $d + ['bank_account' => '12345678', 'bank_name' => 'Bank', 'bank_holder' => 'Syarikat'])->assertSessionHasNoErrors();
        $this->post('/owner/settings/power')->assertSessionHas('ok');
        $this->assertTrue(Platform::running());

        $this->post('/owner/plans', ['name' => 'Mini', 'month' => '19.90', 'orders' => 100, 'open' => 1])->assertSessionHasNoErrors();
        $m = $this->pelan('Mini');
        $this->assertSame([1990, null, 100, null, true], [$m->month, $m->year, $m->orders, $m->staff, $m->open]);
        $this->post('/owner/plans', ['name' => 'Mini', 'month' => '5'])->assertSessionHasErrors('name');
        $s = $this->baru('B', '2027-03-10');
        $s->team->update(['wants_plan_id' => $m->id]);
        $this->actingAs($s->admin)->get("/billing/checkout?plan=$m->id&months=12")->assertNotFound();
        $this->get("/billing/checkout?plan=$m->id")->assertOk()->assertSee('12345678')->assertSee('wa.me/60123456789', false)->assertDontSee('Bayar sekarang');
        $this->actingAs($o->admin)->delete("/owner/plans/$m->id")->assertSessionHasNoErrors();
        $this->assertNull($s->team->fresh()->wants_plan_id);
        $this->rekod($s, 'Lite');
        $lite = $this->pelan('Lite');
        $this->delete("/owner/plans/$lite->id")->assertSessionHasErrors('plan');
        // Pelan yang disembunyi hilang dari halaman harga, tapi pelanggan lama kekal.
        $this->put("/owner/plans/$lite->id", ['name' => 'Lite', 'month' => '59'])->assertSessionHasNoErrors();
        $this->get('/pricing')->assertDontSee('Lite')->assertSee('Plus');
        $this->assertSame('Lite', $this->sub($s)->plan->name);
        Plan::where('name', 'Max')->update(['open' => false]);
        $this->put('/owner/plans/'.$this->pelan('Plus')->id, ['name' => 'Plus', 'month' => '129'])->assertSessionHasErrors('open');
    }

    public function test_akaun_ujian_hanya_untuk_pemilik(): void
    {
        $this->hidup(['bank_name' => 'Bank', 'bank_account' => '12345678', 'bank_holder' => 'S']);
        $s = $this->baru();
        $o = $this->pemilik();
        $o->team->update(['sub' => 'plan']);
        $this->akaun(['test' => true]);
        $p = $this->pelan('Lite');
        $this->actingAs($s->admin)->get("/billing/checkout?plan=$p->id")->assertOk()->assertDontSee('Bayar sekarang');
        $this->post('/billing/checkout', ['plan' => $p->id])->assertSessionHasErrors('pay');
        $this->actingAs($o->admin)->get("/billing/checkout?plan=$p->id")->assertOk()->assertSee('Bayar sekarang');
        $this->get('/owner/settings')->assertOk()->assertSee('Mod ujian')->assertDontSee('rahsia');
        $this->delete('/owner/settings/gateway')->assertSessionHas('ok');
        $this->assertNull(BillingLink::mine());
    }

    public function test_bank_contoh_hanya_dalam_mod_cubaan(): void
    {
        config(['services.payments.demo' => true]);
        $this->hidup();
        $o = $this->pemilik();
        $this->actingAs($o->admin)->post('/owner/settings/gateway', ['kind' => 'demo'])->assertSessionHas('ok');
        $s = $this->baru();
        $p = $this->pelan('Plus');
        $this->actingAs($s->admin)->post('/billing/checkout', ['plan' => $p->id, 'months' => 12]);
        $b = SubBill::withoutGlobalScope('team')->sole();
        $this->get("/billing/$b->id/demo")->assertOk()->assertSee('RM1,290.00');
        $this->post("/billing/$b->id/demo", ['how' => 'fpx'])->assertRedirect("/billing/$b->id");
        $this->get("/billing/$b->id")->assertSessionHas('ok');
        $this->assertSame(['active', '2028-03-25'], [$this->sub($s)->state, $this->sub($s)->end->format('Y-m-d')]);
        $this->get("/billing/$b->id/demo")->assertNotFound();
        $this->get("/billing/$b->id/receipt")->assertSee('tiada duit masuk');
    }

    public function test_peringatan_dihantar_sekali_untuk_setiap_tarikh(): void
    {
        $this->hidup();
        $s = $this->baru('B', '2027-03-10');
        $this->rekod($s, 'Lite');
        $this->shop('A');
        $kira = function (string $masa) {
            Mail::fake();
            Carbon::setTestNow($masa);
            BillDesk::remind();
            BillDesk::remind();

            return Mail::sent(SubMail::class)->map(fn ($m) => $m->kind)->all();
        };
        $this->assertSame([], $kira('2027-04-01 09:10'));
        $this->assertSame(['soon7'], $kira('2027-04-05 09:10'));
        $this->assertSame([], $kira('2027-04-07 09:10'));
        $this->assertSame(['soon1'], $kira('2027-04-10 09:10'));
        $this->assertSame(['grace'], $kira('2027-04-11 09:10'));
        $this->assertSame(['locked'], $kira('2027-04-18 09:10'));
        $this->assertSame([], $kira('2027-04-20 09:10'));
        $this->rekod($s, 'Lite');
        $this->assertSame(['soon7'], $kira('2027-05-15 09:10'));
        $m = new SubMail($s->team->fresh(), $s->admin, 'soon7', $this->sub($s), null);
        $this->assertStringContainsString('https://orderia.test/billing', $m->render());
    }
}
