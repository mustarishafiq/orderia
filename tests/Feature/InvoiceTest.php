<?php

namespace Tests\Feature;

use App\Mail\OrderMail;
use App\Models\Invoice;
use App\Models\InvoiceLink;
use App\Models\InvoiceRequest;
use App\Models\Message;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\WhatsAppLink;
use App\Support\BuyerDesk;
use App\Support\Invoice\Ubl;
use App\Support\InvoiceAsk;
use App\Support\InvoiceDesk;
use App\Support\Message\BuyerText;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    /** Jawapan LHDN palsu. Ujian boleh tukar kelakuannya. */
    private array $lhdn = ['token' => 200, 'tin' => 200, 'status' => 'Valid', 'submit' => 200, 'found' => null, 'cancel' => 200];

    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Carbon::setTestNow('2026-12-20 10:00:00');
        Http::fake(['preprod-api.myinvois.hasil.gov.my/*' => function (Request $r) {
            $u = $r->url();

            return match (true) {
                str_contains($u, '/connect/token') => Http::response(['access_token' => 'tok', 'expires_in' => 3600], $this->lhdn['token']),
                str_contains($u, '/taxpayer/validate/') => Http::response('', $this->lhdn['tin']),
                str_contains($u, '/documents/search') => Http::response(['result' => array_filter([$this->lhdn['found']])]),
                str_contains($u, '/state/') => Http::response($this->lhdn['cancel'] === 200 ? ['status' => 'cancelled'] : ['error' => ['error' => 'Too late']], $this->lhdn['cancel']),
                str_contains($u, '/details') => Http::response(['validationResults' => ['validationSteps' => [['status' => 'Invalid', 'error' => ['error' => 'Validation Error', 'innerError' => [['error' => 'Bad TIN', 'errorMS' => 'TIN salah']]]]]]]),
                $r->method() === 'POST' => $this->terima($r),
                default => Http::response(['documentSummary' => array_map(fn ($n) => ['uuid' => "U$n", 'status' => $this->lhdn['status'], 'longId' => "L$n", 'dateTimeValidated' => now()->utc()->toIso8601ZuluString()], array_keys($this->sent))]),
            };
        }]);
    }

    private function terima(Request $r): mixed
    {
        if ($this->lhdn['submit'] !== 200) {
            return Http::response(['error' => ['error' => 'Busy']], $this->lhdn['submit']);
        }
        $ok = [];
        foreach ($r['documents'] as $d) {
            $json = base64_decode($d['document']);
            $this->assertSame(hash('sha256', $json), $d['documentHash']);
            $this->sent[$d['codeNumber']] = json_decode($json, true)['Invoice'][0];
            $ok[] = ['uuid' => 'U'.$d['codeNumber'], 'invoiceCodeNumber' => $d['codeNumber']];
        }

        return Http::response(['submissionUid' => 'SUB', 'acceptedDocuments' => $ok, 'rejectedDocuments' => []], 202);
    }

    private function sambung(object $s, array $x = []): InvoiceLink
    {
        $this->in($s->team);

        return InvoiceLink::create($x + ['mode' => 'sandbox', 'client_id' => 'id', 'client_secret' => 'rahsia', 'name' => 'Kedai Contoh', 'tin' => 'IG12345678901', 'id_no' => '202601234567', 'activity' => 'Retail', 'address' => '1, Jalan Contoh', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor', 'phone' => '60100000000', 'since' => '2026-10-01']);
    }

    private function jual(object $s, string $at, int $qty = 1, array $x = []): Order
    {
        $o = $this->order($s, $qty);
        $o->forceFill($x + ['paid_at' => $at, 'done_at' => $at, 'status' => 'done'])->save();

        return $o;
    }

    private function pulang(Order $o, int $rm, string $at): OrderReturn
    {
        $id = DB::table('order_returns')->insertGetId(['team_id' => $o->team_id, 'order_id' => $o->id, 'reason' => 'damaged', 'status' => 'done', 'refund' => $rm, 'refunded_at' => $at, 'created_at' => $at, 'updated_at' => $at]);

        return OrderReturn::findOrFail($id);
    }

    private function pembeli(array $x = []): array
    {
        return $x + ['type' => 'person', 'name' => 'Siti Hajar', 'id_no' => '900101-10-1234', 'phone' => '012-345 6789', 'address' => '22, Jalan Contoh 4', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor'];
    }

    public function test_e_invois_pembeli_dihantar_dan_sah(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $o = $this->jual($s, '2026-12-19 09:00:00', 2);
        $this->actingAs($s->sales)->get("/orders/$o->id")->assertOk()->assertSee("/orders/$o->id/einvoice");
        $this->get("/orders/$o->id/einvoice")->assertOk()->assertSee('Siti Hajar');
        $this->post("/orders/$o->id/einvoice", $this->pembeli())->assertSessionHasNoErrors()->assertRedirect();
        $i = Invoice::sole();
        $this->assertSame(['valid', 4580, 'INV00001', 'UINV00001'], [$i->status, $i->total, $i->number, $i->uuid]);
        $d = $this->sent['INV00001'];
        $buyer = $d['AccountingCustomerParty'][0]['Party'][0];
        $this->assertSame(['EI00000000010', '900101101234'], [$buyer['PartyIdentification'][0]['ID'][0]['_'], $buyer['PartyIdentification'][1]['ID'][0]['_']]);
        $this->assertEquals(45.8, $d['LegalMonetaryTotal'][0]['PayableAmount'][0]['_']);
        $this->assertSame('01', $d['InvoiceTypeCode'][0]['_']);
        $this->get("/einvoices/$i->id")->assertOk()->assertSee('/UINV00001/share/LINV00001')->assertSee('<svg', false);
        $this->get("/einvoices/$i->id/print")->assertOk()->assertSee('INV00001');
        // Order yang sama tak boleh ada dua.
        $this->post("/orders/$o->id/einvoice", $this->pembeli())->assertSessionHasErrors('order');
        $this->assertSame(1, Invoice::count());
        // Butiran cukai pembeli disimpan tersulit.
        $this->assertStringNotContainsString('900101101234', (string) DB::table('customers')->value('tax').DB::table('einvoices')->value('data'));
    }

    public function test_borang_pembeli_disemak(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        $u = "/orders/$o->id/einvoice";
        $this->actingAs($s->sales)->post($u, $this->pembeli(['id_no' => '']))->assertSessionHasErrors('id_no');
        $this->post($u, $this->pembeli(['type' => 'company', 'id_no' => '202601234567']))->assertSessionHasErrors('tin');
        $this->post($u, $this->pembeli(['tin' => 'EI00000000010']))->assertSessionHasErrors('tin');
        $this->post($u, $this->pembeli(['tin' => ['a'], 'id_no' => ['b'], 'type' => ['c']]))->assertSessionHasErrors('type');
        $this->lhdn['tin'] = 404;
        $this->post($u, $this->pembeli(['type' => 'company', 'tin' => 'C12345678900', 'id_no' => '202601234567']))->assertSessionHasErrors('tin');
        $this->assertSame(0, Invoice::count());
        // TIN sahaja: MyKad jadi sifar ikut garis panduan.
        $this->lhdn['tin'] = 200;
        $this->post($u, $this->pembeli(['id_no' => '', 'tin' => 'IG12345678901']))->assertSessionHasNoErrors();
        $this->assertSame('000000000000', Invoice::sole()->buyer('id_no'));
    }

    public function test_invois_bulanan_gabungkan_jualan_sendiri_sahaja(): void
    {
        $s = $this->shop(stock: 5000);
        $l = $this->sambung($s);
        $a = $this->jual($s, '2026-11-05 09:00:00');
        $b = $this->jual($s, '2026-11-06 09:00:00', 2);
        $this->jual($s, '2026-11-07 09:00:00', 1, ['ext' => 'SP1']);
        $c = $this->jual($s, '2026-11-08 09:00:00');
        $this->jual($s, '2026-12-08 09:00:00');
        $this->jual($s, '2026-11-09 09:00:00', 1, ['status' => 'cancelled']);
        $big = $this->jual($s, '2026-11-10 09:00:00', 600);
        $own = $this->jual($s, '2026-11-11 09:00:00');
        $this->pulang($c, 500, '2026-11-12 09:00:00');
        InvoiceDesk::invoice($own, InvoiceDesk::PUBLIC, $s->sales);
        $this->actingAs($s->sales)->get('/einvoices')->assertOk();
        $this->get('/einvoices/months/2026-11')->assertOk()->assertSee(rm(2690 + 4580 + 2190))->assertSee("/orders/$big->id/einvoice");
        $this->post('/einvoices/months/2026-11')->assertSessionHasNoErrors()->assertRedirect();
        $g = Invoice::where('kind', 'group')->sole();
        $this->assertSame([3, 2690 + 4580 + 2190, 'valid'], [$g->orders, $g->total, $g->status]);
        $lines = $this->sent[$g->number]['InvoiceLine'];
        $this->assertSame(["Order $a->number-$b->number", "Order $c->number"], array_map(fn ($x) => $x['Item'][0]['Description'][0]['_'], $lines));
        $this->assertSame('004', $lines[0]['Item'][0]['CommodityClassification'][0]['ItemClassificationCode'][0]['_']);
        // Kali kedua tiada apa yang tinggal, dan bulan ni belum boleh.
        $this->post('/einvoices/months/2026-11');
        $this->assertSame(1, Invoice::where('kind', 'group')->count());
        $this->post('/einvoices/months/2026-12')->assertSessionHasErrors('month');
        $this->get('/einvoices/months/2027-01')->assertNotFound();
        $this->get('/einvoices/'.$g->id)->assertOk();
        $this->assertSame(0, InvoiceDesk::sum(InvoiceDesk::pending($l, Carbon::parse('2026-11-01'), false))['n']);
    }

    public function test_jadual_hantar_bulan_lepas_pada_hari_ketiga(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $this->jual($s, '2026-11-05 09:00:00');
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->artisan('einvoice:sync --books');
        $this->assertSame(0, Invoice::withoutGlobalScopes()->count());
        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->artisan('einvoice:sync --books');
        $this->artisan('einvoice:sync');
        Carbon::setTestNow('2026-12-03 10:01:00');
        $this->artisan('einvoice:sync');
        $this->assertSame(['group', 'valid'], array_values(Invoice::withoutGlobalScopes()->sole()->only(['kind', 'status'])));
        $this->artisan('einvoice:sync --books');
        $this->assertSame(1, Invoice::withoutGlobalScopes()->count());
    }

    public function test_pulangan_duit_dapat_nota(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s);
        $o = $this->jual($s, '2026-12-01 09:00:00', 2);
        InvoiceDesk::push(InvoiceDesk::invoice($o, InvoiceDesk::PUBLIC, $s->sales));
        Carbon::setTestNow('2026-12-21 10:00:00');
        $r = $this->pulang($o, 1890, '2026-12-21 09:00:00');
        $this->actingAs($s->sales)->get("/orders/$o->id")->assertOk()->assertSee('/einvoices/settle');
        $this->get("/returns/$r->id")->assertOk()->assertSee('/einvoices/settle');
        $this->post('/einvoices/settle', ['order' => $o->id])->assertSessionHasNoErrors();
        $n = Invoice::where('kind', 'refund')->sole();
        $this->assertSame([1890, 'valid', '04'], [$n->total, $n->status, $this->sent[$n->number]['InvoiceTypeCode'][0]['_']]);
        $this->assertSame('UINV00001', $this->sent[$n->number]['BillingReference'][0]['InvoiceDocumentReference'][0]['UUID'][0]['_']);
        $this->assertCount(0, InvoiceDesk::loose($l));
        $this->post('/einvoices/settle', ['order' => $o->id]);
        $this->assertSame(1, Invoice::where('kind', 'refund')->count());
        // Invois asal tak boleh dibatalkan selagi notanya masih ada.
        $this->post('/einvoices/'.$n->parent_id.'/cancel', ['reason' => 'x'])->assertSessionHasErrors('status');
    }

    public function test_order_batal_batalkan_invois_dalam_72_jam_selepas_tu_nota(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $a = $this->jual($s, '2026-12-19 09:00:00');
        $b = $this->jual($s, '2026-12-19 09:00:00');
        foreach ([$a, $b] as $o) {
            InvoiceDesk::push(InvoiceDesk::invoice($o, InvoiceDesk::PUBLIC, $s->sales));
        }
        $a->forceFill(['status' => 'cancelled'])->save();
        $this->actingAs($s->sales)->post('/einvoices/settle', ['order' => $a->id])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', Invoice::where('order_id', $a->id)->sole()->status);
        Carbon::setTestNow('2026-12-24 10:00:00');
        $b->forceFill(['status' => 'cancelled'])->save();
        $this->post('/einvoices/settle', ['order' => $b->id])->assertSessionHasNoErrors();
        $this->assertSame(['invoice', 'refund'], Invoice::where('order_id', $b->id)->orderBy('id')->pluck('kind')->all());
        $this->post('/einvoices/'.Invoice::where('order_id', $b->id)->min('id').'/cancel', ['reason' => 'x'])->assertSessionHasErrors('status');
    }

    public function test_sambungan_terputus_tak_hantar_dua_kali(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        $this->lhdn['submit'] = 500;
        $i = InvoiceDesk::push(InvoiceDesk::invoice($o, InvoiceDesk::PUBLIC, $s->sales));
        $this->assertSame(['waiting', true], [$i->status, $i->unsure]);
        $this->assertFalse($i->canCancel());
        // Rupanya dah sampai: dijumpai dalam carian dan tak dihantar lagi.
        $this->lhdn['submit'] = 200;
        $this->lhdn['found'] = ['uuid' => 'UX', 'submissionUID' => 'SUBX', 'internalId' => 'INV00001', 'status' => 'Valid'];
        InvoiceDesk::flush($l);
        $this->assertSame('waiting', $i->refresh()->status);
        Carbon::setTestNow(now()->addMinutes(11));
        InvoiceDesk::flush($l);
        $this->assertSame(['sent', 'UX'], [$i->refresh()->status, $i->uuid]);
        $this->assertSame([], $this->sent);
    }

    public function test_ditolak_lhdn_boleh_dibuat_semula(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        $this->lhdn['status'] = 'Invalid';
        $i = InvoiceDesk::push(InvoiceDesk::invoice($o, ['type' => 'person', 'id_no' => '900101101234'] + InvoiceDesk::PUBLIC, $s->sales));
        $this->assertSame('invalid', $i->status);
        $this->actingAs($s->sales)->withSession(['lang' => 'ms'])->get("/einvoices/$i->id")->assertOk()->assertSee('TIN');
        $this->assertSame(1, InvoiceDesk::rejected($l)->count());
        $this->get("/orders/$o->id/einvoice")->assertOk()->assertSee('900101101234');
        $this->lhdn['status'] = 'Valid';
        $this->post("/orders/$o->id/einvoice", $this->pembeli())->assertSessionHasNoErrors();
        $this->assertSame(['invalid', 'valid'], Invoice::orderBy('id')->pluck('status')->all());
        $this->assertSame(0, InvoiceDesk::rejected($l)->count());
    }

    public function test_kunci_yang_ditolak_putuskan_sambungan(): void
    {
        $s = $this->shop();
        $l = $this->sambung($s);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        $this->lhdn['token'] = 401;
        $i = InvoiceDesk::push(InvoiceDesk::invoice($o, InvoiceDesk::PUBLIC, $s->sales));
        $this->assertSame('waiting', $i->status);
        $this->assertNotNull($l->refresh()->broken_at);
        $this->actingAs($s->admin)->get('/einvoices')->assertOk()->assertSee('/settings/einvoice');
        $this->get('/settings/einvoice')->assertOk();
    }

    public function test_tetapan_dan_sambungan(): void
    {
        config(['einvoice.demo' => false]);
        $s = $this->shop();
        $this->actingAs($s->admin)->get('/settings/einvoice')->assertOk();
        $this->get('/einvoices')->assertOk()->assertSee('/settings/einvoice');
        $this->get('/settings')->assertOk()->assertSee('/settings/einvoice');
        $this->post('/settings/einvoice', ['mode' => 'sandbox', 'client_id' => 'a', 'client_secret' => 'b'])->assertSessionHasErrors('name');
        $d = ['name' => 'Kedai Contoh', 'tin' => 'ig 1234567-8901', 'id_type' => 'BRN', 'id_no' => '202601234567', 'msic' => '47912', 'address' => '1, Jalan Contoh', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor', 'phone' => '010-000 0000', 'since' => '2026-12-01', 'auto' => 1];
        $this->put('/settings/einvoice', ['msic' => '99999'] + $d)->assertSessionHasErrors('msic');
        $this->put('/settings/einvoice', $d)->assertSessionHasNoErrors();
        $this->lhdn['tin'] = 404;
        $this->post('/settings/einvoice', ['mode' => 'sandbox', 'client_id' => 'a', 'client_secret' => 'b'])->assertSessionHasErrors('tin');
        $this->assertNull(InvoiceLink::live());
        $this->lhdn['tin'] = 200;
        $this->lhdn['token'] = 400;
        $this->post('/settings/einvoice', ['mode' => 'sandbox', 'client_id' => 'a', 'client_secret' => 'b'])->assertSessionHasErrors('client_id');
        $this->lhdn['token'] = 200;
        $this->post('/settings/einvoice', ['mode' => 'sandbox', 'client_id' => 'a', 'client_secret' => 'b-rahsia'])->assertSessionHasNoErrors();
        $this->assertSame(['sandbox', 'IG12345678901'], [InvoiceLink::live()->mode, InvoiceLink::live()->tin]);
        $this->get('/settings/einvoice')->assertOk()->assertDontSee('b-rahsia');
        $this->assertStringNotContainsString('b-rahsia', DB::table('einvoice_links')->value('client_secret'));
        $this->delete('/settings/einvoice');
        $this->assertSame([null, null, 'IG12345678901'], array_values(InvoiceLink::mine()->only(['mode', 'client_secret', 'tin'])));
    }

    public function test_kedai_lain_dan_peranan_lain_ditolak(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        $i = InvoiceDesk::push(InvoiceDesk::invoice($o, InvoiceDesk::PUBLIC, $s->sales));
        $b = $this->shop('B');
        $this->sambung($b);
        $this->actingAs($b->admin);
        foreach (["/einvoices/$i->id", "/einvoices/$i->id/print", "/orders/$o->id/einvoice"] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->post("/einvoices/$i->id/cancel", ['reason' => 'x'])->assertNotFound();
        $this->get('/einvoices')->assertOk()->assertDontSee('INV00001');
        $this->actingAs($s->store)->get('/einvoices')->assertForbidden();
        $this->get("/orders/$o->id")->assertOk()->assertDontSee('/einvoices');
        $this->actingAs($s->sales)->get('/settings/einvoice')->assertForbidden();
    }

    public function test_order_marketplace_dan_mod_cubaan(): void
    {
        config(['einvoice.demo' => true]);
        $s = $this->shop();
        $this->sambung($s, ['mode' => 'demo', 'client_id' => null, 'client_secret' => null]);
        $m = $this->jual($s, '2026-12-19 09:00:00', 1, ['ext' => 'SP1']);
        $this->actingAs($s->sales)->get("/orders/$m->id/einvoice")->assertRedirect("/orders/$m->id");
        $o = $this->jual($s, '2026-12-19 09:00:00');
        $this->post("/orders/$o->id/einvoice", $this->pembeli())->assertSessionHasNoErrors();
        $i = Invoice::sole();
        $this->assertSame(['valid', null], [$i->status, $i->link()]);
        Http::assertNothingSent();
        $this->post("/einvoices/$i->id/cancel", ['reason' => 'Salah nama'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $i->refresh()->status);
        $this->assertNull(InvoiceDesk::refuse($o->refresh(), InvoiceLink::live()));
        foreach (['kind=group', 'status=valid', 'search=INV00001', 'search=%23'.$o->number, 'kind[]=x&status[]=y&search[]=z'] as $q) {
            $this->get("/einvoices?$q")->assertOk();
        }
    }

    public function test_jumlah_dokumen_seimbang_dengan_diskaun(): void
    {
        $s = $this->shop();
        $this->sambung($s);
        $o = $this->order($s, 2, ['discount' => 380]);
        $i = InvoiceDesk::invoice($o, InvoiceDesk::PUBLIC, $s->sales);
        $i->issued_at = now();
        $d = json_decode(Ubl::json($i->load('parent')), true)['Invoice'][0];
        $sum = array_sum(array_map(fn ($x) => $x['LineExtensionAmount'][0]['_'], $d['InvoiceLine']));
        $m = $d['LegalMonetaryTotal'][0];
        $this->assertEqualsWithDelta($sum - $m['AllowanceTotalAmount'][0]['_'], $m['PayableAmount'][0]['_'], 0.001);
        $this->assertEquals(42.0, $m['PayableAmount'][0]['_']);
    }

    private function minta(object $s, array $x = []): InvoiceLink
    {
        return $this->sambung($s, $x + ['ask' => true, 'code' => 'abcd2345']);
    }

    private function buka(Order $o): string
    {
        $this->post('/e/abcd2345', ['number' => "#$o->number", 'phone' => '012-345 6789'])->assertRedirect("/e/abcd2345/$o->number");

        return "/e/abcd2345/$o->number";
    }

    public function test_pembeli_minta_sendiri_dan_kedai_semak(): void
    {
        $s = $this->shop();
        $l = $this->minta($s);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        $this->get('/e/abcd2345')->assertOk()->assertSee('Kedai A')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        // Tanpa telefon yang betul, order tak boleh dibuka.
        $this->get("/e/abcd2345/$o->number")->assertOk()->assertDontSee('Siti Hajar')->assertDontSee('Sambal A');
        $this->post("/e/abcd2345/$o->number", $this->pembeli())->assertRedirect();
        $this->post('/e/abcd2345', ['number' => (string) $o->number, 'phone' => '012-345 6780'])->assertSessionHasErrors('number');
        $this->post('/e/abcd2345', ['number' => ['a'], 'phone' => ['b']])->assertSessionHasErrors(['number', 'phone']);
        $this->assertSame(0, InvoiceRequest::count());
        $o->update(['email' => 'siti@contoh.test']);
        $u = $this->buka($o);
        $this->get($u)->assertOk()->assertSee('Sambal A')->assertDontSee('siti@contoh.test');
        $this->post($u, $this->pembeli(['id_no' => '123']))->assertSessionHasErrors('id_no');
        // Telefon ikut order, bukan apa yang dihantar.
        $this->post($u, $this->pembeli(['phone' => '019-999 9999']))->assertSessionHasNoErrors()->assertRedirect($u);
        $q = InvoiceRequest::sole();
        $this->assertSame(['open', '60123456789', '900101101234'], [$q->status, $q->data['phone'], $q->data['id_no']]);
        $this->assertStringNotContainsString('900101101234', DB::table('einvoice_requests')->value('data'));
        // Nombor pengenalan tak ditunjuk semula, sebab telefon dan nombor order ada pada label.
        $this->flushSession();
        $u = $this->buka($o);
        $this->get($u)->assertOk()->assertDontSee('900101101234');
        $this->get("$u?edit=1")->assertOk()->assertDontSee('900101101234');
        $this->assertSame(0, Invoice::count());
        $this->actingAs($s->sales)->get('/einvoices')->assertOk()->assertSee('Permintaan pembeli');
        $this->get("/orders/$o->id")->assertOk()->assertSee('Semak butiran');
        $this->get("/orders/$o->id/einvoice")->assertOk()->assertSee('900101101234');
        $this->post("/orders/$o->id/einvoice", $this->pembeli())->assertSessionHasNoErrors();
        $this->assertSame(['sent', Invoice::sole()->id], [$q->refresh()->status, $q->einvoice_id]);
        $this->get($this->buka($o))->assertOk()->assertSee('INV00001')->assertSee('/UINV00001/share/LINV00001')->assertDontSee('900101101234');
        $this->post($u, $this->pembeli())->assertSessionHasErrors('order');
        $this->assertSame(1, Invoice::count());
        $this->assertSame(0, InvoiceDesk::todo($l)['asked']);
    }

    public function test_permintaan_automatik_tunggu_duit_masuk(): void
    {
        $s = $this->shop();
        $l = $this->minta($s, ['ask_auto' => true]);
        $a = $this->jual($s, '2026-12-19 09:00:00');
        $u = $this->buka($a);
        $this->post($u, $this->pembeli())->assertSessionHasNoErrors();
        $this->assertSame('valid', Invoice::sole()->status);
        $this->assertNull(Invoice::sole()->user_id);
        $b = $this->order($s);
        $u = $this->buka($b);
        $this->post($u, $this->pembeli())->assertSessionHasNoErrors();
        $this->artisan('einvoice:sync')->assertSuccessful();
        $this->in($s->team);
        $this->assertSame(1, Invoice::count());
        $b->forceFill(['paid_at' => now()])->save();
        $this->artisan('einvoice:sync')->assertSuccessful();
        $this->in($s->team);
        $this->assertSame(2, Invoice::where('order_id', '>', 0)->count());
        // TIN yang LHDN tak kenal: pembeli diberitahu dan boleh minta semula.
        $c = $this->order($s);
        $this->post($this->buka($c), $this->pembeli(['type' => 'company', 'tin' => 'C12345678900', 'id_no' => '202601234567']))->assertSessionHasNoErrors();
        $this->lhdn['tin'] = 404;
        $this->in($s->team);
        $c->forceFill(['paid_at' => now()])->save();
        $this->artisan('einvoice:sync')->assertSuccessful();
        $this->in($s->team);
        $this->assertSame('declined', InvoiceRequest::where('order_id', $c->id)->value('status'));
        $this->get("/e/abcd2345/$c->number")->assertOk()->assertSee('Permintaan sebelum ini tak berjaya')->assertDontSee('C12345678900');
        $this->post("/e/abcd2345/$c->number", $this->pembeli(['type' => 'company', 'tin' => 'C12345678900', 'id_no' => '202601234567']))->assertSessionHasErrors('tin');
    }

    public function test_permintaan_diasingkan_daripada_invois_bulanan(): void
    {
        $s = $this->shop();
        $l = $this->minta($s);
        $a = $this->jual($s, '2026-11-10 09:00:00');
        $b = $this->jual($s, '2026-11-11 09:00:00');
        $this->post($this->buka($a), $this->pembeli())->assertSessionHasNoErrors();
        $this->in($s->team);
        $m = Carbon::parse('2026-11-01');
        $this->assertSame([1, 1], [InvoiceDesk::sum(InvoiceDesk::pending($l, $m))['n'], InvoiceDesk::sum(InvoiceDesk::pending($l, $m, null, true))['n']]);
        $this->assertSame([$b->id], InvoiceDesk::month($m, null)->sole()->covers->modelKeys());
        $this->actingAs($s->sales)->get('/einvoices/months/2026-11')->assertOk()->assertSee('1 pembeli menunggu e-Invois');
        // Yang dah masuk invois bulanan tak boleh minta lagi.
        $u = $this->buka($b);
        $this->get($u)->assertOk()->assertSee('Masa untuk meminta dah tamat');
        $this->post($u, $this->pembeli())->assertSessionHasErrors('order');
        // Tolak: jualannya kembali ke invois bulanan, dan pembeli nampak sebabnya.
        $this->post("/orders/$a->id/einvoice/decline", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/orders/$a->id/einvoice/decline", ['reason' => 'Nama syarikat salah'])->assertSessionHasNoErrors();
        $this->assertSame(1, InvoiceDesk::sum(InvoiceDesk::pending($l, $m))['n']);
        $this->get($this->buka($a))->assertOk()->assertSee('Nama syarikat salah');
        $this->post("/e/abcd2345/$a->number", $this->pembeli())->assertSessionHasNoErrors();
        $this->post('/einvoices/requests')->assertSessionHasNoErrors();
        $this->assertSame('ready', InvoiceRequest::sole()->status);
        $this->artisan('einvoice:sync')->assertSuccessful();
        $this->in($s->team);
        $this->assertSame(['valid', 'sent'], [Invoice::where('kind', 'invoice')->sole()->status, InvoiceRequest::sole()->status]);
    }

    public function test_halaman_permintaan_boleh_ditutup_dan_diasingkan_ikut_kedai(): void
    {
        $b = $this->shop('B');
        $this->jual($b, '2026-12-19 09:00:00');
        $x = $this->jual($b, '2026-12-19 09:00:00');
        $s = $this->shop();
        $l = $this->sambung($s);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        $this->get('/e/abcd2345')->assertNotFound();
        $this->actingAs($s->sales)->put('/settings/einvoice/requests', ['ask' => 1])->assertForbidden();
        $this->actingAs($s->admin)->get('/settings/einvoice/poster')->assertNotFound();
        $this->put('/settings/einvoice/requests', ['ask' => 1])->assertSessionHasNoErrors();
        $c = $l->refresh()->code;
        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $c);
        $this->get('/settings/einvoice')->assertOk()->assertSee("/e/$c");
        $this->get('/settings/einvoice/poster')->assertOk()->assertSee('<svg', false);
        $this->get('/orders/labels?ids[]='.$o->id)->assertOk()->assertSee('Perlu e-Invois?');
        // Order kedai lain dan order marketplace tak boleh dibuka.
        $this->post("/e/$c", ['number' => (string) $x->number, 'phone' => '012-345 6789'])->assertSessionHasErrors('number');
        $this->in($s->team);
        $o->forceFill(['ext' => 'SP1'])->save();
        $this->post("/e/$c", ['number' => (string) $o->number, 'phone' => '012-345 6789'])->assertSessionHasErrors('number');
        $o->forceFill(['ext' => null])->save();
        $this->post("/e/$c", ['number' => (string) $o->number, 'phone' => '012-345 6789'])->assertSessionHasNoErrors();
        $this->put('/settings/einvoice/requests', []);
        $this->assertSame($c, $l->refresh()->code);
        $this->get("/e/$c")->assertNotFound()->assertSee('Permintaan ditutup');
        $this->post("/e/$c/$o->number", $this->pembeli())->assertRedirect();
        $this->assertSame(0, InvoiceRequest::count());
        $this->actingAs($s->store)->post('/einvoices/requests')->assertForbidden();
        // Pengimbas yang terkena QR e-Invois tetap jumpa ordernya.
        $this->get('/pack/find?code='.urlencode("http://x.test/e/$c/$o->number"))->assertRedirect("/pack/$o->id");
    }

    public function test_telefon_tak_boleh_diteka_banyak_kali(): void
    {
        $s = $this->shop();
        $this->minta($s);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        for ($i = 0; $i < 8; $i++) {
            $this->post('/e/abcd2345', ['number' => (string) $o->number, 'phone' => "012-345 670$i"])->assertSessionHasErrors('number');
        }
        $this->post('/e/abcd2345', ['number' => (string) $o->number, 'phone' => '012-345 6789'])->assertStatus(429);
    }

    /** Hidupkan berita e-Invois melalui WhatsApp dan email. */
    private function berita(object $s, array $kinds = BuyerText::TAX): void
    {
        $this->in($s->team);
        $s->team->update(['settings' => ['messages' => ['lang' => 'ms', 'reply' => null, 'on' => array_fill_keys($kinds, ['wa' => true, 'mail' => true])]]]);
        WhatsAppLink::create(['phone_id' => '1', 'account_id' => '2', 'token' => 'T', 'secret' => 'S', 'hook' => 'hook', 'verify' => 'v', 'templates' => array_fill_keys(array_map(fn ($k) => "$k.ms", BuyerText::TAX), 'APPROVED')]);
    }

    public function test_pembeli_diberitahu_bila_einvois_siap_sekali_sahaja(): void
    {
        Mail::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $s = $this->shop();
        $l = $this->minta($s, ['ask_auto' => true]);
        $this->berita($s);
        $o = $this->order($s);
        $u = $this->buka($o);
        $this->post($u, $this->pembeli(['email' => 'cukai@contoh.test']))->assertSessionHasNoErrors();
        $this->get($u)->assertOk()->assertSee('mesej melalui WhatsApp dan Email')->assertDontSee('cukai@contoh.test');
        $this->assertSame(0, Message::count());
        $o->forceFill(['paid_at' => now()])->save();
        $this->artisan('einvoice:sync')->assertSuccessful();
        Carbon::setTestNow(now()->addHours(7));
        $this->artisan('einvoice:sync')->assertSuccessful();
        $this->in($s->team);
        $this->assertSame(['60123456789', 'cukai@contoh.test'], Message::where('kind', 'taxready')->orderBy('id')->pluck('to')->all());
        $v = Message::first()->data['v'];
        $this->assertSame(['INV00001', rm($o->total)], [$v['invoice'], $v['total']]);
        $this->assertStringEndsWith('/UINV00001/share/LINV00001', $v['link']);
        $this->assertStringNotContainsString('900101101234', Message::first()->getRawOriginal('data'));
        $this->assertSame(2, BuyerDesk::flush());
        Http::assertSent(fn ($r) => str_contains($r->url(), 'graph.facebook.com') && $r['template']['name'] === 'orderia_taxready_v1' && in_array($v['link'], array_column($r['template']['components'][0]['parameters'], 'text'), true));
        Mail::assertSent(OrderMail::class, function ($m) use ($o, $v) {
            $m->assertHasSubject("e-Invois order #$o->number dah siap, Kedai A");
            $m->assertSeeInHtml('href="'.$v['link'].'"', false);
            $m->assertDontSeeInHtml('Lihat di sini');
            $m->assertSeeInText($v['link']);

            return $m->hasTo('cukai@contoh.test');
        });
        // Gagal, dan e-Invoisnya dah dibatalkan: berita lama tak boleh dihantar lagi.
        $m = Message::where('channel', 'mail')->first();
        $m->update(['status' => 'failed']);
        $this->assertTrue(BuyerDesk::again($m->refresh()));
        $this->assertSame('cukai@contoh.test', $m->refresh()->to);
        $m->update(['status' => 'failed']);
        Invoice::query()->update(['status' => 'cancelled']);
        $this->assertFalse(BuyerDesk::again($m->refresh()));
    }

    public function test_pembeli_diberitahu_setiap_kali_permintaan_ditolak(): void
    {
        $s = $this->shop();
        $this->minta($s);
        $this->berita($s);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        foreach (['Nama syarikat salah', 'TIN salah'] as $why) {
            Carbon::setTestNow(now()->addHour());
            $this->post($this->buka($o), $this->pembeli())->assertSessionHasNoErrors();
            $this->actingAs($s->sales)->post("/orders/$o->id/einvoice/decline", ['reason' => $why])->assertSessionHas('ok', 'Permintaan ditolak. Mesej dengan sebabnya sedang dihantar kepada pembeli.');
        }
        $this->in($s->team);
        $q = Message::where('kind', 'taxfix')->where('channel', 'wa')->orderBy('id')->get();
        $this->assertSame(['Nama syarikat salah', 'TIN salah'], $q->map(fn ($m) => $m->data['v']['reason'])->all());
        $this->assertStringEndsWith("/e/abcd2345/$o->number", $q[0]->data['v']['link']);
        $q->each->update(['status' => 'failed']);
        $this->assertFalse(BuyerDesk::again($q[0]->refresh()->load('order')));
        $this->assertTrue(BuyerDesk::again($q[1]->refresh()->load('order')));
        $this->get("/orders/$o->id")->assertOk()->assertSee('e-Invois perlu dibetulkan');
        // LHDN tolak selepas semakan. Nombor dalam ayatnya ditutup.
        $this->lhdn['status'] = 'Invalid';
        Carbon::setTestNow(now()->addHour());
        $this->post($this->buka($o), $this->pembeli())->assertSessionHasNoErrors();
        $this->post("/orders/$o->id/einvoice", $this->pembeli())->assertSessionHasNoErrors();
        $this->in($s->team);
        $m = Message::where('kind', 'taxfix')->where('channel', 'wa')->latest('id')->first();
        $this->assertSame([3, 'TIN salah'], [Message::where('kind', 'taxfix')->where('channel', 'wa')->count(), $m->data['v']['reason']]);
        $this->assertSame(0, Message::where('kind', 'taxready')->count());
        $this->assertSame('No. ••• salah', InvoiceAsk::mask('No. C12345678900 salah'));
    }

    public function test_berita_einvois_ikut_pilihan_kedai_dan_order(): void
    {
        $s = $this->shop();
        $this->minta($s);
        $this->berita($s, ['taxready']);
        $o = $this->jual($s, '2026-12-19 09:00:00');
        $this->post($this->buka($o), $this->pembeli())->assertSessionHasNoErrors();
        $this->actingAs($s->sales)->post("/orders/$o->id/einvoice/decline", ['reason' => 'x'])->assertSessionHas('ok', 'Permintaan ditolak. Pembeli nampak sebabnya di halaman yang sama.');
        // Order yang ditanda jangan mesej, dan e-Invois yang staf buat lalu ditolak LHDN.
        $b = $this->jual($s, '2026-12-19 09:00:00', 1, ['notify' => false]);
        $this->post("/orders/$b->id/einvoice", $this->pembeli())->assertSessionHasNoErrors();
        $this->assertSame(0, Message::count());
        $this->hidup($s);
        $this->lhdn['status'] = 'Invalid';
        $c = $this->jual($s, '2026-12-19 09:00:00');
        $this->post("/orders/$c->id/einvoice", $this->pembeli())->assertSessionHasNoErrors();
        $this->assertSame(0, Message::count());
        $this->actingAs($s->admin)->get('/settings/einvoice')->assertOk()->assertSee('Dihantar sendiri melalui WhatsApp dan Email');
    }

    private function hidup(object $s): void
    {
        $s->team->update(['settings' => ['messages' => ['on' => array_fill_keys(BuyerText::TAX, ['wa' => true, 'mail' => true])]]]);
    }
}
