<?php

namespace App\Support\Market;

use App\Models\Order;
use App\Support\ImportDesk;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Klien Shopify Admin API (GraphQL). Dokumentasi: https://shopify.dev/docs/api/admin-graphql
 *
 * Kedai Shopify pilih courier sendiri, jadi StoreDesk simpan ordernya sebagai order biasa. Tiada label atau caj daripada Shopify.
 */
class Shopify extends Client
{
    public const MARKET = 'shopify';

    public const OWN = true;

    public const VERSION = '2026-10';

    /** Shopify hanya beri order 60 hari terakhir kepada aplikasi biasa. */
    private const SCOPES = ['read_products', 'write_inventory', 'read_locations', 'write_orders', 'write_merchant_managed_fulfillment_orders'];

    private const NEWS = ['ORDERS_CREATE', 'ORDERS_UPDATED', 'APP_UNINSTALLED'];

    /** Baris setiap order dalam satu permintaan. Lebih daripada ni diambil berasingan. */
    private const LINES = 20;

    /** Order setiap permintaan. Had Shopify ialah 1,000 mata, jadi bilangan ni dikecilkan sendiri kalau ditolak. */
    private const CHUNK = 10;

    private const WAITS = 6;

    /** Tanda dalaman: permintaan terlalu besar dan perlu dibahagi. */
    private const BIG = '#big';

    private const LINE = 'pageInfo { hasNextPage endCursor } nodes { id title variantTitle sku currentQuantity unfulfilledQuantity requiresShipping originalUnitPriceSet { shopMoney { amount } } discountedUnitPriceSet { shopMoney { amount } } variant { id } product { id } }';

    public const QUERIES = [
        'shop' => '{ shop { id name myshopifyDomain currencyCode } locations(first: 50) { nodes { id name isActive fulfillsOnlineOrders } } }',
        'orders' => 'query($q: String!, $after: String) { orders(first: 100, after: $after, query: $q, sortKey: UPDATED_AT) { pageInfo { hasNextPage endCursor } nodes { id } } }',
        'details' => 'query($ids: [ID!]!) { nodes(ids: $ids) { ... on Order { id name createdAt cancelledAt displayFinancialStatus displayFulfillmentStatus paymentGatewayNames note email phone sourceName
            currentTotalPriceSet { shopMoney { amount } } currentShippingPriceSet { shopMoney { amount } } totalOutstandingSet { shopMoney { amount } }
            shippingAddress { name company phone address1 address2 city zip province provinceCode country countryCodeV2 }
            fulfillmentOrders(first: 5) { nodes { deliveryMethod { methodType } } }
            fulfillments(first: 5) { id status displayStatus trackingInfo(first: 1) { number } }
            lineItems(first: '.self::LINES.') { '.self::LINE.' } } } }',
        'lines' => 'query($id: ID!, $after: String) { order(id: $id) { lineItems(first: 100, after: $after) { '.self::LINE.' } } }',
        'items' => 'query($after: String, $place: ID!) { productVariants(first: 60, after: $after) { pageInfo { hasNextPage endCursor } nodes { id title sku price product { id title status featuredMedia { preview { image { url } } } }
            inventoryItem { measurement { weight { unit value } } inventoryLevel(locationId: $place) { quantities(names: ["available"]) { quantity } } } } } }',
        'levels' => 'query($ids: [ID!]!, $place: ID!) { nodes(ids: $ids) { ... on ProductVariant { id inventoryItem { id tracked inventoryLevel(locationId: $place) { quantities(names: ["available"]) { quantity } } } } } }',
        'setStock' => 'mutation($input: InventorySetQuantitiesInput!, $key: String!) { inventorySetQuantities(input: $input) @idempotent(key: $key) { userErrors { code field message } } }',
        'parcels' => 'query($id: ID!) { order(id: $id) { cancelledAt displayFulfillmentStatus displayFinancialStatus fulfillments(first: 10) { id status trackingInfo(first: 1) { number } }
            fulfillmentOrders(first: 30) { nodes { id status supportedActions { action } deliveryMethod { methodType } assignedLocation { location { id } } } } } }',
        'fulfil' => 'mutation($f: FulfillmentInput!) { fulfillmentCreate(fulfillment: $f) { fulfillment { id } userErrors { field message } } }',
        'track' => 'mutation($id: ID!, $t: FulfillmentTrackingInput!, $tell: Boolean) { fulfillmentTrackingInfoUpdate(fulfillmentId: $id, trackingInfoInput: $t, notifyCustomer: $tell) { userErrors { field message } } }',
        'paid' => 'mutation($id: ID!) { orderMarkAsPaid(input: { id: $id }) { userErrors { field message } } }',
        'cancel' => 'mutation($id: ID!, $tell: Boolean, $note: String) { orderCancel(orderId: $id, reason: OTHER, restock: true, notifyCustomer: $tell, staffNote: $note) { orderCancelUserErrors { field message } } }',
        'listen' => 'mutation($topic: WebhookSubscriptionTopic!, $url: String!) { webhookSubscriptionCreate(topic: $topic, webhookSubscription: { uri: $url }) { userErrors { field message } } }',
    ];

    /** Barang yang dah datang bersama senarai. */
    private array $goods = [];

    private int $chunk = self::CHUNK;

    // ---------- sambung ----------

    public static function configured(): bool
    {
        return self::demo() || (config('services.shopify.key') && config('services.shopify.secret'));
    }

    /** Alamat kedai dalam apa-apa bentuk yang orang biasa salin. Domain sendiri tak boleh dipakai untuk log masuk. */
    public static function domain(?string $s): ?string
    {
        $s = Str::lower(trim((string) $s));
        $s = preg_match('~^(?:https?://)?admin\.shopify\.com/store/([a-z0-9-]+)~', $s, $m) ? $m[1] : preg_replace('~^https?://|[/?#].*$~', '', $s);
        $s = str_contains($s, '.') ? $s : "$s.myshopify.com";

        return preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/', $s) && strlen($s) <= 100 ? $s : null;
    }

    public static function loginUrl(string $state, ?string $shop = null): string
    {
        return "https://$shop/admin/oauth/authorize?".http_build_query(['client_id' => config('services.shopify.key'), 'scope' => implode(',', self::SCOPES), 'redirect_uri' => route('market.callback'), 'state' => $state]);
    }

    public static function connect(string $code, array $query, Closure $free): array
    {
        $shop = self::domain(is_string($query['shop'] ?? null) ? $query['shop'] : null);
        if (! $shop || $shop !== $query['shop'] || ! self::signed($query)) {
            throw self::refusedLogin();
        }
        [$t, $j] = self::token($shop, ['code' => $code, 'expiring' => 1]);
        // write_x turut membawa read_x.
        $has = explode(',', str_replace(' ', '', (string) ($j['scope'] ?? '')));
        $ok = fn ($s) => in_array($s, $has, true) || in_array(preg_replace('/^read_/', 'write_', $s), $has, true);
        array_filter(self::SCOPES, fn ($s) => ! $ok($s)) && throw new MarketError(__('Shopify did not give all the permissions Orderia needs. Connect again and accept them.'));
        try {
            $r = self::read(self::post(Http::acceptJson(), $shop, $t['access_token'], 'shop', [], 20)) ?: self::silent();
        } catch (ConnectionException) {
            $r = self::silent();
        }
        is_array($r) || throw new MarketError($r);
        $s = $r['shop'];
        // Orderia kira semuanya dalam ringgit.
        $s['currencyCode'] === 'MYR' || throw new MarketError(__('This Shopify shop sells in :c. Orderia only works with shops that sell in ringgit.', ['c' => $s['currencyCode']]));
        $id = self::num($s['id']);
        $free($id);
        $places = self::places($r['locations']['nodes'] ?? []);

        return [$id => $t + ['name' => self::text($s['name'], 110) ?? $shop, 'domain' => $s['myshopifyDomain'], 'places' => $places, 'place' => (string) array_key_first($places) ?: null]];
    }

    /** Lokasi yang masih buka, yang menghantar order online dulu. @return array<string,string> */
    private static function places(array $rows): array
    {
        return collect($rows)->where('isActive', true)->sortByDesc('fulfillsOnlineOrders')->mapWithKeys(fn ($l) => [self::num($l['id']) => self::text($l['name'], 100) ?? '-'])->all();
    }

    /** Alamat balik daripada Shopify mesti ditandatangan. */
    private static function signed(array $q): bool
    {
        $sign = is_string($q['hmac'] ?? null) ? $q['hmac'] : '';
        unset($q['hmac'], $q['signature']);
        ksort($q);

        return config('services.shopify.secret') && hash_equals(hash_hmac('sha256', http_build_query($q), config('services.shopify.secret')), $sign);
    }

    /** Berita daripada Shopify. */
    public static function genuine(string $body, string $sign): bool
    {
        return config('services.shopify.secret') && hash_equals(base64_encode(hash_hmac('sha256', $body, config('services.shopify.secret'), true)), $sign);
    }

    private static function token(string $shop, array $d, ?Closure $refused = null): array
    {
        try {
            $r = Http::acceptJson()->asForm()->withoutRedirecting()->connectTimeout(8)->timeout(20)->post("https://$shop/admin/oauth/access_token", $d + ['client_id' => config('services.shopify.key'), 'client_secret' => config('services.shopify.secret')]);
        } catch (ConnectionException) {
            throw new MarketError(self::silent());
        }
        $j = $r->json();
        if ($r->status() >= 500 || $r->status() === 429) {
            throw new MarketError(self::silent());
        }
        if (! $r->successful() || ! is_string($j['access_token'] ?? null)) {
            // Hanya token yang ditolak bermaksud kena sambung semula. Kunci server yang salah bukan salah kedai.
            $refused && ($j['error'] ?? '') === 'invalid_grant' && $refused();
            throw self::refusedLogin();
        }

        return [['access_token' => $j['access_token'], 'refresh_token' => (string) ($j['refresh_token'] ?? ''), 'expires_at' => now()->addSeconds((int) ($j['expires_in'] ?? 3600)), 'relogin_at' => now()->addSeconds((int) ($j['refresh_token_expires_in'] ?? 7776000))], $j];
    }

    protected function renew(Closure $refused): array
    {
        return self::token($this->shop->domain, ['grant_type' => 'refresh_token', 'refresh_token' => $this->shop->refresh_token], $refused)[0];
    }

    public function listen(): void
    {
        // Alamat yang dah didaftar ditolak, dan itu memang tak apa.
        $this->many('post', 'listen', array_map(fn ($t) => ['topic' => $t, 'url' => route('webhooks.shopify')], self::NEWS));
    }

    /** Baca semula lokasi, supaya kedai yang tambah gudang di Shopify boleh memilihnya. */
    public function refreshPlaces(): void
    {
        $all = self::places($this->ask('shop')['locations']['nodes'] ?? []);
        $all && $this->shop->update(['places' => $all, 'place' => isset($all[$this->shop->place]) ? $this->shop->place : (string) array_key_first($all)]);
    }

    // ---------- order ----------

    /** Kali pertama, hanya order yang masih terbuka. Yang dah siap tak perlu masuk. */
    public function orders(string $field, int $from, int $to, ?string $status, string $cursor = ''): array
    {
        if ($status !== null && $status !== 'READY_TO_SHIP') {
            return [[], null];
        }
        $by = $field === 'create_time' ? 'created_at' : 'updated_at';
        $r = $this->ask('orders', ['q' => "$by:>='".self::iso($from)."' $by:<='".self::iso($to)."'".($status ? ' status:open' : ''), 'after' => $cursor ?: null], 45)['orders'];

        return [array_map(fn ($o) => self::num($o['id']), $r['nodes']), self::next($r)];
    }

    public function details(array $sn): array
    {
        $out = [];
        while ($sn) {
            $r = $this->many('post', 'details', [['ids' => array_map(fn ($id) => self::gid('Order', $id), array_slice($sn, 0, $this->chunk))]], 45)[0];
            if ($r === self::BIG && $this->chunk > 1) {
                $this->chunk = intdiv($this->chunk, 2);

                continue;
            }
            is_array($r) || throw new MarketError($r === self::BIG ? self::silent() : $r);
            array_splice($sn, 0, $this->chunk);
            foreach (array_filter($r['nodes']) as $o) {
                for ($l = $o['lineItems']; $at = self::next($l);) {
                    $l = $this->ask('lines', ['id' => $o['id'], 'after' => $at], 45)['order']['lineItems'];
                    array_push($o['lineItems']['nodes'], ...$l['nodes']);
                }
                $out[] = self::order($o);
            }
        }

        return $out;
    }

    /** Satu order dalam bentuk yang StoreDesk faham. */
    public static function order(array $o): array
    {
        $rm = fn ($k) => self::sen($o[$k]['shopMoney']['amount'] ?? 0);
        $a = $o['shippingAddress'] ?? [];
        $t = fn ($k) => trim((string) ($a[$k] ?? ''));
        $home = in_array($t('countryCodeV2'), ['', 'MY'], true);
        $line = implode(', ', array_filter([$t('company'), $t('address1'), $t('address2')]));
        // Alamat luar negara dibaca orang, bukan courier tempatan, jadi tulis penuh dalam satu baris.
        $line = $home ? $line : implode(', ', array_filter([$line, trim($t('zip').' '.$t('city')), $t('province'), $t('country')]));
        $f = collect($o['fulfillments'] ?? [])->where('status', '!=', 'CANCELLED');
        $way = collect($o['fulfillmentOrders']['nodes'] ?? [])->map(fn ($x) => $x['deliveryMethod']['methodType'] ?? null);

        return [
            'sn' => self::num($o['id']), 'name' => (string) $o['name'], 'at' => Carbon::parse($o['createdAt'])->timestamp,
            'cancelled' => ! empty($o['cancelledAt']), 'money' => (string) ($o['displayFinancialStatus'] ?? 'PENDING'), 'sent' => $o['displayFulfillmentStatus'] === 'FULFILLED', 'partly' => $o['displayFulfillmentStatus'] === 'PARTIALLY_FULFILLED',
            'done' => $f->isNotEmpty() && $f->every(fn ($x) => ($x['displayStatus'] ?? '') === 'DELIVERED'), 'parcels' => $f->pluck('id')->map(self::num(...))->values()->all(),
            'tracking' => (string) $f->map(fn ($x) => $x['trackingInfo'][0]['number'] ?? null)->filter()->first(),
            'cod' => (bool) preg_match('/cash on delivery|\bcod\b|bayar(an)? (semasa|masa|bila|tunai)/i', implode(' ', $o['paymentGatewayNames'] ?? [])),
            'pickup' => $way->contains('PICK_UP'), 'counter' => $way->contains('RETAIL') || ($o['sourceName'] ?? '') === 'pos',
            'note' => (string) ($o['note'] ?? ''), 'email' => (string) ($o['email'] ?? ''), 'phone' => $t('phone') ?: (string) ($o['phone'] ?? ''), 'buyer' => $t('name'),
            'address' => $line, 'postcode' => $home ? $t('zip') : '', 'city' => $home ? $t('city') : '', 'state' => $home ? ((ImportDesk::states()[ImportDesk::key($t('province'))] ?? null) ?: $t('province')) : '',
            'total' => $rm('currentTotalPriceSet'), 'shipping' => $rm('currentShippingPriceSet'), 'due' => $rm('totalOutstandingSet'),
            'items' => array_map(fn ($i) => [
                // Barang tanpa variasi dalam katalog, contohnya yang ditaip terus dalam order, dikenal melalui barisnya.
                'item_id' => self::num($i['product']['id'] ?? $i['id']), 'model_id' => empty($i['variant']) ? self::num($i['id']) : self::num($i['variant']['id']), 'loose' => empty($i['variant']),
                'name' => $i['title'], 'variant' => self::variant($i['variantTitle'] ?? null), 'sku' => $i['sku'] ?? null, 'photo' => null, 'grams' => 0,
                'price' => self::sen($i['originalUnitPriceSet']['shopMoney']['amount'] ?? 0), 'paid' => self::sen($i['discountedUnitPriceSet']['shopMoney']['amount'] ?? 0),
                'qty' => (int) $i['currentQuantity'], 'left' => (int) $i['unfulfilledQuantity'], 'ships' => (bool) $i['requiresShipping'],
            ], $o['lineItems']['nodes']),
        ];
    }

    // ---------- produk dan stok ----------

    public function items(string $cursor): array
    {
        $r = $this->ask('items', ['after' => $cursor ?: null, 'place' => $this->place()], 45)['productVariants'];
        $this->goods = [];
        foreach ($r['nodes'] as $v) {
            $p = $v['product'];
            if (in_array($p['status'], ['DRAFT', 'ARCHIVED'], true)) {
                continue;
            }
            $w = $v['inventoryItem']['measurement']['weight'] ?? null;
            $this->goods[] = ['item_id' => self::num($p['id']), 'model_id' => self::num($v['id']), 'name' => $p['title'], 'variant' => self::variant($v['title']), 'sku' => $v['sku'], 'photo' => $p['featuredMedia']['preview']['image']['url'] ?? null,
                'price' => self::sen($v['price']), 'stock' => (int) ($v['inventoryItem']['inventoryLevel']['quantities'][0]['quantity'] ?? 0),
                'grams' => $w ? (int) round($w['value'] * ['GRAMS' => 1, 'KILOGRAMS' => 1000, 'OUNCES' => 28.3495, 'POUNDS' => 453.592][$w['unit']]) : 0];
        }

        return [array_values(array_unique(array_column($this->goods, 'item_id'))), self::next($r)];
    }

    public function products(array $ids): array
    {
        return array_values(array_filter($this->goods, fn ($g) => in_array($g['item_id'], $ids, true)));
    }

    public function stock(array $sets): array
    {
        $out = array_fill_keys(array_keys($sets), []);
        $at = [];
        foreach ($sets as $k => $g) {
            foreach ($g as $l) {
                $at[$l->model_id] = [$k, $l->target()];
            }
        }
        foreach (array_chunk($at, 50, true) as $part) {
            foreach ($this->level($part) as $id => $why) {
                $out[$at[$id][0]][$id] = $why;
            }
        }

        return $out;
    }

    /** @param array<int,array{0:int,1:int}> $part id variasi => [_, bilangan baharu]. @return array<int,string> yang gagal */
    private function level(array $part, bool $again = true): array
    {
        $r = $this->many('post', 'levels', [['ids' => array_map(fn ($id) => self::gid('ProductVariant', $id), array_keys($part)), 'place' => $this->place()]])[0];
        if (is_string($r)) {
            return array_fill_keys(array_keys($part), $r === self::BIG ? self::silent() : $r);
        }
        $now = collect($r['nodes'])->filter()->mapWithKeys(fn ($v) => [self::num($v['id']) => $v['inventoryItem']]);
        $bad = $set = [];
        foreach ($part as $id => [, $n]) {
            $i = $now[$id] ?? null;
            $was = $i['inventoryLevel']['quantities'][0]['quantity'] ?? null;
            $why = match (true) {
                ! $i => __('This product is no longer in Shopify.'),
                ! $i['tracked'] => __('Shopify does not track the stock of this product. Turn on Track quantity there.'),
                $was === null => __('This product is not stocked at :p in Shopify.', ['p' => $this->shop->places[$this->shop->place] ?? '-']),
                default => null,
            };
            $why ? $bad[$id] = $why : ($was === $n || $set[$id] = ['inventoryItemId' => $i['id'], 'locationId' => $this->place(), 'quantity' => $n, 'changeFromQuantity' => $was]);
        }
        if (! $set) {
            return $bad;
        }
        // Satu yang ditolak menggagalkan semua, jadi asingkan yang bermasalah dan hantar yang lain sekali lagi.
        $r = $this->many('post', 'setStock', [['input' => ['name' => 'available', 'reason' => 'correction', 'quantities' => array_values($set)], 'key' => (string) Str::uuid()]])[0];
        $ids = array_keys($set);
        if (is_string($r)) {
            return $bad + array_fill_keys($ids, $r === self::BIG ? self::silent() : $r);
        }
        $no = [];
        $moved = false;
        foreach ($r['inventorySetQuantities']['userErrors'] ?? [] as $e) {
            $k = array_find($e['field'] ?? [], fn ($f) => ctype_digit((string) $f));
            // Ada jualan masuk antara baca dengan tulis.
            if (($e['code'] ?? '') === 'CHANGE_FROM_QUANTITY_STALE') {
                $moved = true;
            } else {
                $no += isset($ids[$k]) ? [$ids[$k] => self::said($e['message'])] : array_fill_keys($ids, self::said($e['message']));
            }
        }
        if (! $no && ! $moved) {
            return $bad;
        }
        $left = array_diff_key(array_intersect_key($part, $set), $no);

        return $bad + $no + ($left ? ($again ? $this->level($left, false) : array_fill_keys(array_keys($left), self::busy())) : []);
    }

    private function place(): string
    {
        return self::gid('Location', $this->shop->place ?: throw new MarketError(__('Choose which Shopify location the stock is for.')));
    }

    // ---------- berita balik ke Shopify ----------

    /** Keadaan terkini di Shopify, dibaca sebelum apa-apa dihantar supaya parcel yang sama tak dicatat dua kali. */
    public function parcels(string $ref): array
    {
        return $this->ask('parcels', ['id' => self::gid('Order', $ref)])['order'] ?? throw new StoreRefusal(__('This order is no longer in Shopify.'));
    }

    /** @return array<int,string> id parcel di Shopify */
    public function fulfil(array $order, array $tracking, bool $tell): array
    {
        $all = collect($order['fulfillmentOrders']['nodes'])->filter(fn ($f) => in_array($f['status'], ['OPEN', 'IN_PROGRESS', 'SCHEDULED', 'ON_HOLD', 'INCOMPLETE'], true) && ($f['deliveryMethod']['methodType'] ?? '') !== 'NONE');
        $go = $all->filter(fn ($f) => collect($f['supportedActions'])->contains('action', 'CREATE_FULFILLMENT'));
        if ($go->isEmpty()) {
            throw new StoreRefusal($all->contains('status', 'ON_HOLD') ? __('Shopify has this order on hold. Release the hold there, then send again.') : __('Shopify does not allow this order to be marked as shipped. Check it there.'));
        }
        $out = [];
        // Satu parcel di Shopify hanya boleh keluar dari satu lokasi.
        foreach ($go->groupBy(fn ($f) => $f['assignedLocation']['location']['id'] ?? '') as $g) {
            $r = $this->tell('fulfil', ['f' => ['lineItemsByFulfillmentOrder' => $g->map(fn ($f) => ['fulfillmentOrderId' => $f['id']])->values()->all(), 'notifyCustomer' => $tell] + ($tracking ? ['trackingInfo' => $tracking] : [])], 'fulfillmentCreate');
            $out[] = self::num($r['fulfillment']['id']);
        }

        return $out;
    }

    public function track(string $parcel, array $tracking, bool $tell): void
    {
        $this->tell('track', ['id' => self::gid('Fulfillment', $parcel), 't' => $tracking, 'tell' => $tell], 'fulfillmentTrackingInfoUpdate');
    }

    public function paid(string $ref): void
    {
        $this->tell('paid', ['id' => self::gid('Order', $ref)], 'orderMarkAsPaid');
    }

    /** Duit pembeli tak dipulangkan di sini. Kedai buat sendiri di Shopify. */
    public function drop(string $ref, bool $tell, ?string $note): void
    {
        $this->tell('cancel', ['id' => self::gid('Order', $ref), 'tell' => $tell, 'note' => $note ? Str::limit($note, 250) : null], 'orderCancel');
    }

    private function tell(string $path, array $d, string $in): array
    {
        $r = $this->ask($path, $d)[$in] ?? [];
        $no = $r['userErrors'] ?? $r['orderCancelUserErrors'] ?? [];

        return $no ? throw new StoreRefusal(self::said($no[0]['message'])) : $r;
    }

    // ---------- hantar ----------

    private function ask(string $path, array $d = [], int $wait = 20): array
    {
        $r = $this->many('post', $path, [$d], $wait)[0];

        return is_array($r) ? $r : throw new MarketError($r === self::BIG ? self::silent() : $r);
    }

    protected function send(string $method, string $path, array $part, int $wait): array
    {
        $out = [];
        for ($n = 0; $part; $n++) {
            $token = $this->fresh();
            $got = Http::pool(fn (Pool $p) => array_map(fn ($k, $d) => self::post($p->as("k$k")->acceptJson(), $this->shop->domain, $token, $path, $d, $wait), array_keys($part), $part));
            $slow = 0;
            foreach (array_keys($part) as $k) {
                $r = $got["k$k"] ?? null;
                // Shopify beri baldi mata yang terisi semula sedikit demi sedikit. Tunggu, bukan gagal.
                if ($n < self::WAITS && $s = self::throttled($r)) {
                    $slow = max($slow, $s);

                    continue;
                }
                $out[$k] = self::read($r);
                unset($part[$k]);
            }
            $part && Sleep::for($slow)->seconds();
        }

        return $out;
    }

    private static function post(mixed $http, string $shop, string $token, string $path, array $d, int $wait): mixed
    {
        return $http->withoutRedirecting()->connectTimeout(8)->timeout($wait)->withHeaders(['X-Shopify-Access-Token' => $token])
            ->post("https://$shop/admin/api/".self::VERSION.'/graphql.json', ['query' => self::QUERIES[$path]] + ($d ? ['variables' => $d] : []));
    }

    /** Berapa saat perlu menunggu, atau 0 kalau bukan sebab laju sangat. */
    private static function throttled(mixed $r): int
    {
        if (! $r instanceof Response) {
            return 0;
        }
        if ($r->status() === 429) {
            return min(10, max(1, (int) $r->header('Retry-After')));
        }
        if ($r->status() !== 200 || ($r->json('errors.0.extensions.code') ?? '') !== 'THROTTLED') {
            return 0;
        }
        $c = $r->json('extensions.cost') ?? [];

        return min(10, max(1, (int) ceil((($c['requestedQueryCost'] ?? 100) - ($c['throttleStatus']['currentlyAvailable'] ?? 0)) / max(1, $c['throttleStatus']['restoreRate'] ?? 100))));
    }

    private static function read(mixed $r): array|string|false
    {
        $j = $r instanceof Response ? $r->json() : null;
        if ($r instanceof Response && in_array($r->status(), [402, 403, 404, 423], true)) {
            return __('Shopify says this shop is closed or frozen. Check it there.');
        }
        if ($r instanceof Response && $r->status() === 401) {
            return false;
        }
        if (! is_array($j) || $r->status() >= 500) {
            return self::silent();
        }
        // Data separuh, contohnya order tanpa alamat, tak dipakai langsung.
        if ($no = $j['errors'] ?? null) {
            $say = is_string($no) ? $no : (string) ($no[0]['message'] ?? '-');

            return match (is_array($no) ? ($no[0]['extensions']['code'] ?? '') : '') {
                'THROTTLED' => self::busy(),
                'MAX_COST_EXCEEDED' => self::BIG,
                'INTERNAL_SERVER_ERROR' => self::silent(),
                default => preg_match('/not approved to (access|use)/i', $say) ? __('This Shopify app may not read buyer details yet. Ask for protected customer data access in the Shopify Dev Dashboard.') : self::said($say),
            };
        }

        return is_array($j['data'] ?? null) ? $j['data'] : self::silent();
    }

    protected function pretend(string $path, array $data): array
    {
        return ShopifyDemo::answer($path, $data, $this->shop);
    }

    // ---------- kecil ----------

    private static function gid(string $kind, string|int $id): string
    {
        return "gid://shopify/$kind/$id";
    }

    public static function num(string $gid): string
    {
        return (string) preg_replace('~^.*/(\d+).*$~', '$1', $gid);
    }

    private static function sen(mixed $v): int
    {
        return (int) round((float) $v * 100);
    }

    private static function iso(int $t): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $t);
    }

    private static function next(array $page): ?string
    {
        return $page['pageInfo']['hasNextPage'] ? $page['pageInfo']['endCursor'] : null;
    }

    /** Produk tanpa variasi dinamakan "Default Title" oleh Shopify. */
    private static function variant(?string $v): ?string
    {
        return $v === 'Default Title' ? null : $v;
    }

    // ---------- tak berkaitan: kedai pilih courier sendiri ----------

    public function ways(Collection $orders): array
    {
        return [];
    }

    public function ship(Collection $orders, array $send): array
    {
        return [];
    }

    public function tracking(Collection $orders): array
    {
        return [];
    }

    public function labels(Collection $orders): array
    {
        return [[], []];
    }

    public static function reasons(Order $o): array
    {
        return [];
    }

    public function cancel(Order $o, string $why, Collection $listings): void {}

    public function answerCancel(Order $o, bool $yes): void {}

    public function payouts(array $sn): array
    {
        return [];
    }
}
