<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Order;
use App\Support\Market\Lazada;
use App\Support\Market\MarketError;
use App\Support\MarketDesk;
use App\Support\Tenant;
use FPDF;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LazadaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.lazada' => ['key' => 'kunci', 'secret' => 'rahsia', 'demo' => false]]);
        Http::preventStrayRequests();
    }

    private function linked(string $n = 'A', int $stock = 10, array $x = []): object
    {
        $s = $this->shop($n, $stock);
        $s->m = MarketShop::create($x + ['user_id' => $s->admin->id, 'market' => 'lazada', 'ext' => '800', 'claim' => 'lazada:800', 'name' => "Lazada $n", 'access_token' => 'tok', 'refresh_token' => 'ref', 'expires_at' => now()->addDays(3), 'relogin_at' => now()->addDays(40), 'since' => now()->subDay(), 'synced_at' => now()->subHour(), 'listed_at' => now()]);

        return $s;
    }

    private function kepala(string $id, array $x = []): array
    {
        return $x + ['order_id' => (int) $id, 'created_at' => now()->subHours(3)->format('Y-m-d H:i:s O'), 'updated_at' => now()->subMinutes(5)->format('Y-m-d H:i:s O'), 'buyer_note' => 'Cepat ya',
            'address_shipping' => ['first_name' => 'S***i', 'last_name' => '', 'phone' => '60*******89', 'address1' => '***', 'address3' => 'Selangor', 'address4' => 'Kajang', 'address5' => '43000', 'post_code' => '43000', 'city' => 'x']];
    }

    /** Barang dalam bentuk jawapan Lazada. Setiap unit satu baris. */
    private function lines(string $id, string $status = 'pending', array $x = [], int $qty = 2): array
    {
        return array_map(fn ($n) => $x + ['order_item_id' => (int) "$id$n", 'order_id' => (int) $id, 'shop_sku' => '17_MY-171', 'sku_id' => '171', 'sku' => 'SG-240', 'name' => 'Sambal Lazada', 'variation' => '240 g', 'item_price' => 25.00, 'voucher_seller' => 4, 'voucher_seller_lpi' => 0.10, 'voucher_platform' => 3, 'paid_price' => 17.90, 'status' => $status,
            'payment_time' => now()->subHours(2)->getTimestampMs(), 'sla_time_stamp' => now()->addDays(2)->toIso8601String(), 'shipment_provider' => 'Pickup: J&T Express, Delivery: J&T Express', 'package_id' => $status === 'pending' ? '' : "FP$id", 'tracking_code' => $status === 'pending' ? '' : "TR$id"], range(1, $qty));
    }

    /** Lazada palsu: sebahagian laluan => isi jawapan, atau closure yang pulangkan isi jawapan. */
    private function api(array $of): void
    {
        Http::fake(function (Request $r) use ($of) {
            $k = array_find_key($of, fn ($v, $k) => str_ends_with((string) parse_url($r->url(), PHP_URL_PATH), $k));

            return is_callable($of[$k] ?? null) ? (is_array($a = $of[$k]($r)) ? Http::response($a + ['code' => '0']) : $a) : Http::response(($of[$k] ?? ['data' => []]) + ['code' => '0']);
        });
    }

    /** @param array<string,array> $orders nombor order => barang */
    private function items(array $orders): array
    {
        return ['data' => array_map(fn ($id, $l) => ['order_id' => (int) $id, 'order_items' => $l], array_keys($orders), $orders)];
    }

    private function take(object $s, string $id, array $lines, array $x = []): ?Order
    {
        $this->in($s->team);

        return MarketDesk::take($s->m, Lazada::order($this->kepala($id, $x), $lines));
    }

    private static function q(Request $r): array
    {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

        return $q;
    }

    private function ids(Request $r): array
    {
        return array_map(strval(...), json_decode(self::q($r)['order_ids']));
    }

    public function test_tandatangan_ikut_dokumentasi(): void
    {
        // Contoh dalam dokumentasi Lazada.
        config(['services.lazada' => ['key' => '123456', 'secret' => 'helloworld']]);
        $this->assertSame('4190D32361CFB9581350222F345CB77F3B19F0E31D162316848A2C1FFD5FAB4A', Lazada::sign('/order/get', ['order_id' => '1234', 'timestamp' => '1517820392000', 'app_key' => '123456', 'access_token' => 'test', 'sign_method' => 'sha256']));
        $this->assertTrue(Lazada::genuine('{"a":1}', hash_hmac('sha256', '123456{"a":1}', 'helloworld')));
        $this->assertFalse(Lazada::genuine('{"a":2}', hash_hmac('sha256', '123456{"a":1}', 'helloworld')));
        config(['services.lazada.secret' => '']);
        $this->assertFalse(Lazada::genuine('b', hash_hmac('sha256', '123456b', '')));
    }

    public function test_setiap_permintaan_ditandatangan_termasuk_isi_borang(): void
    {
        $s = $this->linked(x: ['push_stock' => true]);
        Listing::create(['market_shop_id' => $s->m->id, 'item_id' => 17, 'model_id' => 171, 'name' => 'Sambal', 'product_id' => $s->p->id, 'stock' => 3]);
        $this->api([]);
        MarketDesk::sync($s->m);
        $post = 0;
        foreach (Http::recorded() as [$r]) {
            $q = self::q($r);
            $sign = $q['sign'];
            unset($q['sign']);
            $q += $r->method() === 'POST' ? $r->data() : [];
            $this->assertSame('tok', $q['access_token']);
            $this->assertSame($sign, Lazada::sign(substr((string) parse_url($r->url(), PHP_URL_PATH), 5), $q));
            $post += (int) ($r->method() === 'POST');
        }
        $this->assertSame(1, $post);
    }

    public function test_order_masuk_dengan_bilangan_harga_dan_alamat(): void
    {
        $s = $this->linked();
        $o = $this->take($s, '490000001', $this->lines('490000001'));
        // Baucar penjual ditolak, baucar Lazada dibayar balik.
        $this->assertSame(['new', null, 'lazada', 4180, 'jt', 'Kajang', 'Selangor', '43000', '***, 43000 Kajang, Selangor'], [$o->status, $o->hold, $o->channel, $o->total, $o->courier, $o->city, $o->state, $o->postcode, $o->address]);
        $this->assertSame([2, 2090, $s->p->id], [$o->items[0]->qty, $o->items[0]->price, $o->items[0]->product_id]);
        $this->assertSame([17, 171], [Listing::sole()->item_id, Listing::sole()->model_id]);
        $this->assertTrue($o->ship_by->isFuture());
        $l = $this->lines('490000001');
        $l[1]['status'] = 'canceled';
        $o = $this->take($s, '490000001', $l);
        $this->assertSame([1, 2090, 9], [$o->items[0]->qty, $o->total, $s->p->fresh()->free()]);
        $this->actingAs($s->admin)->get("/orders/$o->id")->assertOk()->assertSee('Lazada')->assertDontSee('Shopee');
    }

    /** @return array<string,array{0:array,1:string}> */
    public static function senarai(): array
    {
        $i = fn (string $s, array $x = []) => ['status' => $s] + $x;

        return ['belum bayar' => [[$i('unpaid')], 'UNPAID'], 'sedia' => [[$i('pending')], 'READY_TO_SHIP'], 'pack semula' => [[$i('repacked')], 'READY_TO_SHIP'], 'dah pack' => [[$i('packed')], 'READY_TO_SHIP'], 'diatur' => [[$i('ready_to_ship')], 'PROCESSED'],
            'jalan' => [[$i('shipped')], 'SHIPPED'], 'sampai' => [[$i('delivered')], 'COMPLETED'], 'dipulangkan' => [[$i('delivered'), $i('returned')], 'TO_RETURN'], 'gagal hantar' => [[$i('failed_delivery')], 'CANCELLED'], 'hilang' => [[$i('lost_by_3pl')], 'CANCELLED'],
            'batal' => [[$i('canceled')], 'CANCELLED'], 'batal separuh' => [[$i('canceled'), $i('shipped')], 'SHIPPED'], 'yang lambat menang' => [[$i('delivered'), $i('shipped')], 'SHIPPED'],
            'minta batal' => [[$i('pending', ['need_cancel_confirm' => 'true'])], 'IN_CANCEL'], 'tunggu courier setuju batal' => [[$i('ready_to_ship', ['is_cancel_pending' => true])], 'IN_CANCEL'], 'batal lambat' => [[$i('shipped', ['need_cancel_confirm' => true])], 'SHIPPED'],
            'prajualan' => [[$i('pending', ['stage_pay_status' => 'unpaid final payment'])], 'UNPAID']];
    }

    #[DataProvider('senarai')]
    public function test_status_diterjemah(array $lines, string $want): void
    {
        $this->assertSame($want, Lazada::order($this->kepala('1'), $lines)['status']);
    }

    public function test_halaman_ikut_tarikh_dan_order_tak_ditanya_dua_kali(): void
    {
        $s = $this->linked(stock: 1000);
        $t = now()->subMinutes(50)->startOfSecond();
        $all = collect(range(0, 129))->map(fn ($n) => $this->kepala((string) (490000100 + $n), ['updated_at' => $t->copy()->addSeconds($n)->toIso8601String()]));
        $ask = [];
        $this->api([
            '/orders/get' => function (Request $r) use ($all, &$ask) {
                $q = self::q($r);
                $ask[] = $q['offset'] ?? 0;

                return ['data' => ['orders' => $all->filter(fn ($o) => strtotime($o['updated_at']) >= strtotime($q['updated_after']))->slice((int) ($q['offset'] ?? 0), 100)->values()->all()]];
            },
            '/orders/items/get' => fn (Request $r) => $this->items(collect($this->ids($r))->mapWithKeys(fn ($id) => [$id => $this->lines($id, qty: 1)])->all()),
        ]);
        $this->assertSame(130, MarketDesk::sync($s->m));
        $this->assertSame([130, [0, 0]], [Order::count(), $ask]);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/order/get'));
    }

    public function test_pusingan_pertama_ambil_order_terbuka_sahaja(): void
    {
        $s = $this->linked(x: ['synced_at' => null]);
        $ask = [];
        $this->api(['/orders/get' => function (Request $r) use (&$ask) {
            $ask[] = [self::q($r)['status'], isset(self::q($r)['created_after'])];

            return ['data' => ['orders' => []]];
        }]);
        MarketDesk::sync($s->m);
        $this->assertSame([['unpaid', true], ['pending', true], ['packed', true], ['ready_to_ship', true]], $ask);
    }

    public function test_barang_yang_lazada_hantar_sendiri_tak_masuk(): void
    {
        $s = $this->linked();
        $this->api(['/order/get' => fn (Request $r) => ['data' => $this->kepala(self::q($r)['order_id'])],
            '/orders/items/get' => $this->items(['490000020' => $this->lines('490000020', x: ['is_fbl' => 1]), '490000021' => $this->lines('490000021', x: ['is_digital' => '1']), '490000022' => [...$this->lines('490000022', qty: 1), ...$this->lines('490000022', x: ['is_fbl' => '1'], qty: 1)]])]);
        $this->assertSame(1, MarketDesk::fetch($s->m, ['490000020', '490000021', '490000022']));
        $this->assertSame(['490000022', 1], [Order::sole()->ext, Order::sole()->items[0]->qty]);
    }

    public function test_atur_pack_dan_sedia_dihantar(): void
    {
        $s = $this->linked(stock: 50);
        $is = ['490000030' => $this->lines('490000030'), '490000031' => $this->lines('490000031', 'packed'), '490000032' => $this->lines('490000032', x: ['delivery_option_sof' => '1']), '490000033' => $this->lines('490000033')];
        $o = collect($is)->map(fn ($l, $id) => $this->take($s, (string) $id, $l))->values();
        $sent = [];
        $this->api([
            '/orders/items/get' => function (Request $r) use (&$is) {
                return $this->items(array_intersect_key($is, array_flip($this->ids($r))));
            },
            '/order/shipment/providers/get' => ['result' => ['success' => 'true', 'data' => ['platform_default' => '1', 'shipping_allocate_type' => 'TFS']]],
            '/order/fulfill/pack' => function (Request $r) use (&$sent, &$is) {
                $sent[] = $d = json_decode($r->data()['packReq'], true);
                $id = $d['pack_order_list'][0]['order_id'];
                $no = $id === 490000033;
                $no || $is[$id] = $this->lines((string) $id, 'ready_to_ship');

                return ['result' => ['success' => true, 'data' => ['pack_order_list' => [['order_id' => $id, 'order_item_list' => array_map(fn ($i) => ['order_item_id' => $i, 'item_err_code' => $no ? '700031' : '0', 'msg' => $no ? 'ITEM_NOT_READY_TO_FULFILL' : 'success', 'package_id' => $no ? null : "FP$id"], $d['pack_order_list'][0]['order_item_list'])]]]]];
            },
            '/order/package/rts' => function (Request $r) use (&$sent) {
                $sent[] = $d = json_decode($r->data()['readyToShipReq'], true);

                return ['result' => ['success' => true, 'data' => ['packages' => array_map(fn ($p) => $p + ['item_err_code' => '0'], $d['packages'])]]];
            },
        ]);
        $this->actingAs($s->store)->post('/market/ship/pick', ['ids' => $o->pluck('id')->all()])->assertRedirect('/market/ship');
        $this->get('/market/ship')->assertOk()->assertSee('Lazada Seller Center')->assertSee('Lazada ikut cara kutipan');
        $bad = MarketDesk::arrange(Order::whereIn('id', $o->pluck('id'))->with('shop')->get(), 'pickup', null, $s->store);
        $this->assertSame([$o[2]->id, $o[3]->id], collect($bad)->keys()->sort()->values()->all());
        $this->assertStringContainsString('ITEM_NOT_READY', $bad[$o[3]->id]);
        // Order kedua dah dipack di Lazada, jadi hanya langkah terakhir dihantar.
        $this->assertSame(['pack_order_list' => [['order_id' => 490000030, 'order_item_list' => [4900000301, 4900000302]]], 'delivery_type' => 'dropship', 'shipping_allocate_type' => 'TFS'], $sent[0]);
        $this->assertSame([['packages' => [['package_id' => 'FP490000030']]], ['packages' => [['package_id' => 'FP490000031']]]], array_slice($sent, 2));
        $this->assertSame(['PROCESSED', 'TR490000030', 'READY_TO_SHIP'], [$o[0]->fresh()->ext_status, $o[0]->fresh()->tracking, $o[3]->fresh()->ext_status]);
    }

    public function test_label_dari_isi_atau_alamat_selamat(): void
    {
        $s = $this->linked(stock: 50);
        $pdf = new FPDF;
        $pdf->AddPage();
        $file = $pdf->Output('S');
        $is = collect(['490000040', '490000041', '490000042', '490000043'])->mapWithKeys(fn ($id) => [$id => $this->lines($id, 'ready_to_ship')])->all();
        $is[490000040][1]['package_id'] = 'FPDUA';
        $o = collect($is)->map(function ($l, $id) use ($s) {
            $o = $this->take($s, (string) $id, $l);
            $o->update(['tracking' => "TR$id"]);

            return $o;
        })->values();
        $docs = ['FP490000040' => ['file' => base64_encode($file)], 'FP490000041' => ['file' => base64_encode('<iframe>'), 'pdf_url' => 'http://dokumen.lazcdn.com/a.pdf'], 'FP490000042' => ['pdf_url' => 'https://169.254.169.254/rahsia']];
        $sent = [];
        $this->api([
            '/orders/items/get' => $this->items($is),
            '/order/package/document/get' => function (Request $r) use ($docs, &$sent) {
                $d = json_decode(self::q($r)['getDocumentReq'], true);
                $sent[] = array_column($d['packages'], 'package_id');

                return ['result' => isset($docs[$d['packages'][0]['package_id']]) ? ['success' => true, 'data' => $docs[$d['packages'][0]['package_id']]] : ['success' => false, 'error_code' => '1', 'error_msg' => 'package not found']];
            },
            '/a.pdf' => fn () => Http::response($file),
        ]);
        [$files, $bad] = MarketDesk::labels(Order::whereIn('id', $o->pluck('id'))->orderBy('id')->get());
        $this->assertSame([$file, $file], $files);
        $this->assertSame(["#{$o[2]->number} (TR490000042)", "#{$o[3]->number} (TR490000043)"], $bad);
        $this->assertSame(['FP490000040', 'FPDUA'], $sent[0]);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '169.254'));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://dokumen.lazcdn.com/a.pdf');
    }

    public function test_batal_oleh_penjual_guna_sebab_yang_lazada_terima(): void
    {
        $s = $this->linked();
        $o = $this->take($s, '490000050', $this->lines('490000050'));
        $state = 'pending';
        $sent = [];
        $this->api([
            '/orders/items/get' => function () use (&$state) {
                return $this->items(['490000050' => $this->lines('490000050', $state)]);
            },
            '/order/reverse/cancel/validate' => ['data' => ['tip_type' => 'warn', 'tip_content' => 'stock will be set as 0', 'reason_options' => [['reason_id' => '1000017', 'reason_name' => 'Out of Stock']]]],
            '/order/reverse/cancel/create' => function (Request $r) use (&$sent) {
                $sent[] = array_intersect_key(self::q($r), ['reason_id' => 1, 'order_id' => 1, 'order_item_id_list' => 1]);

                return ['data' => ['tip_type' => 'warn']];
            },
        ]);
        $this->actingAs($s->admin)->post("/orders/$o->id/cancel", ['why' => 'price'])->assertSessionHasErrors('market');
        $this->post("/orders/$o->id/cancel", ['why' => 'stock'])->assertSessionHasErrors('market');
        $this->assertSame('new', $o->fresh()->status);
        $state = 'canceled';
        // Lazada lambat sahkan, tapi pusingan seterusnya tetap batalkan order di sini.
        MarketDesk::fetch($s->m, ['490000050']);
        $this->assertSame([['order_id' => '490000050', 'order_item_id_list' => '[4900000501,4900000502]', 'reason_id' => '1000017']], $sent);
    }

    public function test_permintaan_batal_pembeli_masuk_dan_dijawab(): void
    {
        $s = $this->linked();
        $o = $this->take($s, '490000060', $this->lines('490000060'));
        $lines = $this->lines('490000060', x: ['need_cancel_confirm' => true, 'reverse_order_id' => '900', 'reason' => 'Tersalah beli']);
        $sent = [];
        $this->api([
            '/reverse/getreverseordersforseller' => function () use (&$lines) {
                return ['result' => ['success' => true, 'items' => $lines[0]['need_cancel_confirm'] ?? false ? [['trade_order_id' => 490000060]] : []]];
            },
            '/order/get' => ['data' => $this->kepala('490000060')],
            '/orders/items/get' => function () use (&$lines) {
                return $this->items(['490000060' => $lines]);
            },
            '/order/reverse/cancel/seller/decide' => function (Request $r) use (&$sent, &$lines) {
                $sent[] = [self::q($r)['reverse_order_id'], $yes = self::q($r)['agree_cancel']];
                $yes === 'true' && $lines = $this->lines('490000060', 'canceled');

                return ['data' => null];
            },
        ]);
        MarketDesk::sync($s->m);
        $this->assertTrue($o->fresh()->wantsCancel());
        $this->assertSame('Tersalah beli', $o->events()->where('kind', 'asked')->value('note'));
        $this->actingAs($s->sales)->post("/market/orders/$o->id/answer", ['yes' => 0])->assertSessionHasNoErrors();
        $this->assertSame('READY_TO_SHIP', $o->fresh()->ext_status);
        MarketDesk::sync($s->m);
        $this->post("/market/orders/$o->id/answer", ['yes' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 10], [$o->fresh()->status, $s->p->fresh()->free()]);
        $this->assertSame([['900', 'false'], ['900', 'true']], $sent);
    }

    public function test_batal_yang_courier_belum_setuju_tak_lepaskan_stok(): void
    {
        $s = $this->linked();
        $o = $this->take($s, '490000061', $this->lines('490000061', 'ready_to_ship', ['need_cancel_confirm' => true, 'reverse_order_id' => '901']));
        $this->api(['/orders/items/get' => $this->items(['490000061' => $this->lines('490000061', 'ready_to_ship', ['need_cancel_confirm' => true, 'is_cancel_pending' => true, 'reverse_order_id' => '901'])])]);
        $this->actingAs($s->sales)->post("/market/orders/$o->id/answer", ['yes' => 1])->assertSessionHasErrors('market');
        $this->assertSame([true, 8], [$o->fresh()->wantsCancel(), $s->p->fresh()->free()]);
    }

    public function test_iklan_dan_stok_termasuk_satu_yang_ditolak(): void
    {
        $s = $this->linked(stock: 7, x: ['listed_at' => null, 'push_stock' => true]);
        $sku = fn ($id, $sku, $x = []) => $x + ['SkuId' => $id, 'SellerSku' => $sku, 'Status' => 'active', 'price' => 25, 'special_price' => 20.9, 'special_to_date' => now()->addDays(3)->toDateString(), 'Available' => 3, 'quantity' => 5, 'package_weight' => '0.40', 'saleProp' => ['size' => $sku], 'Images' => ['http://my-live.slatic.net/p/a.jpg', '']];
        $sent = [];
        $this->api([
            '/products/get' => fn (Request $r) => ['data' => ['products' => self::q($r)['filter'] === 'live' ? [['item_id' => 17, 'attributes' => '{"name":"Sambal"}', 'skus' => [$sku(171, 'SG-240'), $sku(172, 'SG-240', ['special_to_date' => '2020-01-01']), $sku(173, 'SG-240', ['multiWarehouseInventories' => [['warehouseCode' => 'a'], ['warehouseCode' => 'b']]]), $sku(174, 'LAIN'), $sku(175, 'X', ['Status' => 'deleted'])]]] : []]],
            '/product/stock/sellable/update' => function (Request $r) use (&$sent) {
                preg_match_all('#<ItemId>17</ItemId><SkuId>(\d+)</SkuId><SellableQuantity>7<#', $r->data()['payload'], $m);
                $sent[] = $m[1];

                return in_array('172', $m[1], true) ? ['code' => '501', 'message' => 'Update product failed', 'detail' => [['message' => 'Dalam kempen']]] : ['data' => []];
            },
        ]);
        MarketDesk::sync($s->m);
        $l = Listing::orderBy('model_id')->get();
        $this->assertSame([171, 172, 173, 174], $l->pluck('model_id')->all());
        $this->assertSame(['Sambal', 'SG-240', 400, 2090, 2500, 'https://my-live.slatic.net/p/a.jpg', '', null], [$l[0]->name, $l[0]->variant, $l[0]->grams, $l[0]->price, $l[1]->price, $l[0]->photo, $l[2]->warehouse, $l[3]->product_id]);
        $this->assertSame([['171', '172'], ['171'], ['172']], $sent);
        $this->assertSame([7, null, 3, 'Lazada: Dalam kempen'], [$l[0]->stock, $l[0]->error, $l[1]->stock, $l[1]->error]);
        $this->assertStringContainsString('beberapa gudang', $l[2]->error);
    }

    public function test_caj_hanya_bila_semua_baris_dah_dibayar(): void
    {
        $s = $this->linked();
        $o = $this->take($s, '490000070', $this->lines('490000070', 'shipped'));
        $this->take($s, '490000070', $this->lines('490000070', 'delivered'));
        $rows = [['amount' => '1,041.80', 'paid_status' => 'Yes'], ['amount' => '-1,004.30', 'paid_status' => 'Not paid']];
        $this->api(['/finance/transaction/details/get' => function () use (&$rows) {
            return ['data' => $rows];
        }]);
        MarketDesk::sync($s->m);
        $this->assertNull($o->fresh()->market_fee);
        $rows[1]['paid_status'] = 'Yes';
        $this->travel(56)->minutes();
        MarketDesk::sync($s->m);
        $this->assertSame(430, $o->fresh()->market_fee);
    }

    public function test_sambung_kedai_malaysia_sahaja(): void
    {
        $s = $this->shop();
        $info = [['country' => 'sg', 'seller_id' => '900'], ['country' => 'my', 'seller_id' => '801', 'short_code' => 'MY1']];
        $this->api([
            '/auth/token/create' => function () use (&$info) {
                return ['access_token' => 'baru', 'refresh_token' => 'baru-r', 'expires_in' => 864000, 'refresh_expires_in' => 4320000, 'country_user_info' => $info];
            },
            '/seller/get' => ['data' => ['name' => 'Kedai Laz']],
        ]);
        $go = function ($u) {
            $to = $this->actingAs($u)->post('/market/connect', ['market' => 'lazada'])->headers->get('Location');
            parse_str((string) parse_url($to, PHP_URL_QUERY), $q);
            $this->assertStringStartsWith('https://auth.lazada.com/oauth/authorize?', $to);
            $this->assertSame([route('market.callback'), 'kunci'], [$q['redirect_uri'], $q['client_id']]);

            return $q['state'];
        };
        $this->get('/market/callback?code=x&state='.$go($s->admin))->assertSessionHasNoErrors();
        $this->in($s->team);
        $m = MarketShop::sole();
        $this->assertSame(['801', 'Kedai Laz', 'baru', 50], [$m->ext, $m->name, $m->access_token, (int) round(now()->diffInDays($m->relogin_at))]);
        $b = $this->shop('B');
        $this->get('/market/callback?code=x&state='.$go($b->admin))->assertSessionHasErrors('market');
        $info = [$info[0]];
        $this->get('/market/callback?code=x&state='.$go($b->admin))->assertSessionHasErrors('market');
        $this->assertSame(0, MarketShop::withoutGlobalScope('team')->where('team_id', $b->team->id)->count());
    }

    public function test_token_diperbaharui_dan_penjual_diingatkan_sebelum_tamat(): void
    {
        $s = $this->linked();
        $this->api([
            '/auth/token/refresh' => fn (Request $r) => self::q($r)['refresh_token'] === 'ref' ? ['access_token' => 'tok2', 'refresh_token' => 'ref', 'expires_in' => 864000, 'refresh_expires_in' => 5 * 86400] : ['code' => 'IllegalRefreshToken', 'message' => 'The specified refresh token is invalid or expired'],
            '/orders/get' => fn (Request $r) => self::q($r)['access_token'] === 'tok' ? ['code' => 'IllegalAccessToken', 'message' => 'The specified access token is invalid or expired'] : ['data' => ['orders' => []]],
        ]);
        $this->actingAs($s->admin)->get('/market')->assertDontSee('Sambung semula');
        MarketDesk::sync($s->m);
        $this->assertSame('tok2', $s->m->fresh()->access_token);
        $this->get('/market')->assertSee('Log masuk ni tamat pada')->assertSee('Sambung semula');
        $s->m->fresh()->update(['refresh_token' => 'mati', 'expires_at' => now()]);
        try {
            MarketDesk::sync($s->m->fresh());
            $this->fail();
        } catch (MarketError) {
            $this->assertNotNull($s->m->fresh()->broken_at);
        }
    }

    public function test_ralat_lain_tak_putuskan_kedai(): void
    {
        $s = $this->linked();
        foreach ([[['code' => 'InsufficientPermission', 'message' => 'App tiada kebenaran'], 'App tiada kebenaran'], [['code' => 'ApiCallLimit', 'message' => 'x'], 'Terlalu banyak'], [['code' => '0', 'result' => ['success' => 'false', 'error_msg' => 'seller not found']], 'seller not found']] as [$bad, $say]) {
            Http::swap(new Factory);
            $this->api(['/orders/get' => $bad]);
            try {
                MarketDesk::sync($s->m->fresh());
                $this->fail();
            } catch (MarketError $e) {
                $this->assertStringContainsString($say, $e->getMessage());
            }
        }
        $this->assertNull($s->m->fresh()->broken_at);
    }

    public function test_berita_lazada_disahkan_dan_ambil_order(): void
    {
        $s = $this->linked();
        $this->api(['/order/get' => fn (Request $r) => ['data' => $this->kepala(self::q($r)['order_id'])], '/orders/items/get' => fn (Request $r) => $this->items(collect($this->ids($r))->mapWithKeys(fn ($id) => [$id => $this->lines($id)])->all())]);
        $hook = function (array $d, ?string $sign = null) {
            $raw = json_encode($d);
            app(Tenant::class)->id = null;

            return $this->call('POST', '/webhooks/lazada', [], [], [], ['HTTP_AUTHORIZATION' => $sign ?? hash_hmac('sha256', "kunci$raw", 'rahsia'), 'CONTENT_TYPE' => 'application/json'], $raw);
        };
        $d = ['seller_id' => '800', 'message_type' => 0, 'data' => ['order_status' => 'pending', 'trade_order_id' => '490000080', 'trade_order_line_id' => '1'], 'timestamp' => 1603766859530, 'site' => 'lazada_my'];
        $hook($d, 'palsu')->assertStatus(401);
        $hook($d)->assertOk()->assertContent('');
        $hook(['seller_id' => '999'] + $d)->assertOk();
        $hook(['data' => ['trade_order_id' => 490000081]] + $d)->assertOk();
        $hook(['seller_id' => 'null', 'message_type' => 8, 'data' => ['seller_id' => '800']])->assertOk();
        $this->assertSame([$s->team->id, $s->team->id], Order::withoutGlobalScope('team')->pluck('team_id')->all());
    }

    public function test_mod_cuba_dari_sambung_sampai_label(): void
    {
        config(['services.lazada' => ['demo' => true]]);
        $this->travelTo(today()->addHours(15));
        $s = $this->shop(stock: 200);
        $this->actingAs($s->admin)->post('/market/connect', ['market' => 'lazada'])->assertSessionHasNoErrors();
        $this->assertGreaterThan(5, Order::where('channel', 'lazada')->count());
        $this->get('/market')->assertOk()->assertSee('Lazada');
        $this->post('/market/listings/products')->assertSessionHasNoErrors();
        [$x, $y] = Order::query()->toArrange()->orderBy('id')->limit(2)->get();
        $this->post("/orders/$x->id/cancel", ['why' => 'stock'])->assertSessionHasNoErrors();
        $y->update(['ext_status' => 'IN_CANCEL']);
        $this->post("/market/orders/$y->id/answer", ['yes' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['cancelled', 'cancelled'], [$x->fresh()->status, $y->fresh()->status]);
        $ids = Order::query()->toArrange()->pluck('id')->all();
        $this->assertNotEmpty($ids);
        $this->post('/market/ship/pick', ['ids' => $ids])->assertRedirect('/market/ship');
        $this->get('/market/ship')->assertOk();
        $this->post('/market/ship', ['how' => 'drop', 'ids' => $ids])->assertRedirect('/market/ship');
        $this->assertSame([0, 0], [Order::query()->toArrange()->count(), Order::whereIn('id', $ids)->whereNull('tracking')->count()]);
        $this->assertStringStartsWith('%PDF', $this->post('/shipments/labels', ['ids' => $ids])->assertOk()->getContent());
        $this->app['env'] = 'production';
        $this->assertFalse(Lazada::demo());
    }
}
