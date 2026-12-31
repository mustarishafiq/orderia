<?php

namespace App\Support\Market;

use App\Models\Chat;
use App\Models\Order;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Klien Lazada Open Platform. Dokumentasi: https://open.lazada.com/apps/doc/api
 *
 * Setiap order ada dua bahagian: kepala (pembeli dan alamat) dan barang. Status, courier dan parcel ada pada barang sahaja.
 */
class Lazada extends Client
{
    public const MARKET = 'lazada';

    public const CHAT = true;

    /** Nombor templat mesej => jenis. */
    private const CARD = [1 => 'text', 3 => 'image', 4 => 'sticker', 6 => 'video', 10006 => 'product', 10007 => 'order'];

    public const FEE_GAP = 3300;

    private const API = 'https://api.lazada.com.my/rest';

    private const AUTH = 'https://auth.lazada.com/rest';

    /** Status kita => penapis senarai order. */
    private const FILTER = ['UNPAID' => 'unpaid', 'READY_TO_SHIP' => 'pending', 'RETRY_SHIP' => 'packed', 'PROCESSED' => 'ready_to_ship'];

    /** Status barang yang masih bergerak, dari yang paling awal. */
    private const MOVING = ['UNPAID' => ['unpaid'], 'READY_TO_SHIP' => ['pending', 'topack', 'repacked', 'packed'], 'PROCESSED' => ['ready_to_ship_pending', 'ready_to_ship', 'toship'], 'SHIPPED' => ['shipped', 'shipping']];

    private const OPEN = ['pending', 'topack', 'repacked'];

    private const GONE = ['canceled', 'cancelled'];

    /** Had offset Lazada untuk senarai produk. */
    private const DEEP = 10000;

    private const PAGE = 100;

    /** Kepala order yang dah datang dalam senarai, supaya tak ditanya dua kali. */
    private array $heads = [];

    /** Produk yang dah datang dalam senarai. */
    private array $goods = [];

    public static function configured(): bool
    {
        return self::demo() || (config('services.lazada.key') && config('services.lazada.secret'));
    }

    public static function loginUrl(string $state): string
    {
        return 'https://auth.lazada.com/oauth/authorize?'.http_build_query(['response_type' => 'code', 'force_auth' => 'true', 'redirect_uri' => route('market.callback'), 'client_id' => config('services.lazada.key'), 'state' => $state]);
    }

    public static function connect(string $code, array $query, Closure $free): array
    {
        [$t, $d] = self::token('create', ['code' => $code]);
        // Orderia kira semuanya dalam ringgit.
        $my = collect($d['country_user_info'] ?? $d['country_user_info_list'] ?? [])->firstWhere('country', 'my');
        $id = (string) ($my['seller_id'] ?? '');
        preg_match('/^\d{1,20}$/', $id) || throw new MarketError(__('This account has no Lazada shop in Malaysia.'));
        $free($id);
        try {
            $r = self::read(self::ask(Http::acceptJson(), 'get', 'seller/get', [], $t['access_token'], 20));
        } catch (ConnectionException) {
            $r = null;
        }

        return [$id => $t + ['name' => self::text(is_array($r) ? ($r['data']['name'] ?? null) : null, 110) ?? 'Lazada '.($my['short_code'] ?? $id)]];
    }

    /** Penanda halaman: tarikh mula dan offset. Tarikh digerakkan dulu, supaya order yang berubah semasa dibaca tak melompat keluar. */
    public function orders(string $field, int $from, int $to, ?string $status, string $cursor = ''): array
    {
        if ($status !== null && ! isset(self::FILTER[$status])) {
            return [[], null];
        }
        [$at, $skip] = array_map(intval(...), explode('|', $cursor ?: "$from|0"));
        $by = $field === 'create_time' ? 'created' : 'updated';
        $rows = $this->call('get', 'orders/get', array_filter(["{$by}_after" => self::iso($at), "{$by}_before" => self::iso($to), 'sort_by' => "{$by}_at", 'sort_direction' => 'ASC', 'limit' => self::PAGE, 'offset' => $skip, 'status' => $status ? self::FILTER[$status] : null]), 45)['data']['orders'] ?? [];
        $new = array_filter($rows, fn ($o) => ($this->heads[$o['order_id']]['updated_at'] ?? null) !== ($o['updated_at'] ?? ''));
        $this->heads = array_column($new, null, 'order_id') + $this->heads;
        $last = $rows ? self::time(end($rows)["{$by}_at"] ?? null) : 0;

        return [array_map(strval(...), array_column($new, 'order_id')), count($rows) < self::PAGE ? null : ($last > $at ? "$last|0" : "$at|".($skip + self::PAGE))];
    }

    /** Permintaan batal yang belum dijawab. Lazada batalkan sendiri kalau penjual terlalu lama diam. */
    public function asking(): ?array
    {
        $out = [];
        for ($n = 1; $n <= 20; $n++) {
            $r = $this->call('get', 'reverse/getreverseordersforseller', ['page_no' => $n, 'page_size' => 50, 'request_type_list' => '["CANCEL"]', 'reverse_status_list' => '["REQUEST_INITIATE"]'])['result'] ?? [];
            array_push($out, ...array_map(strval(...), array_column($r['items'] ?? [], 'trade_order_id')));
            if (count($r['items'] ?? []) < 50) {
                break;
            }
        }

        return array_values(array_unique($out));
    }

    public function details(array $sn): array
    {
        $ask = array_values(array_filter($sn, fn ($id) => ! isset($this->heads[$id]['order_id'])));
        foreach ($this->many('get', 'order/get', array_map(fn ($id) => ['order_id' => $id], $ask)) as $r) {
            $d = is_string($r) ? throw new MarketError($r) : ($r['data'] ?? []);
            isset($d['order_id']) && $this->heads[$d['order_id']] = $d;
        }
        $lines = $this->lines($sn);
        $out = [];
        foreach ($sn as $id) {
            // Kepala dari senarai boleh dipakai sekali sahaja, sebab status order terus berubah.
            $head = $this->heads[$id] ?? null;
            $this->heads[$id] = ['updated_at' => $head['updated_at'] ?? null];
            if (isset($head['order_id']) && ! empty($lines[$id])) {
                $out[] = self::order($head, $lines[$id]);
            }
        }

        return $out;
    }

    /** Barang bagi setiap order. Barang yang Lazada simpan dan hantar sendiri tak guna stok kedai ni. @return array<string,array> */
    private function lines(array $sn): array
    {
        $out = [];
        foreach (array_chunk($sn, 50) as $part) {
            foreach ($this->call('get', 'orders/items/get', ['order_ids' => '['.implode(',', $part).']'], 45)['data'] ?? [] as $r) {
                $out[$r['order_id'] ?? ''] = array_values(array_filter($r['order_items'] ?? [], fn ($i) => ! self::yes($i['is_fbl'] ?? 0) && ! self::yes($i['is_digital'] ?? 0)));
            }
        }

        return $out;
    }

    /** Satu order dalam bentuk yang MarketDesk faham. Setiap barang ialah satu unit. */
    public static function order(array $d, array $lines): array
    {
        $a = $d['address_shipping'] ?? [];
        $live = self::live($lines);
        $one = $live[0] ?? $lines[0] ?? [];
        $why = collect($lines)->map(fn ($i) => ($i['reason_detail'] ?? '') ?: ($i['reason'] ?? ''))->filter()->first();
        $packs = array_values(array_unique(array_filter(array_column($live, 'package_id'))));
        $zip = $a['post_code'] ?? '';
        $city = ($a['address4'] ?? '') ?: ($a['city'] ?? '');

        return ['sn' => (string) $d['order_id'], 'status' => self::state($lines), 'at' => self::time($d['created_at'] ?? null), 'paid' => self::time($one['payment_time'] ?? null), 'due' => self::time($one['sla_time_stamp'] ?? null),
            'name' => trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')) ?: ($d['customer_first_name'] ?? null), 'phone' => ($a['phone'] ?? '') ?: ($a['phone2'] ?? null),
            'address' => implode(', ', array_filter(array_unique([$a['address1'] ?? '', ($a['address5'] ?? '') === $zip ? '' : ($a['address5'] ?? ''), trim("$zip $city"), $a['address3'] ?? '']))), 'postcode' => $zip, 'city' => $city, 'state' => $a['address3'] ?? null,
            'carrier' => $one['shipment_provider'] ?? null, 'buyer' => $one['buyer_id'] ?? null, 'note' => ($d['buyer_note'] ?? '') ?: ($d['remarks'] ?? null), 'asked' => $why, 'why' => $why, 'package' => count($packs) === 1 ? (string) $packs[0] : '',
            'items' => array_map(self::item(...), $lines)];
    }

    private static function item(array $i): array
    {
        preg_match('/^(\d+)_[A-Z]{2}-(\d+)$/', (string) ($i['shop_sku'] ?? ''), $m) || preg_match('/-i(\d+)-s(\d+)/', (string) ($i['product_detail_url'] ?? ''), $m);
        $sku = ($i['sku_id'] ?? 0) ?: ($m[2] ?? 0);

        // Baucar Lazada dibayar balik kepada penjual, jadi hanya baucar penjual ditolak.
        return ['item_id' => $m[1] ?? $sku, 'model_id' => $sku, 'name' => $i['name'] ?? null, 'variant' => $i['variation'] ?? null, 'sku' => $i['sku'] ?? null, 'photo' => self::https($i['product_main_image'] ?? null),
            'price' => sen($i['item_price'] ?? 0), 'paid' => max(0, sen($i['item_price'] ?? 0) - sen($i['voucher_seller'] ?? 0) - sen($i['voucher_seller_lpi'] ?? 0)), 'qty' => in_array($i['status'] ?? '', self::GONE, true) ? 0 : 1, 'grams' => 0];
    }

    private static function live(array $lines): array
    {
        return array_values(array_filter($lines, fn ($i) => ! in_array($i['status'] ?? '', self::GONE, true)));
    }

    /** Status order ialah status barang yang paling lambat. */
    private static function state(array $lines): string
    {
        $live = self::live($lines);
        $has = array_column($live, 'status');
        foreach ($live ? self::MOVING : [] as $state => $of) {
            if (array_intersect($has, $of)) {
                $ask = array_filter($live, fn ($i) => self::yes($i['need_cancel_confirm'] ?? 0) || self::yes($i['is_cancel_pending'] ?? 0));
                // Prajualan: deposit dah dibayar tapi bakinya belum.
                $owe = array_filter($live, fn ($i) => str_starts_with((string) ($i['stage_pay_status'] ?? ''), 'unpaid'));

                return $state === 'SHIPPED' ? $state : ($ask ? 'IN_CANCEL' : ($owe && $state === 'READY_TO_SHIP' ? 'UNPAID' : $state));
            }
        }

        // Selebihnya gagal dihantar, rosak atau hilang di tangan courier.
        return in_array('returned', $has, true) ? 'TO_RETURN' : (array_intersect($has, ['delivered', 'confirmed']) ? 'COMPLETED' : 'CANCELLED');
    }

    public function ways(Collection $orders): array
    {
        $lines = $this->lines($orders->pluck('ext')->all());
        $go = $orders->map(function ($o) use ($lines) {
            $live = self::live($lines[$o->ext] ?? []);
            $of = fn (array $s) => array_values(array_filter($live, fn ($i) => in_array($i['status'] ?? '', $s, true)));

            return $live && ! array_filter($live, fn ($i) => self::yes($i['delivery_option_sof'] ?? 0)) && count($of([...self::OPEN, 'packed', ...self::MOVING['PROCESSED']])) === count($live)
                ? ['order' => $o->ext, 'items' => array_column($of(self::OPEN), 'order_item_id'), 'packs' => array_values(array_unique(array_column($of(['packed']), 'package_id'))), 'type' => 'TFS'] : null;
        });
        $ask = $go->filter(fn ($g) => $g && $g['items'])->map(fn ($g) => ['getShipmentProvidersReq' => json_encode(['orders' => [['order_id' => (int) $g['order'], 'order_item_ids' => array_map(intval(...), $g['items'])]]])])->all();
        $got = $this->many('get', 'order/shipment/providers/get', $ask);

        return $go->map(function ($g, $id) use ($got) {
            $r = $got[$id] ?? null;
            // 0 bermaksud penjual kena pilih gudang transit sendiri.
            $why = is_string($r) ? $r : (! $g || (string) ($r['result']['data']['platform_default'] ?? 1) === '0' ? __('Arrange this one in :m.', ['m' => 'Lazada Seller Center']) : null);

            // Kutipan atau hantar sendiri ikut tetapan kedai di Seller Center.
            return ['pickup' => null, 'drop' => $why ? false : ['type' => ($r['result']['data']['shipping_allocate_type'] ?? '') ?: $g['type']] + $g, 'fixed' => true, 'why' => $why];
        })->all();
    }

    /** Pack, kemudian sedia dihantar. Kalau langkah kedua gagal, cubaan seterusnya sambung dari situ. */
    public function ship(Collection $orders, array $send): array
    {
        $bad = $packs = [];
        $pack = $orders->filter(fn ($o) => $send[$o->id]['items'])->map(fn ($o) => ['packReq' => json_encode(['pack_order_list' => [['order_id' => (int) $o->ext, 'order_item_list' => array_map(intval(...), $send[$o->id]['items'])]], 'delivery_type' => 'dropship', 'shipping_allocate_type' => $send[$o->id]['type']])])->all();
        foreach ($this->many('post', 'order/fulfill/pack', $pack, 45) as $id => $r) {
            $rows = is_string($r) ? [] : array_merge(...array_column($r['result']['data']['pack_order_list'] ?? [], 'order_item_list'));
            $bad[$id] = is_string($r) ? $r : self::fault($rows);
            $packs[$id] = array_filter(array_column($rows, 'package_id'));
        }
        $bad = array_filter($bad);
        $go = $orders->reject(fn ($o) => isset($bad[$o->id]))->map(fn ($o) => array_values(array_unique([...$send[$o->id]['packs'], ...($packs[$o->id] ?? [])])))->filter()
            ->map(fn ($p) => ['readyToShipReq' => json_encode(['packages' => array_map(fn ($id) => ['package_id' => $id], $p)])])->all();
        foreach ($this->many('post', 'order/package/rts', $go, 45) as $id => $r) {
            $bad[$id] = is_string($r) ? $r : self::fault($r['result']['data']['packages'] ?? []);
        }

        return $orders->map(fn ($o) => $bad[$o->id] ?? null)->all();
    }

    /** success di atas tak bermaksud setiap barang berjaya. */
    private static function fault(array $rows): ?string
    {
        $no = array_find($rows, fn ($i) => (string) ($i['item_err_code'] ?? '0') !== '0');

        return $rows ? ($no ? self::said((string) (($no['msg'] ?? '') ?: $no['item_err_code'])) : null) : self::silent();
    }

    public function tracking(Collection $orders): array
    {
        $lines = $this->lines($orders->pluck('ext')->all());

        return $orders->map(fn ($o) => (string) collect(self::live($lines[$o->ext] ?? []))->pluck('tracking_code')->filter()->first())->filter()->all();
    }

    public function labels(Collection $orders): array
    {
        $lines = $this->lines($orders->pluck('ext')->all());
        $of = $orders->keyBy('ext')->map(fn ($o) => array_values(array_unique(array_filter(array_column(self::live($lines[$o->ext] ?? []), 'package_id')))))->filter()
            ->map(fn ($p) => ['getDocumentReq' => json_encode(['doc_type' => 'PDF', 'packages' => array_map(fn ($id) => ['package_id' => $id], array_slice($p, 0, 20)), 'print_item_list' => false])])->all();
        $files = $url = [];
        foreach ($this->many('get', 'order/package/document/get', $of, 45) as $sn => $r) {
            $d = is_array($r) ? ($r['result']['data'] ?? []) : [];
            $file = base64_decode((string) ($d['file'] ?? ''), true) ?: '';
            if (str_starts_with($file, '%PDF')) {
                $files[$sn] = $file;
            } elseif (self::safe($u = (string) self::https($d['pdf_url'] ?? ''))) {
                $url[$sn] = $u;
            }
        }
        $files += self::download($url);

        return [array_values($files), $orders->reject(fn ($o) => isset($files[$o->ext]))->pluck('ext')->values()->all()];
    }

    /** Lazada beri senarai sebab yang berbeza bagi setiap order, jadi yang dipilih dipadankan semasa membatalkan. */
    public static function reasons(Order $o): array
    {
        return ['stock' => __('Out of stock'), 'price' => __('Wrong price')];
    }

    public function cancel(Order $o, string $why, Collection $listings): void
    {
        $q = ['order_id' => $o->ext, 'order_item_id_list' => '['.implode(',', array_column(self::live($this->lines([$o->ext])[$o->ext] ?? []), 'order_item_id')).']'];
        $r = $this->call('get', 'order/reverse/cancel/validate', $q)['data'] ?? [];
        $can = $r['reason_options'] ?? [];
        $id = array_find($can, fn ($x) => preg_match($why === 'price' ? '/pric/i' : '/stock/i', (string) ($x['reason_name'] ?? '')))['reason_id'] ?? null;
        if ($id === null) {
            throw new MarketError(! $can && ($r['tip_content'] ?? '') ? self::said($r['tip_content']) : __(':m does not accept this reason for this order. Choose another one, or cancel it in Seller Center.', ['m' => self::title()]));
        }
        $r = $this->call('get', 'order/reverse/cancel/create', $q + ['reason_id' => $id], 30)['data'] ?? [];
        if (($r['tip_type'] ?? '') === 'error') {
            throw new MarketError(self::said((string) ($r['tip_content'] ?? '-')));
        }
        $this->sure($o);
    }

    public function answerCancel(Order $o, bool $yes): void
    {
        $ask = array_filter(self::live($this->lines([$o->ext])[$o->ext] ?? []), fn ($i) => self::yes($i['need_cancel_confirm'] ?? 0));
        $ids = array_unique(array_filter(array_column($ask, 'reverse_order_id'))) ?: throw new MarketError(__('The buyer\'s request is no longer waiting for an answer. Update this order.'));
        foreach ($ids as $id) {
            $this->call('get', 'order/reverse/cancel/seller/decide', ['reverse_order_id' => $id, 'agree_cancel' => $yes ? 'true' : 'false'], 30);
        }
        $yes && $this->sure($o);
    }

    /** Lazada batalkan di belakang tabir. Selepas parcel diatur, courier pun kena setuju. */
    private function sure(Order $o): void
    {
        for ($i = 0; $i < 3; $i++) {
            $i && usleep(700_000);
            if (($all = $this->lines([$o->ext])[$o->ext] ?? []) && ! self::live($all)) {
                return;
            }
        }
        throw new MarketError(__(':m has not confirmed the cancellation yet. The order changes here once it does.', ['m' => self::title()]));
    }

    public function payouts(array $sn): array
    {
        $day = ['start_time' => today()->subDays(179)->toDateString(), 'end_time' => today()->toDateString(), 'limit' => 500];
        $got = $this->many('get', 'finance/transaction/details/get', array_map(fn ($id) => ['trade_order_id' => $id] + $day, array_combine($sn, $sn)), 30);

        // Caj masuk sikit demi sikit. Jumlahnya hanya muktamad bila semua baris dah dibayar.
        return array_map(fn ($r) => array_sum(array_map(fn ($x) => sen($x['amount'] ?? 0), $r['data'])),
            array_filter($got, fn ($r) => is_array($r) && ! empty($r['data']) && ! array_filter($r['data'], fn ($x) => ! in_array(strtolower((string) ($x['paid_status'] ?? '')), ['yes', 'paid'], true))));
    }

    /** Penanda halaman: penapis, kemudian offset. */
    public function items(string $cursor): array
    {
        [$by, $skip] = explode('|', $cursor ?: 'live|0');
        $rows = $this->call('get', 'products/get', ['filter' => $by, 'offset' => $skip, 'limit' => 50], 45)['data']['products'] ?? [];
        $this->goods = array_column($rows, null, 'item_id');
        $next = ['live' => 'sold-out|0', 'sold-out' => 'inactive|0', 'inactive' => null];

        return [array_keys($this->goods), count($rows) === 50 && $skip + 50 < self::DEEP ? "$by|".($skip + 50) : $next[$by]];
    }

    public function products(array $ids): array
    {
        $out = [];
        foreach (array_intersect_key($this->goods, array_flip($ids)) as $p) {
            $about = self::open($p['attributes'] ?? []);
            foreach (self::open($p['skus'] ?? []) as $s) {
                if (empty($s['SkuId']) || ($s['Status'] ?? '') === 'deleted') {
                    continue;
                }
                $sale = (float) ($s['special_price'] ?? 0) > 0 && (empty($s['special_to_date']) || Carbon::parse($s['special_to_date'])->isFuture());
                $out[] = ['item_id' => $p['item_id'], 'model_id' => $s['SkuId'], 'name' => $about['name'] ?? null, 'variant' => implode(', ', array_filter(self::open($s['saleProp'] ?? []), is_string(...))), 'sku' => $s['SellerSku'] ?? null,
                    'photo' => self::https(array_values(array_filter([...self::open($s['Images'] ?? []), ...self::open($p['images'] ?? [])]))[0] ?? null),
                    'price' => sen($sale ? $s['special_price'] : ($s['price'] ?? 0)), 'stock' => max(0, (int) ($s['Available'] ?? $s['quantity'] ?? 0)), 'grams' => (int) round((float) ($s['package_weight'] ?? 0) * 1000),
                    // Kosong bermaksud lebih dari satu gudang.
                    'warehouse' => count(self::open($s['multiWarehouseInventories'] ?? [])) > 1 ? '' : null];
            }
        }

        return $out;
    }

    public function stock(array $sets): array
    {
        $many = __('This listing is kept in several warehouses. Set its stock at :m.', ['m' => self::title()]);
        $out = $ask = $of = [];
        foreach ($sets as $k => $g) {
            $out[$k] = $g->filter(fn ($l) => $l->warehouse === '')->mapWithKeys(fn ($l) => [$l->model_id => $many])->all();
            foreach ($g->reject(fn ($l) => $l->warehouse === '')->chunk(20) as $j => $part) {
                $ask["$k-$j"] = self::xml($part);
                $of["$k-$j"] = [$k, $part];
            }
        }
        $again = [];
        foreach ($this->many('post', 'product/stock/sellable/update', $ask, 30) as $key => $r) {
            [$k, $part] = $of[$key];
            foreach (is_string($r) ? $part : [] as $l) {
                // Satu variasi yang ditolak menggagalkan semua, jadi cuba satu per satu.
                $part->count() > 1 ? $again["$k-$l->model_id"] = self::xml(collect([$l])) : $out[$k][$l->model_id] = $r;
            }
        }
        foreach ($this->many('post', 'product/stock/sellable/update', $again, 30) as $key => $r) {
            [$k, $id] = explode('-', $key);
            is_string($r) && $out[$k][$id] = $r;
        }

        return $out;
    }

    /** @param Collection $part Listing */
    private static function xml(Collection $part): array
    {
        return ['payload' => '<Request><Product><Skus>'.$part->map(fn ($l) => "<Sku><ItemId>$l->item_id</ItemId><SkuId>$l->model_id</SkuId><SellableQuantity>".min(999999, $l->target()).'</SellableQuantity></Sku>')->implode('').'</Skus></Product></Request>'];
    }

    /** Tandatangan berita yang Lazada hantar kepada kita. */
    public static function genuine(string $body, string $sign): bool
    {
        $key = (string) config('services.lazada.secret');

        return $key !== '' && hash_equals(hash_hmac('sha256', config('services.lazada.key').$body, $key), strtolower($sign));
    }

    /** Penanda halaman: masa mula dan id chat terakhir. */
    public function chats(string $cursor = ''): array
    {
        [$at, $id] = explode('|', $cursor ?: now()->getTimestampMs().'|', 2);
        $r = $this->call('get', 'im/session/list', array_filter(['start_time' => $at, 'page_size' => 20, 'last_session_id' => $id]))['data'] ?? [];

        return [array_map(fn ($c) => ['ext' => (string) ($c['session_id'] ?? ''), 'buyer' => isset($c['buyer_id']) ? (string) $c['buyer_id'] : null, 'name' => $c['title'] ?? null, 'photo' => $c['head_url'] ?? null,
            'at' => self::secs($c['last_message_time'] ?? 0), 'unread' => (int) ($c['unread_count'] ?? 0), 'last' => (string) ($c['last_message_id'] ?? ''), 'open' => true], $r['session_list'] ?? []), self::further($r, 'last_session_id', $cursor)];
    }

    private static function further(array $r, string $id, string $was): ?string
    {
        $next = ($r['next_start_time'] ?? '').'|'.($r[$id] ?? '');

        return self::yes($r['has_more'] ?? false) && ! empty($r['next_start_time']) && $next !== $was ? $next : null;
    }

    public function chatMessages(Chat $c, string $cursor = ''): array
    {
        [$at, $id] = explode('|', $cursor ?: now()->getTimestampMs().'|', 2);
        $r = $this->call('get', 'im/message/list', array_filter(['session_id' => $c->ext, 'start_time' => $at, 'page_size' => 20, 'last_message_id' => $id]))['data'] ?? [];

        return [array_map(function ($m) {
            $in = json_decode((string) ($m['content'] ?? ''), true);
            $in = is_array($in) ? $in : ['txt' => $m['content'] ?? null];
            $kind = self::CARD[(int) ($m['template_id'] ?? 0)] ?? 'other';

            return self::note(['ext' => (string) ($m['message_id'] ?? ''), 'from' => match (true) {
                (int) ($m['type'] ?? 1) === 2 => 'system',
                (int) ($m['from_account_type'] ?? 0) === 1 => 'buyer',
                default => self::yes($m['auto_reply'] ?? false) ? 'auto' : 'shop',
            }, 'kind' => (int) ($m['status'] ?? 0) === 1 ? 'gone' : $kind, 'text' => self::any($in, 'txt', 'text', 'title'), 'url' => self::any($in, 'imgUrl', 'img_url', 'videoUrl', 'video_url', 'url'),
                'ref' => $kind === 'order' ? self::any($in, 'orderId', 'order_id') : self::any($in, 'itemId', 'item_id'), 'at' => self::secs($m['send_time'] ?? 0), 'why' => ($m['process_msg'] ?? '') ?: null]);
        }, $r['message_list'] ?? []), self::further($r, 'last_message_id', $cursor)];
    }

    public function say(Chat $c, string $kind, string $what): array
    {
        $in = $kind === 'order' ? ['order_id' => $what] : ['txt' => $what];
        if ($kind === 'image') {
            [$w, $h] = getimagesizefromstring($what) ?: [0, 0];
            $in = ['img_url' => (string) ($this->call('post', 'image/upload', ['_file' => $what], 45)['data']['image']['url'] ?? ''), 'width' => $w, 'height' => $h];
            $in['img_url'] === '' && throw new MarketError(self::silent());
        }
        $r = $this->call('post', 'im/message/send', ['session_id' => $c->ext, 'template_id' => array_search($kind, self::CARD, true)] + $in)['data'] ?? [];

        return ['ext' => (string) ($r['message_id'] ?? ''), 'chat' => null, 'url' => $in['img_url'] ?? null];
    }

    public function readChat(Chat $c): void
    {
        $this->call('post', 'im/session/read', ['session_id' => $c->ext, 'last_read_message_id' => (string) $c->last_ext]);
    }

    public function openChat(Order $o): array
    {
        $r = $this->call('post', 'im/session/open', ['order_id' => $o->ext]);

        return ['ext' => (string) (self::any($r, 'session_id') ?? self::any(is_array($r['data'] ?? null) ? $r['data'] : [], 'session_id') ?? throw new MarketError(self::silent())), 'buyer' => null];
    }

    protected function pretend(string $path, array $data): array
    {
        return ['code' => '0'] + LazadaDemo::answer($path, $data, $this->shop);
    }

    protected function send(string $method, string $path, array $part, int $wait): array
    {
        $token = $this->fresh();
        $got = Http::pool(fn (Pool $p) => array_map(fn ($k, $d) => self::ask($p->as("k$k")->acceptJson(), $method, $path, $d, $token, $wait), array_keys($part), $part));

        return array_combine(array_keys($part), array_map(fn ($k) => self::read($got["k$k"] ?? null), array_keys($part)));
    }

    private static function ask(mixed $http, string $method, string $path, array $d, ?string $token, int $wait, string $host = self::API): mixed
    {
        $q = array_filter(['app_key' => config('services.lazada.key'), 'access_token' => $token, 'sign_method' => 'sha256', 'timestamp' => (string) now()->getTimestampMs()]);
        // Isi fail tak ditandatangani.
        $file = $d['_file'] ?? null;
        unset($d['_file']);
        $q['sign'] = self::sign("/$path", $q + $d);
        $http = $http->withoutRedirecting()->connectTimeout(8)->timeout($wait);
        if ($file !== null) {
            return $http->attach('image', $file, 'gambar.jpg')->post("$host/$path?".http_build_query($q));
        }

        return $method === 'get' ? $http->get("$host/$path?".http_build_query($q + $d)) : $http->asForm()->post("$host/$path?".http_build_query($q), $d);
    }

    public static function sign(string $path, array $q): string
    {
        ksort($q, SORT_STRING);

        return strtoupper(hash_hmac('sha256', $path.implode('', array_map(fn ($k, $v) => $k.$v, array_keys($q), $q)), (string) config('services.lazada.secret')));
    }

    private static function read(mixed $r): array|string|false
    {
        $j = $r instanceof Response ? $r->json() : null;
        if (! is_array($j) || ! isset($j['code']) || $r->status() >= 500) {
            return self::silent();
        }
        $code = (string) $j['code'];
        $in = $j['result'] ?? null;
        $say = (string) ($j['detail'][0]['message'] ?? $j['message'] ?? '');

        return match (true) {
            $code === '0' && is_array($in) && isset($in['success']) && ! self::yes($in['success']) => self::said((string) (($in['error_msg'] ?? '') ?: ($in['error_code'] ?? '-'))),
            // Jawapan chat simpan hasilnya di luar.
            $code === '0' && isset($j['success']) && ! self::yes($j['success']) => self::said((string) (($j['err_message'] ?? '') ?: ($j['err_code'] ?? '-'))),
            $code === '0' => $j,
            $code === 'IllegalAccessToken' => false,
            $code === '901', (bool) preg_match('/CallLimit/i', $code), (bool) preg_match('/too frequent|frequency exceeds/i', $say) => self::busy(),
            (bool) preg_match('/^(Service|Remote|System).*(Timeout|Unavailable|Error)$/i', $code) => self::silent(),
            default => self::said($say ?: $code),
        };
    }

    protected function renew(Closure $refused): array
    {
        return self::token('refresh', ['refresh_token' => $this->shop->refresh_token], $refused)[0];
    }

    /** @return array{0:array,1:array} medan MarketShop, dan jawapan asal */
    private static function token(string $what, array $d, ?Closure $refused = null): array
    {
        try {
            $r = self::ask(Http::acceptJson(), 'get', "auth/token/$what", $d, null, 20, self::AUTH);
        } catch (ConnectionException) {
            throw new MarketError(self::silent());
        }
        $j = $r->json();
        if ($r->status() >= 500 || $r->status() === 429 || ! is_array($j)) {
            throw new MarketError(self::silent());
        }
        if (! is_string($j['access_token'] ?? null)) {
            // Hanya token yang ditolak bermaksud kena log masuk semula. Kunci server yang salah bukan salah kedai.
            $refused && preg_match('/IllegalRefreshToken|AUTH_TYPE_UNSUPPORTED/i', ($j['code'] ?? '').' '.($j['message'] ?? '')) && $refused();
            throw self::refusedLogin();
        }
        $until = now()->addSeconds((int) ($j['expires_in'] ?? 0));
        $left = (int) ($j['refresh_expires_in'] ?? 0);

        // Token pembaharuan Lazada tak boleh dipanjangkan, jadi penjual kena log masuk semula sebelum ia tamat.
        return [['access_token' => $j['access_token'], 'refresh_token' => (string) ($j['refresh_token'] ?? ''), 'expires_at' => $until, 'relogin_at' => $left > 0 ? now()->addSeconds($left) : $until], $j];
    }

    private static function yes(mixed $v): bool
    {
        return filter_var($v, FILTER_VALIDATE_BOOL);
    }

    /** Sebahagian medan Lazada datang sebagai teks JSON. */
    private static function open(mixed $v): array
    {
        return is_array($v) ? $v : (is_string($v) && is_array($x = json_decode($v, true)) ? $x : []);
    }

    /** Lazada campur milisaat dan teks tarikh. */
    private static function time(mixed $v): int
    {
        return is_numeric($v) ? intdiv((int) $v, 1000) : (is_string($v) ? (strtotime($v) ?: 0) : 0);
    }

    private static function iso(int $t): string
    {
        return Carbon::createFromTimestamp($t, config('app.timezone'))->toIso8601String();
    }

    private static function https(mixed $u): mixed
    {
        return is_string($u) ? preg_replace('#^(http:)?//#', 'https://', $u) : null;
    }
}
