<?php

namespace Tests\Feature;

use App\Models\CourierBatch;
use App\Models\CourierLink;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Shipment;
use App\Models\Warehouse;
use App\Support\Courier\CourierError;
use App\Support\Courier\EasyParcel;
use App\Support\Courier\EasyParcelDemo;
use App\Support\Courier\LabelPdf;
use App\Support\Report;
use App\Support\ShipDesk;
use App\Support\Tenant;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShipmentTest extends TestCase
{
    private const LABEL = 'https://s3-ap-southeast-1.amazonaws.com/easyparcel-static/Public/courier/x.pdf';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.easyparcel' => ['id' => 'aplikasi', 'secret' => 'kunci-ujian', 'demo' => false]]);
        Http::preventStrayRequests();
    }

    /** Kedai yang dah sambung EasyParcel. */
    private function linked(string $n = 'A', array $link = []): object
    {
        $s = $this->shop($n);
        $s->team->update(['settings' => ['pickup' => ['grams' => 300, 'length' => 20, 'width' => 15, 'height' => 10]]]);
        Warehouse::main()->update(['contact' => 'Kedai', 'phone' => '60311112222', 'address' => '1, Jalan Contoh', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor']);
        CourierLink::create($link + ['access_token' => 'tok', 'refresh_token' => 'ref', 'expires_at' => now()->addHours(5)]);

        return $s;
    }

    private function service(string $id, string $name, float $rm, array $x = []): array
    {
        return ['courier' => $x + ['service_id' => $id, 'service_name' => "$name (Pick Up)", 'courier_name' => $name, 'is_pickup' => true, 'is_dropoff' => true, 'is_deliver_to_point' => false], 'pricing' => ['currency' => 'MYR', 'total_amount' => $rm],
            'features' => [['cod' => ['available' => $id !== 'PL', 'min_cod_amount' => 'MYR10.00', 'max_cod_amount' => 'MYR1,000.00', 'min_cod_charges' => 'MYR2.00', 'cod_charging_rate' => '4.00%']]]];
    }

    /** EasyParcel palsu. $submit menentukan jawapan tempahan. */
    private function api(?callable $submit = null, array $more = []): void
    {
        Http::fake($more + [
            '*/shipment/quotations' => fn (Request $r) => Http::response(['status_code' => 200, 'data' => array_map(fn ($p) => ['status' => 'success', 'input' => $p, 'quotations' => [
                $this->service('JT', 'J&T Express', 6.50), $this->service('PL', 'Pos Laju', 5.20), $this->service('NV', 'Ninja Van', 7.10), $this->service('XX', 'Syarikat Lain', 1.00),
                $this->service('DO', 'Ninja Van', 2.00, ['is_pickup' => false]), $this->service('LK', 'SPX Express', 3.00, ['is_deliver_to_point' => true])]], $r['shipment'])]),
            '*/shipment/submit_orders' => $submit ?? fn (Request $r) => Http::response(['status_code' => 200, 'data' => [['shipments' => array_map(fn ($p) => $this->success($p), $r['shipment'])]]]),
            '*/wallet' => Http::response(['status_code' => 200, 'data' => ['wallet' => [['balance' => 88.5, 'currency' => 'MYR']]]]),
            '*/shipment/cancel' => Http::response(['status_code' => 200, 'data' => [['status' => 'success', 'message' => 'Order Cancelled']]]),
        ]);
    }

    private function success(array $p, array $x = []): array
    {
        $n = preg_replace('/\D/', '', $p['reference']);

        return $x + ['status' => 'success', 'reference' => $p['reference'], 'shipment_number' => "ES-$n", 'awb_number' => "AWB$n", 'awb_url' => self::LABEL, 'tracking_url' => 'https://easyparcel.com/t', 'pricing_breakdown' => ['total_paid_amount' => 9.10]];
    }

    /** Pilih order, buka halaman harga, kemudian tempah. */
    private function book(object $s, array $pick, array $x = [])
    {
        $this->actingAs($s->store)->post('/shipments/pick', ['ids' => array_keys($pick)])->assertRedirect('/shipments/new');
        $this->get('/shipments/new')->assertOk();

        return $this->post('/shipments', $x + ['token' => session('kurier')['token'], 'seen' => 100000, 'pickup_on' => today()->addDay()->toDateString(), 'service' => $pick]);
    }

    private function hook(array $body, ?int $t = null, string $key = 'kunci-ujian')
    {
        $raw = json_encode($body);
        $t ??= time();

        return $this->call('POST', '/webhooks/easyparcel', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_EASYPARCEL_SIGNATURE' => "t=$t,v1=".hash_hmac('sha256', "$t.$raw", $key)], $raw);
    }

    public function test_harga_tapis_courier_dan_kira_cod(): void
    {
        $s = $this->linked();
        $this->api();
        $a = $this->order($s, 2);
        $b = $this->order($s, 2, ['pay' => 'paid']);
        $this->actingAs($s->store)->post('/shipments/pick', ['ids' => [$a->id, $b->id]]);
        $q = $this->get('/shipments/new')->assertOk()->assertSee('RM88.50')->viewData('quotes');
        // COD RM45.80: Pos Laju tak kutip COD di sini. Caj 4% kurang daripada RM2, jadi RM2.
        $this->assertSame(['JT' => 850, 'NV' => 910], collect($q[$a->id])->mapWithKeys(fn ($x) => [$x['id'] => $x['price'] + $x['fee']])->all());
        $this->assertSame(['PL' => 520, 'JT' => 650, 'NV' => 710], collect($q[$b->id])->mapWithKeys(fn ($x) => [$x['id'] => $x['price'] + $x['fee']])->all());
        // Alamat dan berat sama, jadi satu permintaan dengan satu parcel sahaja.
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'quotations') && count($r['shipment']) === 1 && $r['shipment'][0]['weight'] === 0.6 && $r['shipment'][0]['receiver']['subdivision_code'] === 'MY-10');
    }

    public function test_tempah_isi_tracking_kos_dan_courier(): void
    {
        $s = $this->linked();
        $s->p->update(['grams' => 450]);
        $this->api();
        $a = $this->order($s, 2);
        $b = $this->order($s, 1, ['pay' => 'paid']);
        $this->book($s, [$a->id => 'NV', $b->id => 'JT'])->assertRedirect('/shipments/'.CourierBatch::first()->id);
        $this->get('/shipments/'.CourierBatch::first()->id)->assertOk()->assertSee('AWB'.$a->number);
        Http::assertSent(function (Request $r) use ($a) {
            if (! str_ends_with($r->url(), 'submit_orders')) {
                return false;
            }
            $p = $r['shipment'][0];

            return $r->header('Idempotency-Key')[0] === CourierBatch::first()->key && $p['reference'] === "Order #$a->number" && $p['service_id'] === 'NV' && $p['weight'] === 0.9
                && $p['receiver']['phone_number'] === '123456789' && $p['feature']['cod']['cod_amount'] === 45.8 && ! isset($r['shipment'][1]['feature']['cod']);
        });
        $a->refresh();
        $this->assertSame(['ninja', 'AWB'.$a->number, 910], [$a->courier, $a->tracking, $a->courier_cost]);
        $this->assertNull(CourierBatch::first()->body);
        // Dah ditempah, jadi tak boleh ditempah lagi.
        $this->post('/shipments/pick', ['ids' => [$a->id, $b->id]])->assertSessionHasErrors('ids');
        $this->get("/orders/$a->id")->assertOk()->assertSee('Batal tempahan');
        $this->get('/orders?ship=booked')->assertSee('#'.$a->number);
        $this->get('/orders?ship=none')->assertDontSee('#'.$a->number);
        // Untung guna caj courier sebenar, bukan pos RM8 setiap satu.
        $t = Report::between(today(), today())->total();
        $this->assertSame([1600, 1820, $t->sales - 1820 - 2700], [$t->postage, $t->courier, $t->profit]);
    }

    public function test_hantar_dua_kali_dan_harga_naik(): void
    {
        $s = $this->linked();
        $this->api();
        $a = $this->order($s);
        $this->book($s, [$a->id => 'JT'], ['seen' => 100])->assertSessionHasErrors('ship');
        $this->assertSame(0, Shipment::count());
        $this->book($s, [$a->id => 'TIADA'])->assertSessionHasErrors('ship');
        $x = ['token' => 'sama', 'seen' => 9999, 'pickup_on' => today()->toDateString(), 'service' => [$a->id => 'JT']];
        $this->post('/shipments', $x)->assertRedirect();
        $this->post('/shipments', $x)->assertRedirect('/shipments/'.CourierBatch::first()->id);
        $this->assertSame(1, Shipment::count());
        Http::assertSentCount(count(Http::recorded(fn ($r) => ! str_ends_with($r->url(), 'submit_orders'))) + 1);
    }

    public function test_jawapan_tak_sampai_boleh_semak_semula_tanpa_caj_dua_kali(): void
    {
        $s = $this->linked();
        $sent = [];
        $this->api(function (Request $r) use (&$sent) {
            $sent[] = [$r->header('Idempotency-Key')[0], $r->body()];

            return count($sent) === 1 ? throw new ConnectionException('timeout') : Http::response(['status_code' => 200, 'data' => [['shipments' => [$this->success($r['shipment'][0])]]]]);
        });
        $a = $this->order($s);
        $this->book($s, [$a->id => 'JT']);
        $b = CourierBatch::first();
        $this->assertTrue($b->canResend());
        $this->get("/shipments/$b->id")->assertSee('Semak semula');
        $this->actingAs($s->sales)->post("/orders/$a->id/cancel")->assertSessionHasErrors('status');
        $this->actingAs($s->store)->post("/shipments/$b->id/give-up")->assertSessionHasErrors('ship');
        $this->post("/shipments/$b->id/resend")->assertRedirect();
        $this->assertCount(2, $sent);
        $this->assertSame($sent[0], $sent[1]);
        $this->assertSame('booked', Shipment::first()->status);
        $this->assertSame('done', $b->refresh()->status);
    }

    public function test_kunci_luput_tak_dihantar_semula(): void
    {
        $s = $this->linked();
        $this->api(fn () => Http::response(['status_code' => 409, 'message' => 'processing']));
        $a = $this->order($s);
        $this->book($s, [$a->id => 'JT']);
        $b = CourierBatch::first();
        $this->travel(23)->hours();
        $n = count(Http::recorded());
        $this->post("/shipments/$b->id/resend");
        $this->assertCount($n, Http::recorded());
        $this->post("/shipments/$b->id/give-up")->assertRedirect();
        $this->assertSame('failed', Shipment::first()->status);
        $this->assertFalse($a->shipment()->exists());
    }

    public function test_sebahagian_gagal(): void
    {
        $s = $this->linked();
        $this->api(fn (Request $r) => Http::response(['status_code' => 200, 'data' => [['shipments' => [$this->success($r['shipment'][0]), ['status' => 'error', 'reference' => $r['shipment'][1]['reference'], 'errors' => ['Invalid postcode']]]]]]));
        $a = $this->order($s);
        $b = $this->order($s);
        $this->book($s, [$a->id => 'JT', $b->id => 'JT']);
        $this->assertSame(['booked', 'failed'], Shipment::orderBy('id')->pluck('status')->all());
        $this->get('/shipments/'.CourierBatch::first()->id)->assertSee('Invalid postcode');
        $this->get("/orders/$b->id")->assertSee('Invalid postcode');
        $this->post('/shipments/pick', ['one' => $b->id])->assertRedirect('/shipments/new');
    }

    public function test_ditolak_semua_dan_had_permintaan(): void
    {
        $s = $this->linked();
        $this->api(fn () => Http::response(['status_code' => 400, 'message' => 'Insufficient wallet balance']));
        $a = $this->order($s);
        $this->book($s, [$a->id => 'JT']);
        $this->assertSame('EasyParcel: Insufficient wallet balance', Shipment::first()->error);
        Cache::flush();
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['status_code' => 429], 429, ['Retry-After' => '17'])]);
        $this->post('/shipments/pick', ['ids' => [$a->id]]);
        $this->get('/shipments/new')->assertOk()->assertSee('17 saat');
    }

    public function test_batal_tempahan_dan_alamat_dikunci(): void
    {
        $s = $this->linked();
        $this->api();
        $a = $this->order($s);
        $this->book($s, [$a->id => 'JT']);
        $edit = ['name' => $a->name, 'phone' => $a->phone, 'address' => 'Alamat lain', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor', 'courier' => 'jt', 'tracking' => $a->refresh()->tracking, 'note' => 'Balut'];
        $this->actingAs($s->sales)->put("/orders/$a->id", $edit)->assertSessionHasErrors('status');
        $this->put("/orders/$a->id", ['address' => $a->address] + $edit)->assertSessionHasNoErrors();
        $this->assertSame('Balut', $a->refresh()->note);
        $id = Shipment::first()->id;
        $this->post("/shipments/$id/cancel")->assertForbidden();
        $this->actingAs($s->store)->post("/shipments/$id/cancel")->assertSessionHas('ok');
        $a->refresh();
        $this->assertSame([null, null, 'cancelled'], [$a->tracking, $a->courier_cost, Shipment::first()->status]);
        $this->actingAs($s->sales)->post("/orders/$a->id/cancel")->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $a->refresh()->status);
    }

    public function test_webhook_gerakkan_order(): void
    {
        $s = $this->linked();
        $this->api(fn (Request $r) => Http::response(['status_code' => 200, 'data' => [['shipments' => array_map(fn ($p) => $this->success($p, ['awb_number' => null, 'awb_url' => '']), $r['shipment'])]]]));
        $a = $this->order($s);
        $b = $this->order($s);
        $this->book($s, [$a->id => 'JT', $b->id => 'JT']);
        $no = "ES-$a->number";
        app(Tenant::class)->id = null;
        $this->hook(['topic' => 'shipment.awb.update', 'shipment_number' => $no, 'awb_number' => 'MY123', 'awb_url' => self::LABEL])->assertOk();
        $news = fn ($no, $code, $at) => ['topic' => 'shipment.tracking.update', 'shipment_number' => $no, 'latest_shipment_status_code' => $code, 'latest_tracking_status' => 'Berita', 'event_date' => $at];
        $this->hook($news($no, 3, '2030-01-02 10:00:00'), time() - 400)->assertUnauthorized();
        $this->hook($news($no, 3, '2030-01-02 10:00:00'), null, 'salah')->assertUnauthorized();
        $this->post('/webhooks/easyparcel', $news($no, 3, '2030-01-02 10:00:00'))->assertUnauthorized();
        $this->hook($news('ES-TIADA', 3, '2030-01-02 10:00:00'))->assertOk();
        $this->in($s->team);
        $this->assertSame(['MY123', 'new', 10], [$a->refresh()->tracking, $a->status, $s->p->refresh()->on_hand]);

        $this->hook($news($no, 3, '2030-01-02 10:00:00'))->assertOk();
        $this->assertSame(['shipped', 9], [$a->refresh()->status, $s->p->refresh()->on_hand]);
        $this->hook($news($no, 5, '2030-01-04 10:00:00'))->assertOk();
        // Berita lama yang lewat tak ubah apa-apa.
        $this->hook($news($no, 4, '2030-01-03 10:00:00'))->assertOk();
        $this->assertSame(['done', 5], [$a->refresh()->status, $a->shipment->track_code]);

        // Tak dapat dihantar: pulangan dibuka sekali sahaja.
        $this->hook($news("ES-$b->number", 6, '2030-01-04 10:00:00'));
        $this->hook($news("ES-$b->number", 6, '2030-01-04 10:00:00'));
        $this->assertSame([1, 'undelivered', 'waiting'], [OrderReturn::count(), OrderReturn::first()->reason, OrderReturn::first()->status]);
    }

    public function test_sync_untuk_kedai_tanpa_webhook(): void
    {
        $s = $this->linked();
        $this->api(fn (Request $r) => Http::response(['status_code' => 200, 'data' => [['shipments' => [$this->success($r['shipment'][0], ['awb_number' => null, 'awb_url' => null])]]]]), [
            '*/shipment/details' => Http::response(['status_code' => 200, 'data' => [['shipment_details' => ['awb_number' => 'MY9', 'awb_url' => self::LABEL, 'shipment_status_code' => 7]]]]),
            '*/shipment/tracking_status' => Http::response(['status_code' => 200, 'data' => ['results' => [['status' => 'success', 'awb_number' => 'MY9', 'latest_shipment_status_code' => 4, 'latest_tracking_status' => 'In transit', 'latest_event_date' => '2030-01-02 10:00:00']]]]),
        ]);
        $a = $this->order($s);
        $this->book($s, [$a->id => 'JT']);
        app(Tenant::class)->id = null;
        $this->artisan('courier:sync')->assertSuccessful();
        $this->in($s->team);
        $this->assertSame(['MY9', 'shipped'], [$a->refresh()->tracking, $a->status]);
    }

    public function test_token_diperbaharui_dan_sambungan_mati(): void
    {
        $s = $this->linked('A', ['expires_at' => now()->subMinute()]);
        $this->api(null, ['*/oauth/token' => Http::sequence()->push(['access_token' => 'baru', 'refresh_token' => 'ref2', 'expires_in' => 36000])->push(['error' => 'invalid_grant'], 400)]);
        $this->actingAs($s->admin)->get('/settings/courier')->assertOk()->assertSee('RM88.50');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), 'token') && $r['refresh_token'] === 'ref' && $r->hasHeader('Authorization', 'Basic '.base64_encode('aplikasi:kunci-ujian')));
        $l = CourierLink::first();
        $this->assertSame(['baru', 'ref2'], [$l->access_token, $l->refresh_token]);
        $this->assertStringNotContainsString('baru', $l->getRawOriginal('access_token'));
        $l->update(['expires_at' => now()->subMinute()]);
        $this->get('/settings/courier')->assertOk()->assertSee('Sambung semula');
        $this->assertFalse(CourierLink::works());
    }

    public function test_sambung_perlu_state_yang_betul(): void
    {
        $s = $this->shop();
        Http::fake(['*/oauth/token' => Http::response(['access_token' => 'x', 'refresh_token' => 'y', 'expires_in' => 36000]), '*/wallet' => Http::response(['status_code' => 200, 'data' => []])]);
        $this->actingAs($s->sales)->post('/settings/courier/connect')->assertForbidden();
        $go = fn () => $this->actingAs($s->admin)->post('/settings/courier/connect')->headers->get('Location');
        parse_str(parse_url($go(), PHP_URL_QUERY), $q);
        $this->assertSame('aplikasi', $q['client_id']);
        $this->get('/settings/courier/callback?code=abc&state=palsu')->assertSessionHasErrors('ship');
        $this->assertSame(0, CourierLink::count());
        // State yang gagal tak boleh dipakai semula.
        $this->get('/settings/courier/callback?code=abc&state='.$q['state'])->assertSessionHasErrors('ship');
        parse_str(parse_url($go(), PHP_URL_QUERY), $q);
        $this->get('/settings/courier/callback?code=abc&state='.$q['state'])->assertSessionHas('ok');
        $this->assertSame('x', CourierLink::first()->access_token);
        $this->delete('/settings/courier')->assertRedirect();
        $this->assertSame(0, CourierLink::count());
    }

    public function test_kedai_lain_dan_peranan(): void
    {
        $a = $this->linked('A');
        $this->api();
        $o = $this->order($a);
        $this->book($a, [$o->id => 'JT']);
        [$batch, $ship] = [CourierBatch::first()->id, Shipment::first()->id];
        $this->actingAs($a->sales)->get('/shipments/new')->assertForbidden();
        $this->get("/shipments/$batch")->assertForbidden();
        $b = $this->linked('B');
        $this->actingAs($b->store)->get("/shipments/$batch")->assertNotFound();
        $this->post("/shipments/$ship/cancel")->assertNotFound();
        $this->get("/shipments/labels?batch=$batch")->assertNotFound();
        $this->post('/shipments/pick', ['ids' => [$o->id]])->assertSessionHasErrors('ids');
        $this->get('/settings/courier')->assertForbidden();
    }

    public function test_label_digabung_dan_hanya_dari_easyparcel(): void
    {
        $s = $this->linked();
        $a = $this->order($s);
        $b = $this->order($s);
        $this->api(null, [self::LABEL => fn () => Http::response(EasyParcelDemo::label(Shipment::with('order')->first()))]);
        $this->book($s, [$a->id => 'JT', $b->id => 'JT']);
        $r = $this->get('/shipments/labels?batch='.CourierBatch::first()->id)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(2, preg_match_all('#/Type\s*/Page\b#', $r->getContent()));
        $this->assertNotNull($a->refresh()->printed_at);
        // Satu label rosak: yang lain masih keluar, dan yang rosak disenaraikan.
        Shipment::where('order_id', $b->id)->update(['label_url' => 'https://jahat.test/x.pdf']);
        $r = $this->post('/shipments/labels', ['ids' => [$a->id, $b->id]])->assertOk();
        $this->assertSame(2, preg_match_all('#/Type\s*/Page\b#', $r->getContent()));
        foreach (['http://easyparcel.com/a.pdf', 'https://easyparcel.com.jahat.test/a', 'https://s3-ap-southeast-1.amazonaws.com/lain/a.pdf', 'https://x@easyparcel.com/a', 'https://169.254.169.254/'] as $u) {
            $this->assertFalse(LabelPdf::trusted($u), $u);
        }
    }

    public function test_mod_cuba_tak_guna_internet_dan_mati_di_server_sebenar(): void
    {
        config(['services.easyparcel.demo' => true]);
        $s = $this->shop();
        Http::fake();
        $this->actingAs($s->admin)->post('/settings/courier/connect')->assertSessionHas('ok');
        $this->put('/settings/courier', ['name' => 'Kedai', 'phone' => '03-1111 2222', 'address' => '1, Jalan Contoh', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor', 'grams' => 300, 'length' => 20, 'width' => 15, 'height' => 10])->assertSessionHasNoErrors();
        $s->store->refresh();
        $a = $this->order($s);
        $this->book($s, [$a->id => 'DEMO-JT'])->assertRedirect();
        $id = Shipment::first()->id;
        foreach (range(1, 5) as $i) {
            $this->post('/shipments/refresh', ['ids' => [$id]])->assertSessionHasNoErrors();
        }
        $this->assertSame('done', $a->refresh()->status);
        $this->get("/shipments/labels?one=$a->id")->assertOk();
        Http::assertNothingSent();
        app()['env'] = 'production';
        $this->assertFalse(EasyParcel::demo());
        $this->post('/shipments/refresh', ['ids' => [$id]]);
        app()['env'] = 'testing';
    }

    public function test_order_belum_sedia_tak_ditempah(): void
    {
        $s = $this->linked();
        $this->api();
        $hold = $this->order($s, 1, ['address' => null, 'postcode' => null]);
        $self = $this->order($s, 1, ['courier' => 'self']);
        $this->assertNotNull(Order::find($hold->id)->hold);
        $this->actingAs($s->store)->post('/shipments/pick', ['ids' => [$hold->id, $self->id]])->assertSessionHasErrors('ids');
        $this->get('/shipments/new')->assertRedirect();
    }

    public function test_hantar_semula_yang_dihalang_tak_dianggap_gagal(): void
    {
        $s = $this->linked();
        $jawab = [504, 429, 401];
        $this->api(function () use (&$jawab) {
            return Http::response(['status_code' => $c = array_shift($jawab) ?? 401], $c);
        }, ['*/oauth/token' => Http::response([], 503)]);
        $o = $this->order($s, 1, ['pay' => 'paid']);
        $this->book($s, [$o->id => 'JT']);
        $b = CourierBatch::sole();
        $this->assertSame('unsure', $b->status);
        // Had permintaan dan sambungan luput tak kata apa-apa tentang tempahan yang pertama.
        foreach ([1, 2] as $_) {
            ShipDesk::send($b->fresh());
            $this->assertSame(['unsure', 'pending'], [$b->fresh()->status, Shipment::sole()->status]);
            $this->assertNotNull($b->fresh()->body);
        }
    }

    public function test_satu_tempahan_rosak_tak_menghalang_parcel_lain(): void
    {
        $s = $this->linked();
        $this->api(null, [
            '*/shipment/details*' => Http::response(['status_code' => 404, 'message' => 'Shipment not found'], 404),
            '*/shipment/tracking_status' => fn (Request $r) => Http::response(['status_code' => 200, 'data' => ['results' => [['status' => 'success', 'awb_number' => 'AWB2', 'latest_shipment_status_code' => Shipment::DELIVERED, 'latest_tracking_status' => 'Delivered']]]]),
        ]);
        $a = $this->order($s, 1, ['pay' => 'paid']);
        $b = $this->order($s, 1, ['pay' => 'paid']);
        $this->book($s, [$a->id => 'JT', $b->id => 'JT']);
        Shipment::where('order_id', $a->id)->update(['awb' => null]);
        Shipment::where('order_id', $b->id)->update(['awb' => 'AWB2']);
        try {
            ShipDesk::sync();
            $this->fail('Masalah patut dilaporkan.');
        } catch (CourierError) {
        }
        $this->assertSame(Shipment::DELIVERED, Shipment::where('order_id', $b->id)->sole()->track_code);
        $this->assertNotNull(Shipment::where('order_id', $a->id)->sole()->checked_at);
    }
}
