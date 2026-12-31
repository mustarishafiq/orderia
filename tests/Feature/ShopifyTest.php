<?php

namespace Tests\Feature;

use App\Models\CourierBatch;
use App\Models\Customer;
use App\Models\Listing;
use App\Models\MarketShop;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\StoreOrder;
use App\Support\Market\MarketError;
use App\Support\Market\Shopify;
use App\Support\Market\StoreRefusal;
use App\Support\MarketDesk;
use App\Support\OrderDesk;
use App\Support\StoreDesk;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopifyTest extends TestCase
{
    private const AT = 'kedai-a.myshopify.com';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.shopify' => ['key' => 'kunci', 'secret' => 'rahsia', 'demo' => false]]);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    private function linked(string $n = 'A', int $stock = 10, array $x = []): object
    {
        $s = $this->shop($n, $stock);
        $s->m = MarketShop::create($x + ['user_id' => $s->admin->id, 'market' => 'shopify', 'ext' => '900', 'claim' => 'shopify:900', 'name' => "Kedai $n", 'domain' => self::AT, 'place' => '1', 'places' => ['1' => 'Stor', '2' => 'Cawangan'], 'access_token' => 'tok', 'refresh_token' => 'ref', 'expires_at' => now()->addMinutes(50), 'relogin_at' => now()->addDays(80), 'since' => now()->subDay(), 'synced_at' => now()->subHour(), 'listed_at' => now()]);
        Listing::create(['market_shop_id' => $s->m->id, 'item_id' => '70', 'model_id' => '71', 'name' => 'Sambal', 'product_id' => $s->p->id, 'stock' => 3]);
        $this->in($s->team);

        return $s;
    }

    private static function rm(float $n): array
    {
        return ['shopMoney' => ['amount' => (string) $n]];
    }

    private static function line(int $id = 71, float $paid = 20, int $qty = 2, array $x = []): array
    {
        return $x + ['id' => "gid://shopify/LineItem/5$id", 'title' => 'Sambal Shopify', 'variantTitle' => '240 g', 'sku' => 'SG-240', 'currentQuantity' => $qty, 'unfulfilledQuantity' => $qty, 'requiresShipping' => true, 'originalUnitPriceSet' => self::rm($paid + 1), 'discountedUnitPriceSet' => self::rm($paid), 'variant' => ['id' => "gid://shopify/ProductVariant/$id"], 'product' => ['id' => 'gid://shopify/Product/70']];
    }

    /** Order dalam bentuk jawapan Shopify. */
    private static function node(array $x = [], ?array $lines = null, array $to = []): array
    {
        return $x + ['id' => 'gid://shopify/Order/555', 'name' => '#1001', 'createdAt' => now()->subHours(2)->toIso8601String(), 'cancelledAt' => null, 'displayFinancialStatus' => 'PAID', 'displayFulfillmentStatus' => 'UNFULFILLED', 'paymentGatewayNames' => ['shopify_payments'], 'note' => 'Cepat ya', 'email' => 'siti@example.test', 'phone' => null, 'sourceName' => 'web',
            'currentTotalPriceSet' => self::rm(43), 'currentShippingPriceSet' => self::rm(8), 'totalOutstandingSet' => self::rm(0),
            'shippingAddress' => $to + ['name' => 'Siti Aminah', 'company' => null, 'phone' => '+60 12-345 6789', 'address1' => '1, Jalan Satu', 'address2' => 'Taman Dua', 'city' => 'Kajang', 'zip' => '43000', 'province' => 'Selangor', 'country' => 'Malaysia', 'countryCodeV2' => 'MY'],
            'fulfillmentOrders' => ['nodes' => [['deliveryMethod' => ['methodType' => 'SHIPPING']]]], 'fulfillments' => [], 'lineItems' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => $lines ?? [self::line()]]];
    }

    private function take(object $s, array $x = [], ?array $lines = null, array $to = []): ?Order
    {
        $this->in($s->team);

        return StoreDesk::take($s->m, Shopify::order(self::node($x, $lines, $to)));
    }

    /** Shopify palsu: nama permintaan => data, atau closure(pembolehubah). */
    private function api(array $of): void
    {
        Http::fake(function (Request $r) use ($of) {
            $k = array_search($r['query'], Shopify::QUERIES, true);
            $a = $of[$k] ?? [];
            $a = is_callable($a) ? $a($r['variables'] ?? []) : $a;

            return is_array($a) ? Http::response(isset($a['errors']) ? $a : ['data' => $a]) : $a;
        });
    }

    private static function state(array $x = []): array
    {
        return ['order' => $x + ['cancelledAt' => null, 'displayFulfillmentStatus' => 'UNFULFILLED', 'displayFinancialStatus' => 'PENDING', 'fulfillments' => [],
            'fulfillmentOrders' => ['nodes' => [['id' => 'gid://shopify/FulfillmentOrder/9', 'status' => 'OPEN', 'supportedActions' => [['action' => 'CREATE_FULFILLMENT']], 'deliveryMethod' => ['methodType' => 'SHIPPING'], 'assignedLocation' => ['location' => ['id' => 'gid://shopify/Location/1']]]]]]];
    }

    private const DID = ['fulfillmentCreate' => ['fulfillment' => ['id' => 'gid://shopify/Fulfillment/77'], 'userErrors' => []]];

    /** Pembolehubah setiap permintaan jenis ni. */
    private static function asked(string $k): array
    {
        return Http::recorded(fn ($r) => ($r['query'] ?? '') === Shopify::QUERIES[$k])->map(fn ($p) => $p[0]['variables'] ?? [])->values()->all();
    }

    private function ship(Order $o, ?string $track = 'JT123'): Order
    {
        $track && $o->update(['tracking' => $track]);
        foreach (['new', 'processing', 'ready'] as $f) {
            OrderDesk::advance([$o->id], $f, null);
        }
        $this->assertSame('shipped', $o->refresh()->status);

        return $o;
    }

    private static function sign(array $q): array
    {
        ksort($q);

        return $q + ['hmac' => hash_hmac('sha256', http_build_query($q), 'rahsia')];
    }

    private function hook(string $topic, array $d, string $secret = 'rahsia', string $at = self::AT)
    {
        $b = json_encode($d);

        return $this->call('POST', route('webhooks.shopify'), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_SHOPIFY_TOPIC' => $topic, 'HTTP_X_SHOPIFY_SHOP_DOMAIN' => $at, 'HTTP_X_SHOPIFY_HMAC_SHA256' => base64_encode(hash_hmac('sha256', $b, $secret, true))], content: $b);
    }

    // ---------- sambung ----------

    public static function alamat(): array
    {
        return [['kedai-a', self::AT], ['https://kedai-a.myshopify.com/admin', self::AT], ['https://admin.shopify.com/store/kedai-a/orders?x=1', self::AT], [' Kedai-A.MyShopify.com ', self::AT], ['kedaiku.com', null], ['', null], ['evil.com/a.myshopify.com', null], ['a.b.myshopify.com', null]];
    }

    #[DataProvider('alamat')]
    public function test_alamat_kedai_dibaca_dalam_pelbagai_bentuk(string $in, ?string $out): void
    {
        $this->assertSame($out, Shopify::domain($in));
    }

    public function test_sambung_kedai_dan_order_pertama_masuk(): void
    {
        $s = $this->shop('A');
        $this->actingAs($s->admin)->post(route('market.connect'), ['market' => 'shopify', 'domain' => 'kedaiku.com'])->assertSessionHasErrors('domain');
        $to = $this->post(route('market.connect'), ['market' => 'shopify', 'domain' => 'kedai-a'])->headers->get('Location');
        $this->assertStringStartsWith('https://kedai-a.myshopify.com/admin/oauth/authorize?client_id=kunci', $to);
        parse_str(parse_url($to, PHP_URL_QUERY), $q);
        Http::fake(function (Request $r) {
            if (str_contains($r->url(), 'oauth/access_token')) {
                return Http::response(['access_token' => 'baru', 'refresh_token' => 'seg', 'expires_in' => 3600, 'refresh_token_expires_in' => 7776000, 'scope' => 'read_products,write_inventory,read_locations,write_orders,write_merchant_managed_fulfillment_orders']);
            }

            return Http::response(['data' => match (array_search($r['query'], Shopify::QUERIES, true)) {
                'shop' => ['shop' => ['id' => 'gid://shopify/Shop/900', 'name' => 'Kedai Saya', 'myshopifyDomain' => self::AT, 'currencyCode' => 'MYR'], 'locations' => ['nodes' => [['id' => 'gid://shopify/Location/2', 'name' => 'Cawangan', 'isActive' => true, 'fulfillsOnlineOrders' => false], ['id' => 'gid://shopify/Location/1', 'name' => 'Stor', 'isActive' => true, 'fulfillsOnlineOrders' => true]]]],
                'orders' => ['orders' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => str_contains($r['variables']['q'], 'status:open') ? [['id' => 'gid://shopify/Order/555']] : []]],
                'details' => ['nodes' => [self::node()]],
                'items' => ['productVariants' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => []]],
                default => [],
            }]);
        });
        $this->get(route('market.callback', self::sign(['code' => 'abc', 'shop' => self::AT, 'state' => $q['state'], 'timestamp' => '1'])))->assertSessionHas('ok');
        $this->in($s->team);
        $m = MarketShop::sole();
        $this->assertSame(['Kedai Saya', self::AT, '1', 'shopify:900', 'baru'], [$m->name, $m->domain, $m->place, $m->claim, $m->access_token]);
        $o = Order::sole();
        $this->assertSame(['shopify', 4300, 'paid', null], [$o->channel, $o->total, $o->pay, $o->ext]);
        $this->assertCount(3, self::asked('listen'));
        $this->actingAs($s->admin)->get(route('market'))->assertOk()->assertSee('Kedai Saya')->assertSee(__('Shopify, by its own emails'));
        $this->get(route('orders'))->assertOk()->assertSee('#1001');
        $this->get(route('orders.show', $o))->assertOk()->assertSee('https://kedai-a.myshopify.com/admin/orders/555');
    }

    public function test_balik_dari_shopify_tanpa_tandatangan_ditolak(): void
    {
        $s = $this->shop('A');
        Http::fake();
        $this->actingAs($s->admin)->withSession(['market_login' => 0]);
        parse_str(parse_url($this->post(route('market.connect'), ['market' => 'shopify', 'domain' => 'kedai-a'])->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->get(route('market.callback', ['code' => 'abc', 'shop' => self::AT, 'state' => $q['state'], 'hmac' => str_repeat('0', 64)]))->assertSessionHasErrors('market');
        Http::assertNothingSent();
        $this->assertSame(0, MarketShop::withoutGlobalScope('team')->count());
    }

    public function test_kedai_yang_tak_jual_dalam_ringgit_ditolak(): void
    {
        Http::fake(fn (Request $r) => str_contains($r->url(), 'oauth') ? Http::response(['access_token' => 'x', 'scope' => 'write_products,write_inventory,write_locations,write_orders,write_merchant_managed_fulfillment_orders']) : Http::response(['data' => ['shop' => ['id' => 'gid://shopify/Shop/9', 'name' => 'S', 'myshopifyDomain' => self::AT, 'currencyCode' => 'SGD'], 'locations' => ['nodes' => []]]]));
        $this->expectException(MarketError::class);
        $this->expectExceptionMessage('SGD');
        Shopify::connect('abc', self::sign(['shop' => self::AT]), fn () => null);
    }

    public function test_token_satu_jam_disegarkan_sendiri(): void
    {
        $s = $this->linked(x: ['expires_at' => now()->subMinute()]);
        Http::fake(fn (Request $r) => str_contains($r->url(), 'oauth') ? Http::response(['access_token' => 'baru', 'refresh_token' => 'ref2', 'expires_in' => 3600]) : Http::response(['data' => self::state()]));
        $s->m->api()->parcels('555');
        Http::assertSent(fn ($r) => $r->hasHeader('X-Shopify-Access-Token', 'baru'));
        $this->assertSame(['baru', 'ref2'], [$s->m->refresh()->access_token, $s->m->refresh_token]);
    }

    // ---------- order masuk ----------

    public function test_order_dibayar_jadi_order_biasa(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        // 2 x 20 + 8 pos, dan jumlah Shopify 43, jadi diskaun order 5.
        $this->assertSame([4000, 800, 500, 4300], [$o->subtotal, $o->shipping, $o->discount, $o->total]);
        $this->assertSame(['60123456789', '1, Jalan Satu, Taman Dua', '43000', 'Selangor', null], [$o->phone, $o->address, $o->postcode, $o->state, $o->hold]);
        $this->assertNotNull($o->paid_at);
        $this->assertSame($s->p->id, $o->items->sole()->product_id);
        $this->assertTrue($o->stock_held);
        $this->assertSame('Siti Aminah', $o->customer->name);
        $this->assertFalse($o->notify);
        $this->assertSame($o->id, $this->take($s)->id);
        $this->assertSame(1, Order::count());
    }

    public static function duit(): array
    {
        return [
            'COD' => [['displayFinancialStatus' => 'PENDING', 'paymentGatewayNames' => ['Cash on Delivery (COD)'], 'totalOutstandingSet' => self::rm(43)], ['cod', 4300, null]],
            'deposit' => [['displayFinancialStatus' => 'PARTIALLY_PAID', 'paymentGatewayNames' => ['Cash on Delivery (COD)'], 'totalOutstandingSet' => self::rm(20)], ['cod', 2000, null]],
            'bank' => [['displayFinancialStatus' => 'PENDING', 'paymentGatewayNames' => ['Bank Deposit'], 'totalOutstandingSet' => self::rm(43)], ['bank', 4300, 'unpaid']],
            'cukai' => [['currentTotalPriceSet' => self::rm(51)], ['paid', 5100, null]],
        ];
    }

    #[DataProvider('duit')]
    public function test_cara_bayar_dan_jumlah(array $x, array $want): void
    {
        $o = $this->take($this->linked(), $x);
        $this->assertSame($want, [$o->pay, $o->total, $o->hold]);
        $this->assertSame($o->total, $o->subtotal + $o->shipping - $o->discount);
    }

    public static function abai(): array
    {
        return [[['cancelledAt' => '2026-01-01T00:00:00Z']], [['displayFulfillmentStatus' => 'FULFILLED']], [['displayFinancialStatus' => 'REFUNDED']], [['sourceName' => 'pos']], [['createdAt' => '2026-01-01T00:00:00Z']]];
    }

    #[DataProvider('abai')]
    public function test_order_yang_tak_perlu_dihantar_tak_masuk(array $x): void
    {
        $this->assertNull($this->take($this->linked(), $x));
        $this->assertSame(0, Order::count());
    }

    public function test_barang_digital_disebut_dalam_catatan_sahaja(): void
    {
        $s = $this->linked();
        $this->assertNull($this->take($s, ['id' => 'gid://shopify/Order/1'], [self::line(x: ['requiresShipping' => false])]));
        $o = $this->take($s, [], [self::line(), self::line(99, 5, 1, ['title' => 'E-buku', 'requiresShipping' => false])]);
        $this->assertCount(1, $o->items);
        $this->assertStringContainsString('E-buku x 1', $o->note);
        // Harga e-buku tetap sebahagian daripada jumlah yang dibayar.
        $this->assertSame(4300, $o->total);
    }

    public function test_separuh_dihantar_bawa_baki_sahaja(): void
    {
        $o = $this->take($this->linked(), ['displayFulfillmentStatus' => 'PARTIALLY_FULFILLED'], [self::line(qty: 3, x: ['unfulfilledQuantity' => 1])]);
        $this->assertSame([1, 2000], [$o->items->sole()->qty, $o->total]);
    }

    public function test_barang_tanpa_variasi_boleh_dipadan(): void
    {
        $s = $this->linked();
        $o = $this->take($s, [], [self::line(x: ['variant' => null, 'product' => null, 'sku' => null, 'title' => 'Barang khas'])]);
        $this->assertSame('link', $o->hold);
        $l = Listing::where('name', 'Barang khas')->sole();
        $this->assertFalse($l->live);
        $this->assertTrue(Listing::shown()->whereKey($l->id)->exists());
        $l->update(['product_id' => $s->p->id]);
        $this->assertFalse(Listing::shown()->whereKey($l->id)->exists());
    }

    public function test_alamat_tak_lengkap_atau_luar_negara_ditahan(): void
    {
        $s = $this->linked();
        $this->assertSame('address', $this->take($s, [], null, ['phone' => null])->hold);
        $o = $this->take($s, ['id' => 'gid://shopify/Order/2'], null, ['countryCodeV2' => 'SG', 'country' => 'Singapore', 'city' => 'Singapore', 'zip' => '049000']);
        $this->assertSame('address', $o->hold);
        $this->assertStringContainsString('049000 Singapore', $o->address);
    }

    public function test_pembeli_ambil_sendiri(): void
    {
        $o = $this->take($this->linked(), ['fulfillmentOrders' => ['nodes' => [['deliveryMethod' => ['methodType' => 'PICK_UP']]]], 'shippingAddress' => null, 'phone' => '0123456789']);
        $this->assertSame(['self', null, '60123456789'], [$o->courier, $o->hold, $o->phone]);
    }

    public function test_order_besar_dipecah_bila_terlalu_mahal(): void
    {
        $s = $this->linked();
        $this->api(['details' => fn ($d) => count($d['ids']) > 2 ? ['errors' => [['message' => 'x', 'extensions' => ['code' => 'MAX_COST_EXCEEDED']]]] : ['nodes' => array_map(fn ($id) => self::node(['id' => $id]), $d['ids'])]]);
        $this->assertSame(['1', '2', '3', '4', '5'], array_column($s->m->api()->details(['1', '2', '3', '4', '5']), 'sn'));
    }

    public function test_tunggu_bila_shopify_minta_perlahan(): void
    {
        $s = $this->linked();
        $n = 0;
        $this->api(['parcels' => function () use (&$n) {
            return $n++ ? self::state() : ['errors' => [['message' => 'Throttled', 'extensions' => ['code' => 'THROTTLED']]]];
        }]);
        $s->m->api()->parcels('555');
        $this->assertSame(2, $n);
        Sleep::assertSleptTimes(1);
    }

    // ---------- berubah di Shopify ----------

    public function test_dibayar_kemudian_di_shopify(): void
    {
        $s = $this->linked();
        $bank = ['displayFinancialStatus' => 'PENDING', 'paymentGatewayNames' => ['Bank Deposit']];
        $this->assertSame('unpaid', $this->take($s, $bank)->hold);
        $o = $this->take($s);
        $this->assertNull($o->hold);
        $this->assertNotNull($o->paid_at);
        $this->api([]);
        StoreDesk::flush();
        // Shopify yang beritahu, jadi tak perlu beritahu balik.
        Http::assertNothingSent();
    }

    public function test_alamat_dan_barang_ditukar_sebelum_disentuh(): void
    {
        $s = $this->linked();
        $this->take($s);
        $o = $this->take($s, ['currentTotalPriceSet' => self::rm(108)], [self::line(qty: 5)], ['city' => 'Bangi']);
        $this->assertSame(['Bangi', 5, 10800, true], [$o->city, $o->items()->sole()->qty, $o->total, $o->stock_held]);
        $this->assertSame(5, $s->p->fresh()->reserved);
        $this->assertNull($o->store->problem);
    }

    public function test_ditukar_selepas_label_dicetak_hanya_diberitahu(): void
    {
        $s = $this->linked();
        $this->take($s)->update(['printed_at' => now()]);
        $o = $this->take($s, [], null, ['city' => 'Bangi']);
        $this->assertSame(['Kajang', 'changed'], [$o->city, $o->store->problem]);
        $this->actingAs($s->admin)->get(route('orders', ['tab' => 'hold', 'hold' => 'store']))->assertOk()->assertSee('#1001');
        $this->get(route('orders.show', $o))->assertOk()->assertSee(__('Changed in :m', ['m' => 'Shopify']));
        $this->post(route('store.done', $o))->assertSessionHas('ok');
        // Perubahan yang sama tak timbul semula.
        $this->assertNull($this->take($s, [], null, ['city' => 'Bangi'])->store->problem);
    }

    public function test_batal_di_shopify_lepaskan_stok(): void
    {
        $s = $this->linked();
        $this->take($s);
        $o = $this->take($s, ['cancelledAt' => now()->toIso8601String()]);
        $this->assertSame('cancelled', $o->status);
        $this->assertSame(0, $s->p->fresh()->reserved);
        $this->api([]);
        StoreDesk::flush();
        Http::assertNothingSent();
    }

    public function test_dihantar_terus_di_shopify(): void
    {
        $s = $this->linked();
        $this->take($s);
        $f = fn ($st) => ['displayFulfillmentStatus' => 'FULFILLED', 'fulfillments' => [['id' => 'gid://shopify/Fulfillment/77', 'status' => 'SUCCESS', 'displayStatus' => $st, 'trackingInfo' => [['number' => 'JT9']]]]];
        $o = $this->take($s, $f('FULFILLED'));
        $this->assertSame(['shipped', 'JT9'], [$o->status, $o->tracking]);
        $this->assertSame('done', $this->take($s, $f('DELIVERED'))->status);
        $this->api([]);
        StoreDesk::flush();
        Http::assertNothingSent();
    }

    public function test_dihantar_di_shopify_semasa_belum_dipadan(): void
    {
        $s = $this->linked();
        $new = [self::line(88, x: ['sku' => null])];
        $this->take($s, [], $new);
        $o = $this->take($s, ['displayFulfillmentStatus' => 'FULFILLED', 'fulfillments' => [['id' => 'gid://shopify/Fulfillment/77', 'status' => 'SUCCESS', 'displayStatus' => 'FULFILLED', 'trackingInfo' => []]]], $new);
        $this->assertSame(['new', 'sent'], [$o->status, $o->store->problem]);
        MarketDesk::link(Listing::where('model_id', '88')->sole(), $s->p);
        $this->assertSame(['shipped', null], [$o->refresh()->status, $o->store->refresh()->problem]);
    }

    // ---------- berita balik ----------

    public function test_hantar_beritahu_shopify_dengan_tracking_sekali_sahaja(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        $this->api(['parcels' => self::state(), 'fulfil' => self::DID]);
        $this->ship($o);
        $this->assertSame(1, StoreDesk::flush());
        $f = self::asked('fulfil')[0]['f'];
        $this->assertSame(['number' => 'JT123', 'company' => 'J&T Express'], $f['trackingInfo']);
        // Kedai pilih Shopify yang beritahu pembeli.
        $this->assertTrue($f['notifyCustomer']);
        $this->assertSame([['fulfillmentOrderId' => 'gid://shopify/FulfillmentOrder/9']], $f['lineItemsByFulfillmentOrder']);
        $this->assertSame(['77'], $o->store->refresh()->parcels);
        OrderDesk::advance([$o->id], 'shipped', null);
        StoreDesk::flush();
        $this->assertCount(1, self::asked('fulfil'));
    }

    public function test_tracking_lambat_dihantar_kemudian(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        $this->api(['parcels' => self::state(), 'fulfil' => self::DID, 'track' => ['fulfillmentTrackingInfoUpdate' => ['userErrors' => []]]]);
        $this->ship($o, null);
        StoreDesk::flush();
        $o->update(['tracking' => 'JT55']);
        OrderDesk::log($o->id, null, 'edited');
        StoreDesk::flush();
        $this->assertSame('JT55', self::asked('track')[0]['t']['number']);
        $this->assertCount(1, self::asked('fulfil'));
    }

    public function test_parcel_yang_dah_dicatat_tak_dicatat_lagi(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        $this->api(['parcels' => self::state(['displayFulfillmentStatus' => 'FULFILLED', 'fulfillments' => [['id' => 'gid://shopify/Fulfillment/77', 'status' => 'SUCCESS', 'trackingInfo' => [['number' => 'JT123']]]]])]);
        $this->ship($o);
        StoreDesk::flush();
        $this->assertSame([], self::asked('fulfil'));
        $this->assertSame([], self::asked('track'));
    }

    public function test_bayaran_disahkan_di_sini_ditanda_di_shopify(): void
    {
        $s = $this->linked();
        $o = $this->take($s, ['displayFinancialStatus' => 'AUTHORIZED']);
        $this->api(['parcels' => self::state(['displayFinancialStatus' => 'AUTHORIZED']), 'paid' => ['orderMarkAsPaid' => ['userErrors' => []]]]);
        $this->actingAs($s->admin)->get(route('orders.show', $o))->assertOk()->assertSee(__('The buyer\'s card is approved. Confirming here takes the money in :m.', ['m' => 'Shopify']));
        OrderDesk::confirmPaid($o, null);
        StoreDesk::flush();
        $this->assertCount(1, self::asked('paid'));
        $this->assertSame('PAID', $o->store->refresh()->money);
        StoreDesk::flush();
        $this->assertCount(1, self::asked('paid'));
    }

    public function test_batal_di_sini_membatalkan_di_shopify(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        $this->api(['parcels' => self::state(), 'cancel' => ['orderCancel' => ['orderCancelUserErrors' => []]]]);
        OrderDesk::cancel($o, null, 'Stok rosak');
        StoreDesk::flush();
        $this->assertSame('Stok rosak', self::asked('cancel')[0]['note']);
        $this->assertNotNull($o->store->refresh()->cancelled_at);
    }

    public function test_ditolak_shopify_ditunjuk_dan_boleh_dihantar_semula(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        $ok = false;
        $this->api(['parcels' => self::state(), 'fulfil' => function () use (&$ok) {
            return $ok ? self::DID : ['fulfillmentCreate' => ['fulfillment' => null, 'userErrors' => [['field' => null, 'message' => 'Not allowed now']]]];
        }]);
        $this->ship($o);
        StoreDesk::flush();
        $this->assertSame('send', $o->store->refresh()->problem);
        $this->assertStringContainsString('Not allowed now', $o->store->error);
        $this->actingAs($s->admin)->get(route('orders.show', $o))->assertOk()->assertSee('Not allowed now');
        $this->post(route('store.send', $o))->assertSessionHasErrors('market');
        $ok = true;
        $this->post(route('store.send', $o))->assertSessionHas('ok');
        $this->assertNull($o->store->refresh()->problem);
    }

    public function test_shopify_senyap_dicuba_lagi_kemudian_diberitahu(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        Http::fake(fn () => Http::response('', 502));
        $this->ship($o);
        StoreDesk::flush();
        $this->assertNull($o->store->refresh()->problem);
        $this->assertTrue($o->store->due_at->isFuture());
        for ($i = 0; $i < 5; $i++) {
            $this->travel(13)->hours();
            $s->m->update(['expires_at' => now()->addHour()]);
            StoreDesk::flush();
        }
        $this->assertSame(['send', null], [$o->store->refresh()->problem, $o->store->due_at]);
    }

    public function test_kedai_putus_menunggu_disambung_semula(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        $s->m->update(['broken_at' => now()]);
        Http::fake();
        $this->ship($o);
        StoreDesk::flush();
        Http::assertNothingSent();
        $this->assertSame(0, $o->store->refresh()->tries);
        $s->m->update(['broken_at' => null]);
        StoreDesk::resume($s->m);
        app()->forgetInstance(Factory::class);
        Http::clearResolvedInstances();
        $this->api(['parcels' => self::state(), 'fulfil' => self::DID]);
        $this->assertSame(1, StoreDesk::flush());
    }

    public function test_order_ditahan_di_shopify(): void
    {
        $s = $this->linked();
        $x = self::state();
        $x['order']['fulfillmentOrders']['nodes'][0] = ['status' => 'ON_HOLD', 'supportedActions' => []] + $x['order']['fulfillmentOrders']['nodes'][0];
        $this->expectException(StoreRefusal::class);
        $s->m->api()->fulfil($x['order'], [], false);
    }

    // ---------- stok ----------

    public function test_stok_dihantar_ke_lokasi_yang_dipilih(): void
    {
        $s = $this->linked(x: ['push_stock' => true, 'place' => '2']);
        $n = 0;
        $this->api(['levels' => fn ($d) => ['nodes' => array_map(fn ($id) => ['id' => $id, 'inventoryItem' => ['id' => 'gid://shopify/InventoryItem/4', 'tracked' => true, 'inventoryLevel' => ['quantities' => [['quantity' => 3 + $n]]]]], $d['ids'])],
            'setStock' => function () use (&$n) {
                return ['inventorySetQuantities' => ['userErrors' => $n++ ? [] : [['code' => 'CHANGE_FROM_QUANTITY_STALE', 'field' => ['input', 'quantities', '0'], 'message' => 'stale']]]];
            },
            'orders' => ['orders' => ['pageInfo' => ['hasNextPage' => false, 'endCursor' => null], 'nodes' => []]]]);
        MarketDesk::sync($s->m);
        // Ada jualan masuk di tengah-tengah, jadi dibaca semula dan ditulis sekali lagi.
        $this->assertCount(2, self::asked('setStock'));
        $q = self::asked('setStock')[1]['input']['quantities'][0];
        $this->assertSame(['gid://shopify/Location/2', 10], [$q['locationId'], $q['quantity']]);
        $this->assertSame(10, Listing::sole()->stock);
    }

    public function test_tetapan_lokasi_dan_siapa_beritahu_pembeli(): void
    {
        $s = $this->linked();
        $this->actingAs($s->admin)->put(route('market.store', $s->m), ['place' => '9', 'tell' => 1])->assertSessionHasErrors('place');
        $this->put(route('market.store', $s->m), ['place' => '2', 'tell' => 1])->assertSessionHas('ok');
        $this->assertSame(['2', true, null], [$s->m->refresh()->place, $s->m->tell, $s->m->listed_at]);
        $this->assertTrue($this->take($s)->notify);
        $this->actingAs($s->sales)->put(route('market.store', $s->m), ['place' => '1', 'tell' => 0])->assertForbidden();
    }

    // ---------- berita masuk ----------

    public function test_webhook_order_dan_tandatangan(): void
    {
        $s = $this->linked();
        $this->hook('orders/create', ['id' => 555], 'salah')->assertStatus(401);
        $this->api(['details' => ['nodes' => [self::node(['id' => 'gid://shopify/Order/5550000001'])]]]);
        $this->hook('orders/create', ['id' => 5550000001])->assertOk();
        $this->in($s->team);
        $this->assertSame(1, Order::count());
        $this->hook('app/uninstalled', ['id' => 900])->assertOk();
        $this->in($s->team);
        $this->assertNotNull($s->m->refresh()->broken_at);
        $this->hook('orders/create', ['id' => 1], at: 'lain.myshopify.com')->assertOk();
    }

    public function test_permintaan_buang_data_pembeli(): void
    {
        $s = $this->linked();
        $this->take($s);
        $open = $this->take($s, ['id' => 'gid://shopify/Order/556', 'name' => '#1002'], null, ['phone' => '0198887777']);
        $o = Order::where('id', '!=', $open->id)->sole();
        $o->update(['status' => 'done']);
        $this->hook('customers/redact', ['orders_to_redact' => [555, 556]], 'salah')->assertStatus(401);
        $this->hook('customers/redact', ['orders_to_redact' => [555, 556]])->assertOk();
        $this->in($s->team);
        $o->refresh();
        $this->assertSame(['', null, null, null, 4300], [$o->phone, $o->email, $o->address, $o->customer_id, $o->total]);
        $this->assertSame(1, Customer::count());
        // Parcelnya masih perlu alamat.
        $this->assertSame('Siti Aminah', $open->refresh()->name);
        $open->update(['status' => 'done']);
        $this->artisan('stores:send')->assertSuccessful();
        $this->in($s->team);
        $this->assertSame(['', 0], [$open->refresh()->phone, Customer::count()]);
    }

    public function test_pembeli_minta_datanya_admin_diberitahu(): void
    {
        $s = $this->linked();
        $this->take($s);
        Mail::fake();
        $this->hook('customers/data_request', ['orders_requested' => [555]])->assertOk();
        $this->hook('customers/data_request', ['orders_requested' => [555]])->assertOk();
        Mail::assertSentCount(1);
    }

    // ---------- hak dan carian ----------

    public function test_syarikat_lain_tak_nampak(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        $b = $this->shop('B');
        $this->actingAs($b->admin)->post(route('store.send', $o))->assertNotFound();
        $this->put(route('market.store', $s->m), ['tell' => 1])->assertNotFound();
        $this->in($b->team);
        $this->assertSame(0, StoreOrder::count());
    }

    public function test_cari_guna_nombor_shopify(): void
    {
        $s = $this->linked();
        $o = $this->take($s, ['name' => '#98765']);
        foreach (['#98765', '98765'] as $q) {
            $this->actingAs($s->admin)->get(route('orders', ['tab' => 'all', 'q' => $q]))->assertOk()->assertSee(route('orders.show', $o));
        }
    }

    public function test_courier_yang_kutip_kemudian_tetap_sampai_ke_shopify(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        $this->api(['parcels' => self::state(), 'fulfil' => self::DID]);
        $b = CourierBatch::create(['token' => 't', 'key' => (string) Str::uuid(), 'pickup_on' => today()]);
        Shipment::create(['courier_batch_id' => $b->id, 'order_id' => $o->id, 'courier' => $o->courier, 'service_id' => 'x', 'service' => 'J&T', 'grams' => 500, 'price' => 700, 'cod' => 0, 'awb' => 'JT123', 'track_url' => 'https://track.example.test/JT123', 'status' => 'booked']);
        $this->ship($o);
        StoreDesk::flush();
        $this->assertSame('https://track.example.test/JT123', self::asked('fulfil')[0]['f']['trackingInfo']['url']);
    }

    public function test_kedai_contoh_berjalan_penuh(): void
    {
        config(['services.shopify' => ['key' => null, 'secret' => null, 'demo' => true]]);
        $s = $this->shop('A');
        $this->actingAs($s->admin)->post(route('market.connect'), ['market' => 'shopify'])->assertSessionHas('ok');
        $this->in($s->team);
        $this->assertGreaterThan(3, Order::count());
        $this->assertSame(6, Listing::where('live', true)->count());
        $this->get(route('market'))->assertOk();
        $this->get(route('market.listings'))->assertOk();
    }

    public function test_duit_dipulangkan_sepenuhnya_sebelum_dihantar_sama_dengan_batal(): void
    {
        $s = $this->linked();
        $o = $this->take($s);
        $this->assertSame('new', $o->status);
        $this->assertSame('cancelled', $this->take($s, ['displayFinancialStatus' => 'REFUNDED'])->status);
        $this->assertSame(0, $s->p->fresh()->reserved);
    }
}
