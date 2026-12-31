<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Support\CodDesk;
use App\Support\Market\MarketError;
use App\Support\Market\Shopee;
use App\Support\MarketDesk;
use App\Support\OrderDesk;
use App\Support\ShipDesk;
use App\Support\Tenant;
use Closure;
use FPDF;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.shopee' => ['id' => '1001', 'key' => 'kunci-ujian', 'push_key' => null, 'sandbox' => false, 'demo' => false]]);
        Http::preventStrayRequests();
    }

    private function linked(string $n = 'A', int $stock = 10, array $x = []): object
    {
        $s = $this->shop($n, $stock);
        $s->m = MarketShop::create($x + ['user_id' => $s->admin->id, 'market' => 'shopee', 'ext' => $n === 'A' ? '55' : '56', 'claim' => 'shopee:55', 'name' => "Shopee $n", 'access_token' => 'tok', 'refresh_token' => 'ref', 'expires_at' => now()->addHours(3), 'since' => now()->subDay(), 'synced_at' => now()->subHour(), 'listed_at' => now()]);

        return $s;
    }

    /** Satu order dalam bentuk jawapan Shopee. */
    private function sp(string $sn, string $status = 'READY_TO_SHIP', array $x = [], int $qty = 2, string $sku = 'SG-240'): array
    {
        return $x + ['order_sn' => $sn, 'order_status' => $status, 'create_time' => now()->subMinutes(30)->timestamp, 'pay_time' => now()->subMinutes(20)->timestamp, 'ship_by_date' => now()->addDays(2)->timestamp, 'shipping_carrier' => 'SPX Express',
            'recipient_address' => ['name' => 'S****i', 'phone' => '******89', 'city' => 'Kajang', 'state' => 'Selangor', 'zipcode' => '43000', 'full_address' => '****, 43000 Kajang'], 'package_list' => [['package_number' => "P$sn"]],
            'item_list' => [['item_id' => 7, 'model_id' => 0, 'item_name' => 'Sambal Shopee', 'item_sku' => $sku, 'model_quantity_purchased' => $qty, 'model_original_price' => 25, 'model_discounted_price' => 20.90]]];
    }

    /** Shopee palsu: laluan => medan response, atau closure. */
    private function api(array $of): void
    {
        Http::fake(fn (Request $r) => ($k = array_find_key($of, fn ($v, $k) => str_contains($r->url(), "/api/v2/$k")))
            ? (is_callable($of[$k]) ? $of[$k]($r) : Http::response(['error' => '', 'response' => $of[$k]]))
            : Http::response(['error' => '', 'response' => []]));
    }

    private function take(object $s, array $d): ?Order
    {
        $this->in($s->team);

        return MarketDesk::take($s->m, Shopee::order($d));
    }

    public function test_order_masuk_dengan_stok_harga_dan_tanpa_pelanggan(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->sp('A1'));
        $this->assertSame(['new', null, 4180, 4180, 'spx', true], [$o->status, $o->hold, $o->subtotal, $o->total, $o->courier, $o->stock_held]);
        $this->assertNull($o->customer_id);
        $this->assertSame([900, $s->p->id], [$o->items[0]->cost, $o->items[0]->product_id]);
        $this->assertSame(8, $s->p->fresh()->free());
        // Kali kedua tak buat order baru atau tolak stok lagi.
        $this->take($s, $this->sp('A1'));
        $this->assertSame([1, 8], [Order::count(), $s->p->fresh()->free()]);
        // Tak pernah masuk duit COD atau tempahan EasyParcel.
        $this->assertSame(0, ShipDesk::ready([$o->id])->count());
        OrderDesk::advance([$o->id], 'new', $s->store);
        $this->take($s, $this->sp('A1', 'COMPLETED', ['cod' => true]));
        $this->assertSame(0, CodDesk::owed('due')->count());
    }

    public function test_status_ikut_shopee_sampai_selesai_dan_caj_masuk_laporan(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->sp('B1', 'UNPAID'));
        $this->assertSame(['unpaid', null, 8], [$o->hold, $o->paid_at, $s->p->fresh()->free()]);
        $this->assertSame(0, OrderDesk::advance([$o->id], 'new', $s->store));
        $o = $this->take($s, $this->sp('B1'));
        $this->assertNull($o->hold);
        $this->assertNotNull($o->paid_at);
        // Siap pack, tapi belum diatur di Shopee: tak boleh diserah.
        OrderDesk::advance([$o->id], 'new', $s->store);
        OrderDesk::advance([$o->id], 'processing', $s->store);
        $this->assertSame(0, OrderDesk::advance([$o->id], 'ready', $s->store));
        $this->assertSame('ready', $o->fresh()->status);
        $o = $this->take($s, $this->sp('B1', 'SHIPPED'));
        $this->assertSame(['shipped', 8, 0], [$o->status, $s->p->fresh()->on_hand, $s->p->fresh()->reserved]);
        $this->assertSame(0, OrderDesk::advance([$o->id], 'shipped', $s->store));
        $this->assertSame('done', $this->take($s, $this->sp('B1', 'COMPLETED'))->status);
        $this->api(['order/get_order_list' => ['order_list' => [], 'more' => false], 'payment/get_escrow_detail_batch' => [['escrow_detail' => ['order_sn' => 'B1', 'order_income' => ['escrow_amount' => 37.5]]]]]);
        MarketDesk::sync($s->m);
        $this->assertSame(430, $o->fresh()->market_fee);
        $this->actingAs($s->admin)->get('/reports')->assertOk()->assertSee('-RM4.30');
        $this->get("/orders/$o->id")->assertOk()->assertSee('RM37.50');
    }

    public function test_batal_di_shopee_pulangkan_stok_atau_buka_pulangan(): void
    {
        $s = $this->linked();
        $this->take($s, $this->sp('C1'));
        $o = $this->take($s, $this->sp('C1', 'CANCELLED'));
        $this->assertSame(['cancelled', 10], [$o->status, $s->p->fresh()->free()]);
        $o = $this->take($s, $this->sp('C2', 'SHIPPED'));
        $this->assertSame('shipped', $o->status);
        $this->take($s, $this->sp('C2', 'CANCELLED'));
        $this->take($s, $this->sp('C2', 'CANCELLED'));
        $this->assertSame([1, 'undelivered', 'waiting'], [OrderReturn::count(), OrderReturn::first()->reason, OrderReturn::first()->status]);
        // Order yang dah batal atau dah keluar sebelum kedai disambung tak diambil.
        $this->assertNull($this->take($s, $this->sp('C3', 'CANCELLED')));
        $this->assertNull($this->take($s, $this->sp('C4', 'SHIPPED', ['create_time' => now()->subDays(5)->timestamp])));
        $this->assertNotNull($this->take($s, $this->sp('C5', 'READY_TO_SHIP', ['create_time' => now()->subDays(5)->timestamp])));
    }

    public function test_iklan_tanpa_padanan_tahan_order_sampai_dipadankan(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->sp('D1', sku: 'LAIN'));
        $this->assertSame(['link', false, null], [$o->hold, $o->stock_held, $o->items[0]->product_id]);
        $l = Listing::first();
        // Shopee dah hantar semasa order masih tersangkut.
        $this->take($s, $this->sp('D1', 'SHIPPED', sku: 'LAIN'));
        $this->assertSame('new', $o->fresh()->status);
        $this->actingAs($s->admin)->get('/market/listings')->assertOk()->assertSee('Sambal Shopee');
        $this->get('/orders?tab=hold&hold=link')->assertOk()->assertSee('D1');
        $this->get("/orders/$o->id")->assertOk();
        $this->put("/market/listings/$l->id", ['product' => $s->p->id])->assertSessionHasNoErrors();
        $o->refresh();
        $this->assertSame(['shipped', null, 900, 8], [$o->status, $o->hold, $o->items[0]->cost, $s->p->fresh()->on_hand]);
    }

    public function test_cipta_produk_daripada_iklan_kekalkan_baki_shopee(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->sp('E1', sku: 'baru-1'));
        Listing::query()->update(['stock' => 30]);
        $this->actingAs($s->admin)->post('/market/listings/products')->assertSessionHasNoErrors();
        $p = Product::firstWhere('sku', 'BARU-1');
        $this->assertSame([32, 30, 2500], [$p->on_hand, $p->free(), $p->price]);
        $this->assertNull($o->fresh()->hold);
    }

    public function test_stok_tak_cukup_dan_dua_iklan_satu_produk(): void
    {
        $s = $this->linked(stock: 3);
        $d = $this->sp('F1', qty: 2);
        $d['item_list'][] = ['item_id' => 8, 'model_id' => 81, 'item_sku' => '', 'model_sku' => 'sg-240', 'model_name' => 'Kombo', 'model_quantity_purchased' => 2] + $d['item_list'][0];
        $o = $this->take($s, $d);
        $this->assertSame(['stock', 0], [$o->hold, $s->p->fresh()->reserved]);
        OrderDesk::adjust($s->p, 1, false, $s->store);
        $this->assertSame([null, 4], [$o->fresh()->hold, $s->p->fresh()->reserved]);
        // Pembeli batalkan satu barang sahaja.
        $d['item_list'][1]['active_qty'] = 0;
        $o = $this->take($s, $d);
        $this->assertSame([1, 2, 4180], [$o->items()->count(), $s->p->fresh()->reserved, $o->total]);
    }

    public function test_pusingan_ambil_order_iklan_kemudian_hantar_stok(): void
    {
        $s = $this->linked(x: ['push_stock' => true, 'listed_at' => null]);
        $sent = null;
        $this->api([
            'order/get_order_list' => fn (Request $r) => Http::response(['error' => '', 'response' => str_contains($r->url(), 'cursor=c2') ? ['more' => false, 'next_cursor' => '', 'order_list' => [['order_sn' => 'G2']]] : ['more' => true, 'next_cursor' => 'c2', 'order_list' => [['order_sn' => 'G1']]]]),
            'order/get_order_detail' => fn (Request $r) => Http::response(['error' => '', 'response' => ['order_list' => [$this->sp(str_contains($r->url(), 'G1') ? 'G1' : 'G2')]]]),
            'product/get_item_list' => fn (Request $r) => Http::response(['error' => '', 'response' => str_contains($r->url(), 'UNLIST') ? ['item' => []] : ['item' => [['item_id' => 7], ['item_id' => 9], ['item_id' => 10]], 'has_next_page' => false]]),
            'product/get_item_base_info' => ['item_list' => [
                ['item_id' => 7, 'item_name' => 'Sambal', 'item_sku' => 'SG-240', 'has_model' => false, 'weight' => '0.24', 'price_info' => [['original_price' => 25]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 99]]],
                ['item_id' => 9, 'item_name' => 'Kerepek', 'has_model' => true, 'image' => ['image_url_list' => ['http://jahat.test/x"']]],
                ['item_id' => 10, 'item_name' => 'Gudang Shopee', 'is_fulfillment_by_shopee' => true]]],
            'product/get_model_list' => ['tier_variation' => [['option_list' => [['option' => 'Masin'], ['option' => 'Manis']]]], 'model' => [
                ['model_id' => 91, 'model_sku' => 'KP-1', 'tier_index' => [0], 'price_info' => [['original_price' => 12]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 5]]],
                ['model_id' => 92, 'model_sku' => 'KP-2', 'tier_index' => [1], 'is_fulfillment_by_shopee' => true]]],
            'product/update_stock' => function (Request $r) use (&$sent) {
                $sent[] = $r->data();

                return Http::response(['error' => '', 'response' => ['success_list' => [['model_id' => 0]], 'failure_list' => []]]);
            },
        ]);
        $this->assertSame(2, MarketDesk::sync($s->m));
        // Dua order dah tolak 4 unit sebelum stok dihantar.
        $this->assertSame([['item_id' => 7, 'stock_list' => [['model_id' => 0, 'seller_stock' => [['stock' => 6]]]]]], $sent);
        $this->assertSame([6, 240], [Listing::firstWhere('item_id', 7)->stock, Listing::firstWhere('item_id', 7)->grams]);
        $k = Listing::where('item_id', 9)->get();
        $this->assertSame(['Masin'], $k->pluck('variant')->all());
        $this->assertNull($k[0]->photo);
        $this->assertFalse(Listing::where('item_id', 10)->exists());
        // Tiada perubahan, tiada penghantaran kedua.
        MarketDesk::sync($s->m->refresh());
        $this->assertCount(1, $sent);
    }

    public function test_tandatangan_dan_pembaharuan_token(): void
    {
        $s = $this->linked(x: ['expires_at' => now()->subMinute()]);
        $this->api(['auth/access_token/get' => fn () => Http::response(['error' => '', 'access_token' => 'tok2', 'refresh_token' => 'ref2', 'expire_in' => 14400]), 'order/get_order_detail' => ['order_list' => []]]);
        MarketDesk::fetch($s->m, ['X1234567']);
        $this->assertSame(['tok2', 'ref2'], [$s->m->fresh()->access_token, $s->m->fresh()->refresh_token]);
        Http::assertSent(function (Request $r) use ($s) {
            parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);
            $path = parse_url($r->url(), PHP_URL_PATH);

            return str_ends_with($path, 'get_order_detail') && $q['sign'] === hash_hmac('sha256', "1001$path{$q['timestamp']}tok2{$s->m->ext}", 'kunci-ujian') && $q['shop_id'] === $s->m->ext;
        });
        $this->assertStringNotContainsString('tok2', (string) \DB::table('market_shops')->value('access_token'));
    }

    public function test_token_ditolak_putuskan_sambungan_tapi_gangguan_tidak(): void
    {
        $s = $this->linked(x: ['expires_at' => now()->subMinute()]);
        $n = 0;
        $this->api(['auth/access_token/get' => function () use (&$n) {
            return $n++ ? Http::response(['error' => 'error_auth', 'message' => 'Invalid refresh_token.'], 403) : Http::response('', 502);
        }]);
        foreach ([false, true] as $broken) {
            try {
                MarketDesk::fetch($s->m->refresh(), ['X1234567']);
                $this->fail('Patut gagal');
            } catch (MarketError) {
                $this->assertSame($broken, $s->m->fresh()->broken_at !== null);
            }
        }
        $this->actingAs($s->admin)->get('/market')->assertOk()->assertSee(__('Connect again'));
    }

    public function test_sambung_kedai_dengan_state_dan_satu_syarikat(): void
    {
        $s = $this->shop();
        $this->api(['auth/token/get' => fn () => Http::response(['error' => '', 'access_token' => 'a', 'refresh_token' => 'r', 'expire_in' => 14400]), 'shop/get_shop_info' => fn () => Http::response(['error' => '', 'shop_name' => 'Kedai Sebenar'])]);
        $to = $this->actingAs($s->admin)->post('/market/connect', ['market' => 'shopee'])->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->assertStringStartsWith('https://open.shopee.com/auth?', $to);
        $this->get('/market/callback?code=x&shop_id=77&state=palsu')->assertSessionHasErrors('market');
        $this->assertSame(0, MarketShop::count());
        $to = $this->post('/market/connect', ['market' => 'shopee'])->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->get("/market/callback?code=x&shop_id=77&state={$q['state']}")->assertSessionHasNoErrors();
        $this->assertSame(['Kedai Sebenar', 'shopee:77'], [MarketShop::first()->name, MarketShop::first()->claim]);
        // Syarikat lain tak boleh rampas kedai yang sama.
        $b = $this->shop('B');
        $to = $this->actingAs($b->admin)->post('/market/connect', ['market' => 'shopee'])->headers->get('Location');
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        $this->get("/market/callback?code=x&shop_id=77&state={$q['state']}")->assertSessionHasErrors('market');
        $this->assertSame(1, MarketShop::withoutGlobalScope('team')->count());
    }

    private function ready(object $s, string ...$sn): array
    {
        return array_map(fn ($x) => $this->take($s, $this->sp($x))->id, $sn);
    }

    public function test_atur_penghantaran_banyak_order_dengan_sebab_gagal(): void
    {
        $s = $this->linked();
        $day = today()->addDay();
        $ids = $this->ready($s, 'H1', 'H2', 'H3');
        $sent = [];
        $this->api([
            'logistics/get_shipping_parameter' => fn (Request $r) => Http::response(str_contains($r->url(), 'order_sn=H3') ? ['error' => 'logistics.error', 'message' => 'Order is on hold'] : ['error' => '', 'response' => ['info_needed' => ['pickup' => ['address_id', 'pickup_time_id'], 'dropoff' => []],
                'pickup' => ['address_list' => [['address_id' => 5, 'address_flag' => ['pickup_address'], 'time_slot_list' => [['date' => $day->timestamp + 3600, 'pickup_time_id' => 'T1'], ['date' => $day->timestamp + 7200, 'pickup_time_id' => 'T2', 'flags' => ['recommended']]]]]]]]),
            'logistics/ship_order' => function (Request $r) use (&$sent) {
                $sent[] = $r->data();

                return Http::response($r['order_sn'] === 'H2' ? ['error' => 'logistics.fail', 'message' => 'Slot penuh'] : ['error' => '', 'message' => '']);
            },
            'logistics/get_tracking_number' => ['tracking_number' => 'SPXMY1'],
        ]);
        $this->actingAs($s->store)->post('/market/ship/pick', ['ids' => $ids])->assertRedirect('/market/ship');
        $this->get('/market/ship')->assertOk()->assertSee('Order is on hold');
        $this->post('/market/ship', ['how' => 'pickup', 'day' => $day->toDateString(), 'ids' => $ids])->assertRedirect('/market/ship');
        $this->assertContains(['order_sn' => 'H1', 'package_number' => 'PH1', 'pickup' => ['address_id' => 5, 'pickup_time_id' => 'T2']], $sent);
        $this->assertCount(2, $sent);
        $this->get('/market/ship')->assertOk()->assertSee('Slot penuh');
        [$a, $b] = [Order::find($ids[0]), Order::find($ids[1])];
        $this->assertSame(['PROCESSED', 'SPXMY1', null], [$a->ext_status, $a->tracking, $b->arranged_at]);
        // Yang dah diatur tak boleh dihantar dua kali.
        $this->post('/market/ship', ['how' => 'pickup', 'day' => $day->toDateString(), 'ids' => [$a->id]]);
        $this->assertCount(2, $sent);
        // Selepas diatur, order boleh diserah.
        foreach (['new', 'processing', 'ready'] as $from) {
            $this->assertSame(1, OrderDesk::advance([$a->id], $from, $s->store));
        }
    }

    public function test_hantar_sendiri_kirim_objek_kosong(): void
    {
        $s = $this->linked();
        $ids = $this->ready($s, 'I1');
        $raw = '';
        $this->api(['logistics/get_shipping_parameter' => ['info_needed' => ['dropoff' => []]], 'logistics/ship_order' => function (Request $r) use (&$raw) {
            $raw = $r->body();

            return Http::response(['error' => '']);
        }]);
        $this->assertSame([], MarketDesk::arrange(Order::whereIn('id', $ids)->with('shop')->get(), 'drop', null, $s->store));
        $this->assertStringContainsString('"dropoff":{}', $raw);
    }

    public function test_label_rasmi_shopee_dan_yang_gagal_tak_halang_yang_lain(): void
    {
        $s = $this->linked();
        $ids = $this->ready($s, 'J1', 'J2', 'J3', 'J4');
        Order::whereIn('id', $ids)->update(['ext_status' => 'PROCESSED', 'arranged_at' => now(), 'tracking' => 'T1', 'courier' => 'market']);
        $pdf = tap(new FPDF, fn ($p) => $p->AddPage())->Output('S');
        $list = fn (Request $r, Closure $f) => Http::response(['error' => '', 'response' => ['result_list' => array_map(fn ($o) => $o + $f($o['order_sn']), $r['order_list'])]]);
        $made = [];
        $this->api([
            'logistics/get_shipping_document_parameter' => fn ($r) => $list($r, fn ($sn) => ['suggest_shipping_document_type' => 'NORMAL_AIR_WAYBILL', 'selectable_shipping_document_type' => $sn === 'J4' ? ['NORMAL_AIR_WAYBILL'] : ['NORMAL_AIR_WAYBILL', 'THERMAL_AIR_WAYBILL']]),
            'logistics/create_shipping_document' => function ($r) use ($list, &$made) {
                $made[] = array_column($r['order_list'], 'shipping_document_type', 'order_sn');

                return $list($r, fn () => []);
            },
            'logistics/get_shipping_document_result' => fn ($r) => $list($r, fn ($sn) => ['status' => $sn === 'J3' ? 'FAILED' : 'READY']),
            // J1 dan J2 guna courier berlainan, jadi Shopee tolak kalau diminta bersama.
            'logistics/download_shipping_document' => fn ($r) => count($r['order_list']) > 1 ? Http::response(['error' => 'logistics.packages_can_not_download_together', 'message' => 'x']) : Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
        ]);
        [$files, $bad] = MarketDesk::labels(Order::whereIn('id', $ids)->get());
        $this->assertSame([['J1' => 'THERMAL_AIR_WAYBILL', 'J2' => 'THERMAL_AIR_WAYBILL', 'J3' => 'THERMAL_AIR_WAYBILL'], ['J4' => 'NORMAL_AIR_WAYBILL']], $made);
        $this->assertCount(3, $files);
        $this->assertSame(['#'.Order::find($ids[2])->number.' (T1)'], $bad);
        $r = $this->actingAs($s->store)->post('/orders/labels', ['ids' => $ids])->assertOk();
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertNotNull(Order::find($ids[0])->printed_at);
    }

    public function test_app_tanpa_kebenaran_tak_putuskan_kedai(): void
    {
        $s = $this->linked();
        $say = 'No permission to current api.';
        $this->api(['auth/access_token/get' => fn () => Http::response(['error' => '', 'access_token' => 'baru', 'refresh_token' => 'r2', 'expire_in' => 14400]), 'order/get_order_detail' => function () use (&$say) {
            return Http::response(['error' => 'error_auth', 'message' => $say], 403);
        }]);
        foreach ([false => $say, true => 'Invalid access_token.'] as $broken => $say) {
            try {
                MarketDesk::fetch($s->m->refresh(), ['X1234567']);
                $this->fail('Patut gagal');
            } catch (MarketError) {
                $this->assertSame((bool) $broken, $s->m->fresh()->broken_at !== null);
            }
        }
    }

    public function test_pembeli_minta_batal_halang_proses_sampai_dijawab(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->sp('K1'));
        $o = $this->take($s, $this->sp('K1', 'IN_CANCEL', ['buyer_cancel_reason' => 'Tersalah beli']));
        $this->assertSame(0, OrderDesk::advance([$o->id], 'new', $s->store));
        $this->actingAs($s->sales)->get('/orders?tab=hold&hold=cancel')->assertOk()->assertSee('K1');
        $this->get("/orders/$o->id")->assertOk()->assertSee('Tersalah beli');
        $this->api(['order/handle_buyer_cancellation' => fn (Request $r) => Http::response(['error' => '', 'response' => ['op' => $r['operation']]])]);
        $this->post("/market/orders/$o->id/answer", ['yes' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['new', 'READY_TO_SHIP'], [$o->fresh()->status, $o->fresh()->ext_status]);
        $o->fresh()->update(['ext_status' => 'IN_CANCEL']);
        $this->post("/market/orders/$o->id/answer", ['yes' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 10], [$o->fresh()->status, $s->p->fresh()->free()]);
    }

    public function test_batal_oleh_penjual_hanya_jika_shopee_setuju(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->sp('L1'));
        $ok = false;
        $this->api(['order/cancel_order' => function () use (&$ok) {
            return Http::response($ok ? ['error' => ''] : ['error' => 'order.fail', 'message' => 'Tak boleh batal']);
        }]);
        $this->actingAs($s->sales)->post("/orders/$o->id/cancel")->assertSessionHasErrors('why');
        $this->post("/orders/$o->id/cancel", ['why' => 'OUT_OF_STOCK'])->assertSessionHasErrors('market');
        $this->assertSame('new', $o->fresh()->status);
        $ok = true;
        $this->post("/orders/$o->id/cancel", ['why' => 'OUT_OF_STOCK'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $o->fresh()->status);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'cancel_order') && $r['item_list'] === [['item_id' => 7, 'model_id' => 0]]);
    }

    public function test_butiran_order_shopee_tak_boleh_diubah(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->sp('M1'));
        $this->actingAs($s->sales)->put("/orders/$o->id", ['name' => 'Lain', 'courier' => 'jt', 'note' => 'Balut elok'])->assertSessionHasNoErrors();
        $this->assertSame(['S****i', 'spx', 'Balut elok'], [$o->fresh()->name, $o->fresh()->courier, $o->fresh()->note]);
        $this->put("/orders/$o->id/tracking", ['tracking' => 'SAYA']);
        $this->assertNull($o->fresh()->tracking);
        $this->get("/orders/$o->id")->assertOk()->assertDontSee('wa.me')->assertDontSee('tel:+');
    }

    public function test_berita_shopee_perlu_tandatangan_sah(): void
    {
        $s = $this->linked();
        $this->api(['order/get_order_detail' => ['order_list' => [$this->sp('N1234567')]]]);
        $hook = function (array $d, ?string $sign = null) {
            $raw = json_encode($d);
            app(Tenant::class)->id = null;

            return $this->call('POST', '/webhooks/shopee', [], [], [], ['HTTP_AUTHORIZATION' => $sign ?? hash_hmac('sha256', route('webhooks.shopee')."|$raw", 'kunci-ujian'), 'CONTENT_TYPE' => 'application/json'], $raw);
        };
        $d = ['code' => 3, 'shop_id' => 55, 'timestamp' => time(), 'data' => ['ordersn' => 'N1234567', 'status' => 'READY_TO_SHIP']];
        $hook($d, 'palsu')->assertStatus(401);
        $this->assertSame(0, Order::withoutGlobalScope('team')->count());
        $hook($d)->assertOk()->assertContent('');
        $this->assertSame($s->team->id, Order::withoutGlobalScope('team')->sole()->team_id);
        $hook(['shop_id' => 999] + $d)->assertOk();
        $hook(['code' => 2, 'shop_id' => 55])->assertOk();
        $this->assertNotNull(MarketShop::withoutGlobalScope('team')->find($s->m->id)->broken_at);
        config(['services.shopee.key' => '']);
        $this->assertFalse(Shopee::genuine('u', 'b', hash_hmac('sha256', 'u|b', '')));
    }

    public function test_syarikat_dan_peranan_diasingkan(): void
    {
        $a = $this->linked();
        $o = $this->take($a, $this->sp('O1'));
        $l = Listing::first();
        $b = $this->shop('B');
        $this->actingAs($b->admin)->post("/market/{$a->m->id}/sync")->assertNotFound();
        $this->delete("/market/{$a->m->id}")->assertNotFound();
        $this->put("/market/listings/$l->id", ['product' => $b->p->id])->assertNotFound();
        $this->post("/market/orders/$o->id/refresh")->assertNotFound();
        $this->actingAs($a->admin)->put("/market/listings/$l->id", ['product' => $b->p->id])->assertNotFound();
        foreach ([$a->sales, $a->store] as $u) {
            $this->actingAs($u)->get('/market')->assertForbidden();
        }
        $this->actingAs($a->sales)->post('/market/ship/pick', ['ids' => [$o->id]])->assertForbidden();
    }

    public function test_kedai_bermasalah_naik_ke_atas(): void
    {
        $s = $this->linked();
        $s->m->update(['name' => 'Kedai Sihat']);
        foreach (['Kedai Gagal' => ['error' => 'Tak menjawab'], 'Kedai Putus' => ['broken_at' => now()]] as $n => $x) {
            $k = $s->m->replicate();
            $k->forceFill($x + ['name' => $n, 'ext' => $n, 'claim' => $n])->save();
        }
        $this->actingAs($s->admin)->get('/market')->assertOk()->assertSeeInOrder(['Kedai Putus', 'Kedai Gagal', 'Kedai Sihat']);
    }

    public function test_putus_dan_sambung_semula_tak_gandakan_order(): void
    {
        $s = $this->linked();
        $o = $this->take($s, $this->sp('Q1'));
        $this->actingAs($s->admin)->delete("/market/{$s->m->id}")->assertRedirect('/market');
        $m = $s->m->fresh();
        $this->assertSame([null, null], [$m->claim, $m->access_token]);
        $this->get("/orders/$o->id")->assertOk();
        $this->post("/market/orders/$o->id/refresh")->assertSessionHasErrors('market');
        $this->assertNotNull(Order::find($o->id)->market_shop_id);
    }

    public function test_mod_cuba_jalan_dari_order_sampai_label(): void
    {
        config(['services.shopee' => ['demo' => true]]);
        $s = $this->shop(stock: 200);
        $this->actingAs($s->admin)->post('/market/connect', ['market' => 'shopee'])->assertSessionHasNoErrors();
        $this->assertGreaterThan(5, Order::whereNotNull('ext')->count());
        $this->post('/market/listings/products')->assertSessionHasNoErrors();
        $this->assertSame(0, Order::where('hold', 'link')->count());
        $ids = Order::query()->toArrange()->pluck('id')->all();
        // Satu butang di halaman Kedai ambil semua yang menunggu.
        $this->get('/market')->assertOk()->assertSee('name="waiting"', false);
        $this->post('/market/ship/pick', ['waiting' => 1])->assertRedirect('/market/ship')->assertSessionHas('atur', fn ($p) => $p['skip'] === 0 && collect($p['ids'])->sort()->values()->all() === collect($ids)->sort()->values()->all());
        $this->get('/market/ship')->assertOk();
        $this->post('/market/ship', ['how' => 'pickup', 'day' => today()->addDay()->toDateString(), 'ids' => $ids])->assertRedirect('/market/ship');
        $this->assertSame(0, Order::query()->toArrange()->count());
        $this->get('/market')->assertOk()->assertDontSee('name="waiting"', false);
        $this->assertStringStartsWith('%PDF', $this->post('/shipments/labels', ['ids' => $ids])->assertOk()->getContent());
        $this->put('/market/'.MarketShop::first()->id.'/stock', ['on' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, Listing::query()->stale()->count());
        // Mod cuba tak pernah jalan di server sebenar.
        $this->app['env'] = 'production';
        $this->assertFalse(Shopee::demo());
    }

    public function test_kedai_yang_diputuskan_tak_tersenarai_lagi(): void
    {
        config(['services.shopee' => ['demo' => true]]);
        $s = $this->shop(stock: 200);
        $this->actingAs($s->admin)->post('/market/connect', ['market' => 'shopee'])->assertSessionHasNoErrors();
        $k = MarketShop::first();
        $this->get('/market')->assertOk()->assertSee("/market/$k->id/sync");
        $this->delete("/market/$k->id")->assertSessionHasNoErrors();
        $this->get('/market')->assertOk()->assertDontSee("/market/$k->id/sync");
        $this->assertSame([1, 0], [MarketShop::count(), MarketShop::open()->count()]);
    }

    public function test_caj_ditanya_bergilir(): void
    {
        $s = $this->linked();
        foreach (['L1', 'L2'] as $sn) {
            foreach (['READY_TO_SHIP', 'SHIPPED', 'COMPLETED'] as $x) {
                $o = $this->take($s, $this->sp($sn, $x));
                $x === 'READY_TO_SHIP' && OrderDesk::advance([$o->id], 'new', $s->store) && OrderDesk::advance([$o->id], 'processing', $s->store);
            }
        }
        $this->api(['order/get_order_list' => ['order_list' => [], 'more' => false], 'payment/get_escrow_detail_batch' => []]);
        Order::where('ext', 'L2')->update(['fee_asked_at' => now()->subHour()]);
        MarketDesk::sync($s->m);
        $this->assertSame(2, Order::whereNull('market_fee')->where('fee_asked_at', '>', now()->subMinute())->count());
    }
}
