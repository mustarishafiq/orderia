<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Order;
use App\Support\Market\MarketError;
use App\Support\Market\TikTok;
use App\Support\MarketDesk;
use App\Support\OrderDesk;
use App\Support\Tenant;
use FPDF;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TikTokTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tiktok' => ['key' => 'kunci', 'secret' => 'rahsia', 'service' => '9988', 'demo' => false]]);
        Http::preventStrayRequests();
    }

    private function linked(string $n = 'A', int $stock = 10, array $x = []): object
    {
        $s = $this->shop($n, $stock);
        $s->m = MarketShop::create($x + ['user_id' => $s->admin->id, 'market' => 'tiktok', 'ext' => '700', 'claim' => 'tiktok:700', 'name' => "TikTok $n", 'access_token' => 'tok', 'refresh_token' => 'ref', 'cipher' => 'CIP', 'expires_at' => now()->addDays(3), 'since' => now()->subDay(), 'synced_at' => now()->subHour(), 'listed_at' => now()]);

        return $s;
    }

    /** Satu order dalam bentuk jawapan TikTok Shop. Setiap unit satu baris. */
    private function tt(string $id, string $status = 'AWAITING_SHIPMENT', array $x = [], int $qty = 2): array
    {
        $line = ['product_id' => '17', 'sku_id' => '171', 'product_name' => 'Sambal TikTok', 'sku_name' => '240 g', 'seller_sku' => 'SG-240', 'original_price' => '25.00', 'seller_discount' => '4.10', 'platform_discount' => '3.00', 'sale_price' => '17.90', 'package_id' => "P$id"];

        return $x + ['id' => $id, 'status' => $status, 'create_time' => now()->subHours(3)->timestamp, 'paid_time' => now()->subHours(2)->timestamp, 'rts_sla_time' => now()->addDays(2)->timestamp, 'is_on_hold_order' => false, 'shipping_type' => 'TIKTOK', 'fulfillment_type' => 'FULFILLMENT_BY_SELLER', 'shipping_provider' => 'J&T Express',
            'recipient_address' => ['name' => 'S***i', 'phone_number' => '(+60)12*****89', 'full_address' => '***, Kajang', 'postal_code' => '43000', 'district_info' => [['address_level' => 'L0', 'address_name' => 'Malaysia'], ['address_level' => 'L1', 'address_name' => 'Selangor'], ['address_level' => 'L2', 'address_name' => 'Kajang']]],
            'packages' => [['id' => "P$id"]], 'line_items' => array_fill(0, $qty, $line)];
    }

    /** TikTok Shop palsu: sebahagian laluan => medan data, atau closure. */
    private function api(array $of): void
    {
        Http::fake(fn (Request $r) => ($k = array_find_key($of, fn ($v, $k) => str_contains($r->url(), $k)))
            ? (is_callable($of[$k]) ? $of[$k]($r) : Http::response(['code' => 0, 'message' => 'Success', 'data' => $of[$k]]))
            : Http::response(['code' => 0, 'message' => 'Success', 'data' => []]));
    }

    private function take(object $s, array $d): ?Order
    {
        $this->in($s->team);

        return MarketDesk::take($s->m, TikTok::order($d));
    }

    private static function q(Request $r): array
    {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

        return $q;
    }

    public function test_tandatangan_ikut_dokumentasi(): void
    {
        // Contoh dalam dokumentasi TikTok Shop.
        config(['services.tiktok' => ['key' => 'abcdef', 'secret' => '123']]);
        $raw = '{"type":1,"tts_notification_id":"7380066284010030890","shop_id":"7495540735365777507","timestamp":1718305585,"data":{"is_on_hold_order":true,"order_id":"576653688135258178","order_status":"UNPAID","update_time":1718305585}}';
        $this->assertTrue(TikTok::genuine($raw, '5dec0f11ec2f6783b8deee53c9ffbf8d024302f7c7e7fa55a35d17629031ac05'));
        $this->assertFalse(TikTok::genuine($raw.' ', '5dec0f11ec2f6783b8deee53c9ffbf8d024302f7c7e7fa55a35d17629031ac05'));
        $this->assertSame(hash_hmac('sha256', '123/a/bapp_keyabcdefids1,2timestamp9{"x":1}123', '123'), TikTok::sign('/a/b', ['timestamp' => 9, 'ids' => '1,2', 'app_key' => 'abcdef'], '{"x":1}'));
        config(['services.tiktok.secret' => '']);
        $this->assertFalse(TikTok::genuine('b', hash_hmac('sha256', 'abcdefb', '')));
    }

    public function test_setiap_permintaan_ditandatangan_dengan_isi_yang_sebenar(): void
    {
        $s = $this->linked();
        $this->api([]);
        MarketDesk::sync($s->m);
        Http::assertSent(function (Request $r) {
            $q = self::q($r);
            $sign = $q['sign'];
            unset($q['sign']);

            return $r->hasHeader('x-tts-access-token', 'tok') && $q['shop_cipher'] === 'CIP' && $sign === TikTok::sign(parse_url($r->url(), PHP_URL_PATH), $q, $r->body());
        });
        $this->assertSame('CIP', $s->m->fresh()->cipher);
        $this->assertArrayNotHasKey('cipher', $s->m->toArray());
        $this->assertStringNotContainsString('CIP', (string) $s->m->fresh()->getRawOriginal('cipher'));
    }

    public function test_order_masuk_dengan_bilangan_harga_dan_alamat(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->tt('5700001'));
        // Penjual terima harga selepas diskaun penjual sahaja. Diskaun TikTok dibayar balik.
        $this->assertSame(['new', null, 'tiktok', 4180, 'jt', 'P5700001', 'Kajang', 'Selangor'], [$o->status, $o->hold, $o->channel, $o->total, $o->courier, $o->ext_package, $o->city, $o->state]);
        $this->assertSame([2, 2090, $s->p->id], [$o->items[0]->qty, $o->items[0]->price, $o->items[0]->product_id]);
        $this->assertSame(8, $s->p->fresh()->free());
        // Pembeli batalkan satu unit.
        $d = $this->tt('5700001');
        $d['line_items'][1]['display_status'] = 'CANCELLED';
        $o = $this->take($s, $d);
        $this->assertSame([1, 2090, 9], [$o->items[0]->qty, $o->total, $s->p->fresh()->free()]);
        $this->actingAs($s->admin)->get("/orders/$o->id")->assertOk()->assertSee('TikTok Shop')->assertDontSee('Shopee');
    }

    /** @return array<string,array{0:array,1:string}> */
    public static function senarai(): array
    {
        return ['belum bayar' => [['status' => 'UNPAID'], 'UNPAID'], 'tunggu' => [['status' => 'ON_HOLD'], 'ON_HOLD'], 'sedia' => [[], 'READY_TO_SHIP'], 'baru bayar' => [['paid_time' => time() - 60], 'ON_HOLD'],
            'separuh' => [['status' => 'PARTIALLY_SHIPPING'], 'RETRY_SHIP'], 'diatur' => [['status' => 'AWAITING_COLLECTION'], 'PROCESSED'], 'jalan' => [['status' => 'IN_TRANSIT'], 'SHIPPED'], 'sampai' => [['status' => 'DELIVERED'], 'TO_CONFIRM_RECEIVE'],
            'minta batal' => [['is_buyer_request_cancel' => true], 'IN_CANCEL'], 'dah batal' => [['status' => 'CANCELLED', 'is_buyer_request_cancel' => true], 'CANCELLED']];
    }

    #[DataProvider('senarai')]
    public function test_status_diterjemah(array $x, string $want): void
    {
        $this->assertSame($want, TikTok::order($this->tt('1', $x['status'] ?? 'AWAITING_SHIPMENT', $x))['status']);
    }

    public function test_order_dalam_tempoh_tunggu_simpan_stok_tapi_tak_boleh_disentuh(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->tt('5700002', 'ON_HOLD', ['recipient_address' => []]));
        $this->assertSame(['ON_HOLD', null, 8], [$o->ext_status, $o->hold, $s->p->fresh()->free()]);
        $this->assertSame([0, 0], [OrderDesk::advance([$o->id], 'new', $s->store), Order::query()->toArrange()->count()]);
        // Tempoh tamat tanpa perubahan pada order, jadi ia mesti ditanya semula.
        $this->api(['order/202507/orders' => ['orders' => [$this->tt('5700002')]]]);
        MarketDesk::sync($s->m);
        $o->refresh();
        $this->assertSame(['READY_TO_SHIP', 'Kajang'], [$o->ext_status, $o->city]);
        $this->assertSame(1, OrderDesk::advance([$o->id], 'new', $s->store));
    }

    public function test_pusingan_pertama_dan_halaman_seterusnya(): void
    {
        $s = $this->linked(stock: 50, x: ['synced_at' => null]);
        $ask = [];
        $this->api([
            'orders/search' => function (Request $r) use (&$ask) {
                $b = $r->data();
                $ask[] = $b['order_status'] ?? 'batal';
                $more = ($b['order_status'] ?? '') === 'AWAITING_SHIPMENT' && ! isset(self::q($r)['page_token']);

                return Http::response(['code' => 0, 'data' => ['orders' => ($b['order_status'] ?? '') === 'AWAITING_SHIPMENT' ? [['id' => $more ? '5700010' : '5700011']] : [], 'next_page_token' => $more ? 'NEXT=' : '']]);
            },
            'order/202507/orders' => fn (Request $r) => Http::response(['code' => 0, 'data' => ['orders' => array_map(fn ($id) => $this->tt($id), explode(',', self::q($r)['ids']))]]),
        ]);
        $this->assertSame(2, MarketDesk::sync($s->m));
        $this->assertSame(['UNPAID', 'ON_HOLD', 'AWAITING_SHIPMENT', 'AWAITING_SHIPMENT', 'PARTIALLY_SHIPPING', 'AWAITING_COLLECTION', 'batal'], $ask);
    }

    public function test_order_yang_tiktok_hantar_sendiri_tak_masuk(): void
    {
        $s = $this->linked();
        $this->api(['order/202507/orders' => ['orders' => [$this->tt('5700020', x: ['fulfillment_type' => 'FULFILLMENT_BY_TIKTOK']), $this->tt('5700021', x: ['shipping_type' => 'TIKTOK_DIGITAL']), $this->tt('5700022')]]]);
        $this->assertSame(1, MarketDesk::fetch($s->m, ['5700020', '5700021', '5700022']));
        $this->assertSame('5700022', Order::sole()->ext);
    }

    public function test_atur_penghantaran_sekali_bagi_setiap_parcel(): void
    {
        $s = $this->linked(stock: 50);
        $slot = ['start_time' => today()->addDay()->addHours(9)->timestamp, 'end_time' => today()->addDay()->addHours(18)->timestamp];
        // Dua order pembeli sama digabung dalam satu parcel, satu lagi ada dua parcel.
        $a = $this->take($s, $this->tt('5700030', x: ['packages' => [['id' => 'GABUNG']], 'line_items' => [['package_id' => 'GABUNG'] + $this->tt('x')['line_items'][0]]]));
        $b = $this->take($s, $this->tt('5700031', x: ['packages' => [['id' => 'GABUNG']], 'line_items' => [['package_id' => 'GABUNG'] + $this->tt('x')['line_items'][0]]]));
        $c = $this->take($s, $this->tt('5700032', x: ['packages' => [['id' => 'X1'], ['id' => 'X2']], 'line_items' => [['package_id' => 'X1'] + $this->tt('x')['line_items'][0], ['package_id' => 'X2'] + $this->tt('x')['line_items'][0]]]));
        $this->assertSame(['GABUNG', 'GABUNG', null], [$a->ext_package, $b->ext_package, $c->ext_package]);
        $sent = [];
        $this->api([
            'handover_time_slots' => ['can_pickup' => true, 'can_drop_off' => false, 'pickup_slots' => [['avaliable' => false, 'start_time' => 1, 'end_time' => 2], ['avaliable' => true] + $slot]],
            'packages/GABUNG/ship?' => function (Request $r) use (&$sent) {
                $sent[] = $r->data();

                return Http::response(['code' => 0, 'data' => []]);
            },
            'order/202507/orders' => ['orders' => [['tracking_number' => 'JT1'] + $this->tt('5700030'), ['line_items' => [['tracking_number' => 'JT1']]] + $this->tt('5700031')]],
        ]);
        $this->actingAs($s->store)->post('/market/ship/pick', ['ids' => [$a->id, $b->id, $c->id]])->assertRedirect('/market/ship');
        $this->get('/market/ship')->assertOk()->assertSee('TikTok Shop Seller Center')->assertSee('TikTok Shop ikut cara kutipan');
        // Pilihan di sini tak menghalang, sebab TikTok ikut tetapan penjual.
        $bad = MarketDesk::arrange(Order::whereIn('id', [$a->id, $b->id, $c->id])->with('shop')->get(), 'drop', null, $s->store);
        $this->assertSame([$c->id], array_keys($bad));
        $this->assertSame([['handover_method' => 'PICKUP', 'pickup_slot' => $slot]], $sent);
        $this->assertSame(['PROCESSED', 'JT1', 'JT1'], [$a->fresh()->ext_status, $a->fresh()->tracking, $b->fresh()->tracking]);
    }

    public function test_label_diambil_dari_alamat_selamat_sahaja_dan_sekali_bagi_parcel(): void
    {
        $s = $this->linked(stock: 50);
        $of = collect(['5700040', '5700041', '5700042', '5700043'])->map(function ($id, $i) use ($s) {
            $o = $this->take($s, $this->tt($id, 'AWAITING_COLLECTION', $i === 1 ? ['packages' => [['id' => 'P5700040']], 'line_items' => $this->tt('5700040')['line_items']] : []));
            $o->update(['tracking' => "JT$i"]);

            return $o;
        });
        $pdf = new FPDF;
        $pdf->AddPage();
        $file = $pdf->Output('S');
        $this->api([
            'packages/P5700040/shipping_documents' => ['doc_url' => 'https://dokumen.tiktokcdn.com/a.pdf'],
            'packages/P5700042/shipping_documents' => ['doc_url' => 'http://169.254.169.254/rahsia'],
            'packages/P5700043/shipping_documents' => fn () => Http::response(['code' => 21042102, 'message' => 'Documents couldn\'t be printed after pickup.']),
            'dokumen.tiktokcdn.com' => fn () => Http::response($file),
        ]);
        [$files, $bad] = MarketDesk::labels(Order::whereIn('id', $of->pluck('id'))->orderBy('id')->get());
        $this->assertSame([$file], $files);
        $this->assertSame(["#{$of[2]->number} (JT2)", "#{$of[3]->number} (JT3)"], $bad);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '169.254'));
        // Token kedai tak dihantar kepada pelayan fail.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'tiktokcdn') && ! $r->hasHeader('x-tts-access-token'));
    }

    public function test_batal_oleh_penjual_ikut_sebab_dan_jawapan_tiktok(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->tt('5700050'));
        $this->actingAs($s->admin)->get("/orders/$o->id")->assertSee('seller_cancel_reason_wrong_price')->assertDontSee('CUSTOMER_REQUEST');
        $state = 'CANCELLATION_REQUEST_PENDING';
        $this->api(['return_refund/202602/cancellations' => function () use (&$state) {
            return Http::response(['code' => 0, 'data' => ['cancel_id' => '1', 'cancel_status' => $state]]);
        }]);
        $this->post("/orders/$o->id/cancel", ['why' => 'OUT_OF_STOCK'])->assertSessionHasErrors('why');
        $this->post("/orders/$o->id/cancel", ['why' => 'seller_cancel_reason_out_of_stock'])->assertSessionHasErrors('market');
        $this->assertSame('new', $o->fresh()->status);
        $state = 'CANCELLATION_REQUEST_SUCCESS';
        $this->post("/orders/$o->id/cancel", ['why' => 'seller_cancel_reason_out_of_stock'])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 10], [$o->fresh()->status, $s->p->fresh()->free()]);
    }

    public function test_permintaan_batal_pembeli_masuk_dan_dijawab(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->tt('5700060'));
        $mahu = true;
        $sent = [];
        $this->api([
            'orders/search' => fn (Request $r) => Http::response(['code' => 0, 'data' => ['orders' => isset($r->data()['is_buyer_request_cancel']) && $mahu ? [['id' => '5700060']] : []]]),
            'order/202507/orders' => function () use (&$mahu) {
                return Http::response(['code' => 0, 'data' => ['orders' => [$this->tt('5700060', x: ['is_buyer_request_cancel' => $mahu, 'cancel_reason' => 'Tersalah beli'])]]]);
            },
            'cancellations/search' => ['cancellations' => [['cancel_id' => '900']]],
            'reject_reasons' => ['reasons' => [['name' => 'lain'], ['name' => 'seller_reject_apply_product_has_been_packed']]],
            'cancellations/900/' => function (Request $r) use (&$sent) {
                $sent[] = [basename((string) parse_url($r->url(), PHP_URL_PATH)), $r->data()];

                return Http::response(['code' => 0, 'data' => []]);
            },
        ]);
        MarketDesk::sync($s->m);
        $this->assertTrue($o->fresh()->wantsCancel());
        $this->assertSame('Tersalah beli', $o->events()->where('kind', 'asked')->value('note'));
        $this->actingAs($s->sales)->post("/market/orders/$o->id/answer", ['yes' => 0])->assertSessionHasNoErrors();
        $this->assertSame('READY_TO_SHIP', $o->fresh()->ext_status);
        MarketDesk::sync($s->m);
        $this->post("/market/orders/$o->id/answer", ['yes' => 1])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $o->fresh()->status);
        $this->assertSame([['reject', ['reject_reason' => 'seller_reject_apply_product_has_been_packed']], ['approve', []]], $sent);
    }

    public function test_iklan_dan_stok_termasuk_ralat_sebahagian(): void
    {
        $s = $this->linked(stock: 7, x: ['listed_at' => null, 'push_stock' => true]);
        $sku = fn ($id, $sku, $bins) => ['id' => $id, 'seller_sku' => $sku, 'price' => ['sale_price' => '20.90'], 'sales_attributes' => [['value_name' => $sku]], 'inventory' => array_map(fn ($b) => ['warehouse_id' => $b, 'quantity' => 3], $bins)];
        $sent = [];
        $this->api([
            'products/search' => fn (Request $r) => Http::response(['code' => 0, 'data' => ['products' => $r->data()['status'] === 'ACTIVATE' ? [['id' => '17']] : []]]),
            'inventory/update' => function (Request $r) use (&$sent) {
                $sent[] = $r->data();

                return Http::response(['code' => 0, 'data' => ['errors' => [['code' => 1, 'message' => 'umum', 'detail' => ['sku_id' => '172', 'extra_errors' => [['message' => 'Dalam promosi']]]]]]]);
            },
            'products/17' => ['id' => '17', 'title' => 'Sambal', 'package_weight' => ['unit' => 'KILOGRAM', 'value' => '0.4'], 'main_images' => [['thumb_urls' => ['https://p.tiktokcdn.com/a.jpg']]], 'skus' => [$sku('171', 'SG-240', ['G1']), $sku('172', 'SG-240', ['G1']), $sku('173', 'SG-240', ['G1', 'G2']), $sku('174', 'LAIN', ['G1'])]],
        ]);
        MarketDesk::sync($s->m);
        $l = Listing::orderBy('model_id')->get();
        $this->assertSame([400, 2090, 'https://p.tiktokcdn.com/a.jpg', 'G1', '', null], [$l[0]->grams, $l[0]->price, $l[0]->photo, $l[0]->warehouse, $l[2]->warehouse, $l[3]->product_id]);
        $this->assertSame([['skus' => [['id' => '171', 'inventory' => [['warehouse_id' => 'G1', 'quantity' => 7]]], ['id' => '172', 'inventory' => [['warehouse_id' => 'G1', 'quantity' => 7]]]]]], $sent);
        $this->assertSame([7, null, 'Dalam promosi', 6], [$l[0]->stock, $l[0]->error, $l[1]->error, $l[2]->stock]);
        $this->assertStringContainsString('beberapa gudang', $l[2]->error);
    }

    public function test_caj_sebenar_ditanya_sejam_sekali(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->tt('5700070', 'IN_TRANSIT'));
        $this->take($s, $this->tt('5700070', 'COMPLETED'));
        $ada = false;
        $this->api(['statement_transactions' => function () use (&$ada) {
            return Http::response(['code' => 0, 'data' => $ada ? ['settlement_amount' => '37.50', 'sku_transactions' => [['sku_id' => '1']]] : []]);
        }]);
        MarketDesk::sync($s->m);
        $this->assertNull($o->fresh()->market_fee);
        $ada = true;
        MarketDesk::sync($s->m);
        $this->assertNull($o->fresh()->market_fee);
        $this->travel(56)->minutes();
        MarketDesk::sync($s->m);
        $this->assertSame(430, $o->fresh()->market_fee);
    }

    public function test_sambung_beberapa_kedai_malaysia_sekaligus(): void
    {
        $s = $this->shop();
        $kedai = [['id' => '701', 'name' => 'Kedai Satu', 'region' => 'MY', 'cipher' => 'C1'], ['id' => '702', 'name' => 'Kedai Dua', 'region' => 'MY', 'cipher' => 'C2'], ['id' => '703', 'name' => 'Toko', 'region' => 'ID', 'cipher' => 'C3']];
        $this->api([
            'api/v2/token/get' => ['access_token' => 'baru', 'refresh_token' => 'baru-r', 'access_token_expire_in' => now()->addDays(7)->timestamp],
            'authorization/202309/shops' => function () use (&$kedai) {
                return Http::response(['code' => 0, 'data' => ['shops' => $kedai]]);
            },
        ]);
        $go = function ($u) {
            parse_str((string) parse_url($to = $this->actingAs($u)->post('/market/connect', ['market' => 'tiktok'])->headers->get('Location'), PHP_URL_QUERY), $q);
            $this->assertStringStartsWith('https://services.tiktokshop.com/open/authorize?service_id=9988', $to);

            return $q['state'];
        };
        $this->get('/market/callback?code=null&error=auth_denied&state='.$go($s->admin))->assertSessionHasErrors('market');
        $this->get('/market/callback?code=x&state='.$go($s->admin))->assertSessionHasNoErrors();
        $this->in($s->team);
        $this->assertSame([['701', 'C1', 'baru'], ['702', 'C2', 'baru']], MarketShop::orderBy('id')->get()->map(fn ($m) => [$m->ext, $m->cipher, $m->access_token])->all());
        $b = $this->shop('B');
        $this->get('/market/callback?code=x&state='.$go($b->admin))->assertSessionHasErrors('market');
        $kedai = [$kedai[2]];
        $this->get('/market/callback?code=x&state='.$go($b->admin))->assertSessionHasErrors('market');
        $this->assertSame(0, MarketShop::withoutGlobalScope('team')->where('team_id', $b->team->id)->count());
        $this->post('/market/connect', ['market' => 'lazada'])->assertSessionHasErrors('market');
    }

    public function test_token_dikongsi_diperbaharui_sekali_untuk_semua_kedai(): void
    {
        $s = $this->linked();
        $dua = MarketShop::create(['market' => 'tiktok', 'ext' => '701', 'claim' => 'tiktok:701', 'name' => 'Dua', 'access_token' => 'tok', 'refresh_token' => 'ref', 'cipher' => 'C2', 'expires_at' => now()->addDays(3), 'synced_at' => now(), 'listed_at' => now()]);
        $n = 0;
        $this->api([
            'token/refresh' => function (Request $r) use (&$n) {
                $n++;

                return Http::response(self::q($r)['refresh_token'] === 'ref' ? ['code' => 0, 'data' => ['access_token' => 'tok2', 'refresh_token' => 'ref2', 'access_token_expire_in' => now()->addDays(7)->timestamp]] : ['code' => 36004004, 'message' => 'refresh token is invalid']);
            },
            'orders/search' => fn (Request $r) => Http::response($r->hasHeader('x-tts-access-token', 'tok') ? ['code' => 105002, 'message' => 'Expired credentials'] : ['code' => 0, 'data' => []]),
        ]);
        MarketDesk::sync($s->m);
        MarketDesk::sync($dua->fresh());
        $this->assertSame([1, 'tok2', 'ref2'], [$n, $dua->fresh()->access_token, $dua->fresh()->refresh_token]);
        // Token pembaharuan yang ditolak bermaksud kena sambung semula.
        $s->m->fresh()->update(['refresh_token' => 'mati', 'expires_at' => now()]);
        try {
            MarketDesk::sync($s->m->fresh());
            $this->fail();
        } catch (MarketError) {
            $this->assertNotNull($s->m->fresh()->broken_at);
        }
        $this->assertNull($dua->fresh()->broken_at);
    }

    public function test_tiada_kebenaran_tak_putuskan_kedai(): void
    {
        $s = $this->linked();
        foreach ([['code' => 105005, 'message' => 'Access denied: scope'], ['code' => 36009004, 'message' => 'Invalid page_size']] as $bad) {
            Http::swap(new Factory);
            $this->api(['orders/search' => fn () => Http::response($bad)]);
            try {
                MarketDesk::sync($s->m->fresh());
                $this->fail();
            } catch (MarketError $e) {
                $this->assertStringContainsString($bad['message'], $e->getMessage());
            }
        }
        $this->assertNull($s->m->fresh()->broken_at);
    }

    public function test_berita_tiktok_disahkan_dan_ambil_order(): void
    {
        $s = $this->linked();
        $this->api(['order/202507/orders' => fn (Request $r) => Http::response(['code' => 0, 'data' => ['orders' => array_map(fn ($id) => $this->tt($id), explode(',', self::q($r)['ids']))]])]);
        $hook = function (array $d, ?string $sign = null) {
            $raw = json_encode($d);
            app(Tenant::class)->id = null;

            return $this->call('POST', '/webhooks/tiktok', [], [], [], ['HTTP_AUTHORIZATION' => $sign ?? hash_hmac('sha256', "kunci$raw", 'rahsia'), 'CONTENT_TYPE' => 'application/json'], $raw);
        };
        $d = ['type' => 1, 'shop_id' => '700', 'timestamp' => time(), 'data' => ['order_id' => '57000000080', 'order_status' => 'AWAITING_SHIPMENT']];
        $hook($d, 'palsu')->assertStatus(401);
        $hook($d)->assertOk()->assertContent('');
        $hook(['shop_id' => '999'] + $d)->assertOk();
        $hook(['type' => 4, 'data' => ['package_list' => [['order_id_list' => ['57000000081', '57000000082']]]]] + $d)->assertOk();
        $this->assertSame([$s->team->id, $s->team->id, $s->team->id], Order::withoutGlobalScope('team')->pluck('team_id')->all());
        $hook(['type' => 6, 'data' => []] + $d)->assertOk();
        $this->assertNotNull(MarketShop::withoutGlobalScope('team')->find($s->m->id)->broken_at);
    }

    public function test_mod_cuba_dua_marketplace_serentak(): void
    {
        config(['services.tiktok' => ['demo' => true], 'services.shopee' => ['demo' => true]]);
        $this->travelTo(today()->addHours(15));
        $s = $this->shop(stock: 200);
        foreach (['tiktok', 'shopee'] as $m) {
            $this->actingAs($s->admin)->post('/market/connect', ['market' => $m])->assertSessionHasNoErrors();
            $this->assertGreaterThan(5, Order::where('channel', $m)->count());
        }
        $this->get('/market')->assertOk()->assertDontSee('Start trial mode');
        $this->post('/market/listings/products')->assertSessionHasNoErrors();
        $this->get('/market/listings')->assertOk()->assertSee('TikTok Shop');
        $ids = Order::query()->toArrange()->pluck('id')->all();
        $this->post('/market/ship/pick', ['ids' => $ids])->assertRedirect('/market/ship');
        $this->get('/market/ship')->assertOk();
        $this->post('/market/ship', ['how' => 'pickup', 'day' => today()->addDay()->toDateString(), 'ids' => $ids])->assertRedirect('/market/ship');
        $this->assertSame(0, Order::query()->toArrange()->count());
        $this->assertSame(0, Order::whereIn('id', $ids)->whereNull('tracking')->count());
        $this->assertStringStartsWith('%PDF', $this->post('/shipments/labels', ['ids' => $ids])->assertOk()->getContent());
        // Yang masih dalam tempoh tunggu lepas sendiri selepas sejam.
        $wait = Order::where('ext_status', 'ON_HOLD')->pluck('id');
        $this->assertNotEmpty($wait);
        $this->travel(62)->minutes();
        MarketDesk::sync(MarketShop::firstWhere('market', 'tiktok'));
        $this->assertSame(0, Order::whereIn('id', $wait)->where('ext_status', 'ON_HOLD')->count());
        $this->get('/orders?tab=all&channel=tiktok')->assertOk();
        $this->app['env'] = 'production';
        $this->assertFalse(TikTok::demo());
    }
}
