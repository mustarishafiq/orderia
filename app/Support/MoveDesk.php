<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Import;
use App\Models\Order;
use App\Models\PastOrder;
use App\Models\StoreOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pindah daripada sistem lama: senarai pelanggan dan sejarah order.
 *
 * Bentuk hasil semakan sama dengan ImportDesk::check(). Bezanya baris di sini disimpan
 * berkelompok, sebab satu fail boleh berisi beribu order.
 */
class MoveDesk
{
    /** Had satu fail datang daripada bilangan baris. */
    public const MAX = Sheet::MAX_ROWS;

    private const CHUNK = 500;

    /** Bulan Melayu yang Carbon tak kenal. */
    private const MONTHS = ['januari' => 'Jan', 'februari' => 'Feb', 'mac' => 'Mar', 'mei' => 'May', 'julai' => 'Jul', 'ogos' => 'Aug', 'ogo' => 'Aug', 'oktober' => 'Oct', 'okt' => 'Oct', 'disember' => 'Dec', 'dis' => 'Dec'];

    public static function fields(string $kind): array
    {
        $where = [
            'address' => [__('Address'), false, 38, ['22, Jalan Contoh 4', '8, Lorong Contoh 2'], __('Street and area only.')],
            'postcode' => [__('Postcode'), false, 11, ['43000', '10200'], __('Five digits.')],
            'city' => [__('City'), false, 16, ['Kajang', 'George Town'], __('For the shipping label.')],
            'state' => [__('State'), false, 16, ['Selangor', 'Pulau Pinang'], __('Short names such as KL or Penang are fine.')],
        ];

        return $kind === 'customers' ? [
            'name' => [__('Customer name'), true, 24, ['Siti Hajar', 'Ravi Kumar'], __('Name on the parcel.')],
            'phone' => [__('Phone'), true, 16, ['0123456789', '0198765432'], __('This is how a returning customer is recognised.')],
            'email' => [__('Email'), false, 24, ['', 'ravi@example.com'], __('Used for messages to the buyer.')],
            ...$where,
            'note' => [__('Note'), false, 28, [__('Regular customer'), ''], __('Only your staff can see this.')],
        ] : [
            'ref' => [__('Order reference'), false, 18, ['WP-1001', 'WP-1001', 'WP-1002'], __('Rows with the same reference become one order.')],
            'date' => [__('Order date'), true, 14, ['14/03/2026', '14/03/2026', '15/03/2026'], __('Day, month, year. The time is optional.')],
            'name' => [__('Customer name'), false, 24, ['Siti Hajar', 'Siti Hajar', 'Ravi Kumar'], __('Name on the parcel.')],
            'phone' => [__('Phone'), false, 16, ['0123456789', '0123456789', '0198765432'], __('Links the order to a customer. Hidden numbers are left out.')],
            'email' => [__('Email'), false, 24, ['', '', 'ravi@example.com'], __('Used for messages to the buyer.')],
            ...array_map(fn ($x) => [$x[0], $x[1], $x[2], [$x[3][0], $x[3][0], $x[3][1]], $x[4]], $where),
            'product' => [__('Product name'), false, 32, [__('Sambal garing'), __('Banana chips'), __('Sambal garing')], __('Does not have to be in Products.')],
            'variant' => [__('Variant'), false, 14, ['240 g', '500 g', '240 g'], __('Size, colour or flavour.')],
            'sku' => ['SKU', false, 14, ['SG-240', 'KK-500', 'SG-240'], __('Shown when the product name is empty.')],
            'qty' => [__('Quantity'), false, 11, [2, 1, 3], __('Left empty means 1.')],
            'price' => [__('Price (RM)'), false, 12, [18.9, 12.5, 18.9], __('Price of one unit.')],
            'total' => [__('Order total (RM)'), true, 16, [58.3, 58.3, 65.7], __('Left empty means the products are added up.')],
            'status' => [__('Status'), false, 14, [__('Completed'), __('Completed'), __('Cancelled')], __('Completed, returned or cancelled. Left empty means completed.')],
            'channel' => [__('Channel'), false, 14, ['WhatsApp', 'WhatsApp', 'Shopee'], __('Where the order came from.')],
            'tracking' => [__('Tracking number'), false, 20, ['', '', ''], __('Kept for reference.')],
            'note' => [__('Note'), false, 28, ['', '', ''], __('Only your staff can see this.')],
        ];
    }

    /** Nama lajur lain, termasuk yang dipakai dalam eksport Shopify, WooCommerce, Shopee, TikTok Shop dan Lazada. */
    public static function also(string $kind): array
    {
        $who = [
            'phone' => ['phone', 'telefon', 'phonenumber', 'nombortelefon', 'notelefon', 'notel', 'hp', 'nohp', 'mobile', 'contact', 'contactno', 'tel', 'whatsapp', 'receiverphone', 'shippingphone', 'billingphone', 'phoneshipping', 'phonebilling', 'defaultaddressphone', 'customerphone', 'handphone'],
            'email' => ['email', 'emel', 'emailaddress', 'billingemail', 'customeremail', 'emailbilling'],
            'address' => ['address', 'alamat', 'shippingaddress', 'deliveryaddress', 'alamatpenghantaran', 'address1', 'fulladdress', 'alamatpenuh', 'shippingstreet', 'shippingaddress1', 'defaultaddressaddress1', 'billingaddress', 'address12shipping', 'address12billing', 'detailaddress', 'streetaddress'],
            'postcode' => ['postcode', 'poskod', 'zip', 'zipcode', 'postalcode', 'shippingzip', 'shippingpostcode', 'defaultaddresszip', 'postcodeshipping', 'postcodebilling', 'shippingpostalcode'],
            'city' => ['city', 'bandar', 'town', 'daerah', 'shippingcity', 'defaultaddresscity', 'cityshipping', 'citybilling', 'postcity'],
            'state' => ['state', 'negeri', 'province', 'shippingstate', 'shippingprovince', 'shippingprovincename', 'defaultaddressprovincecode', 'statenameshipping', 'statecodeshipping', 'stateshipping'],
            'note' => ['note', 'nota', 'remark', 'remarks', 'catatan', 'notes', 'customernote', 'buyernote', 'remarkfrombuyer', 'buyermessage'],
        ];

        return $kind === 'customers' ? ['name' => ['customername', 'fullname', 'name', 'nama', 'namapenuh', 'namapelanggan', 'customer', 'pelanggan', 'buyer', 'pembeli', 'recipient', 'penerima', 'firstname', 'displayname']] + $who : [
            'ref' => ['orderreference', 'orderid', 'ordernumber', 'orderno', 'noorder', 'nomborder', 'nomborpesanan', 'nopesanan', 'ordersn', 'reference', 'ref', 'rujukan', 'invoiceno', 'invoice', 'noinvois', 'order'],
            'date' => ['orderdate', 'date', 'tarikh', 'tarikhorder', 'tarikhpesanan', 'ordercreationdate', 'createdat', 'createdtime', 'createtime', 'datecreated', 'orderdatetime', 'ordertime', 'paidat', 'paidtime', 'orderpaidtime'],
            'name' => ['customername', 'receivername', 'recipientname', 'recipient', 'shippingname', 'namapelanggan', 'namapenerima', 'penerima', 'name', 'nama', 'customer', 'pelanggan', 'fullnameshipping', 'fullnamebilling', 'billingname', 'buyername', 'buyer', 'pembeli', 'buyerusername', 'usernamebuyer', 'firstnameshipping', 'firstnamebilling'],
            ...$who,
            'product' => ['productname', 'namaproduk', 'product', 'produk', 'itemname', 'lineitemname', 'item', 'items', 'barang', 'title', 'namabarang'],
            'variant' => ['variant', 'variasi', 'variationname', 'variation', 'option', 'saiz', 'size'],
            'sku' => ['sku', 'skureferenceno', 'sellersku', 'lineitemsku', 'productsku', 'productcode', 'kodproduk', 'itemcode', 'parentskureferenceno'],
            'qty' => ['quantity', 'qty', 'kuantiti', 'lineitemquantity', 'bilangan', 'unit', 'units'],
            'price' => ['pricerm', 'price', 'harga', 'hargarm', 'unitprice', 'hargaseunit', 'dealprice', 'lineitemprice', 'itemcost', 'paidprice', 'skuunitoriginalprice'],
            'total' => ['ordertotalrm', 'ordertotal', 'grandtotal', 'total', 'jumlah', 'jumlahorder', 'jumlahrm', 'totalrm', 'orderamount', 'ordertotalamount', 'totalamount', 'jumlahbayaran', 'amount', 'amountrm', 'totalprice'],
            'status' => ['status', 'orderstatus', 'keadaan', 'statusorder', 'statuspesanan', 'fulfillmentstatus', 'financialstatus'],
            'channel' => ['channel', 'saluran', 'source', 'sumber', 'platform', 'marketplace', 'saleschannel'],
            'tracking' => ['trackingnumber', 'trackingno', 'tracking', 'nombortracking', 'notracking', 'trackingid', 'trackingcode', 'awb', 'awbnumber', 'consignmentno'],
        ];
    }

    /** Dalam eksport Shopify, lajur "Name" ialah nombor order, bukan nama pembeli. */
    public static function fix(array $map, array $keys): array
    {
        $i = array_search('name', $keys, true);
        if ($i !== false && in_array('lineitemname', $keys, true)) {
            $map = array_filter($map, fn ($at) => $at !== $i);
            $map['ref'] = $i;
            foreach (['shippingname', 'billingname'] as $k) {
                isset($map['name']) || ($at = array_search($k, $keys, true)) === false || $map['name'] = $at;
            }
        }

        return $map;
    }

    // ---------- pelanggan ----------

    public static function customers(array $rows, array $opts): array
    {
        $names = array_map(fn ($f) => $f[0], self::fields('customers'));
        $have = self::known(array_map(fn ($r) => ImportDesk::phone($r['phone']), $rows));
        $seen = $out = [];
        foreach ($rows as $n => $r) {
            $why = [];
            $say = function (string $f, string $t) use (&$why, $names) {
                $why[] = $names[$f].': '.$t;
            };
            foreach ($r as $f => $v) {
                $v === '#ERROR' && $say($f, __('the cell has an Excel error'));
            }
            foreach (['name' => 100, 'email' => 190, 'address' => 300, 'city' => 60, 'note' => 500] as $f => $max) {
                mb_strlen($r[$f]) > $max && $say($f, __('too long, up to :n letters', ['n' => $max]));
            }
            $r['name'] === '' && $say('name', __('empty'));
            $phone = ImportDesk::phone($r['phone']);
            preg_match('/^\d{8,15}$/', $phone) || $say('phone', $r['phone'] === '' ? __('empty') : __('":v" is not a phone number', ['v' => Str::limit($r['phone'], 25)]));
            $r['email'] === '' || filter_var($r['email'], FILTER_VALIDATE_EMAIL) || $say('email', __('":v" is not an email address', ['v' => Str::limit($r['email'], 40)]));
            $post = self::postcode($r['postcode']);
            $post === null && $say('postcode', __('must be five digits'));
            $state = self::state($r['state']);
            $state === null && $say('state', __('":v" is not known', ['v' => Str::limit($r['state'], 30)]));

            $d = array_filter(['name' => $r['name'], 'email' => $r['email'], 'address' => $r['address'], 'postcode' => (string) $post, 'city' => $r['city'], 'state' => (string) $state, 'note' => $r['note']], fn ($v) => $v !== '');
            $c = $have[$phone] ?? null;
            // Maklumat yang dah ada tak diganti melainkan orang memilihnya.
            $new = $c ? array_filter($d, fn ($v, $f) => $v !== (string) $c->$f && (! empty($opts['replace']) || (string) $c->$f === ''), ARRAY_FILTER_USE_BOTH) : $d;
            $twin = $why ? null : ($seen[$phone] ?? null);
            $why || $seen[$phone] ??= $n;
            $sub = [];
            foreach ($c && ! $twin ? $new : [] as $f => $v) {
                $sub[] = [$names[$f], (string) $c->$f === '' ? __('empty') : Str::limit($c->$f, 40), Str::limit($v, 40)];
            }
            $out[] = ['at' => [$n], 'state' => match (true) {
                (bool) $why => 'bad',
                (bool) $twin => 'same',
                ! $c => 'new',
                default => $new ? 'change' : 'same',
            }, 'why' => $why, 'title' => $r['name'] ?: __('No name'), 'sub' => nomborTelefon($phone), 'moves' => $sub, 'rm' => null,
                'info' => $twin ? __('Same phone number as row :n', ['n' => $twin]) : implode(', ', array_filter([$r['city'], (string) $state])), 'data' => ['id' => $c?->id, 'phone' => $phone, 'set' => $new]];
        }

        return $out;
    }

    // ---------- order lama ----------

    public static function past(array $rows, array $opts): array
    {
        $names = array_map(fn ($f) => $f[0], self::fields('past'));
        $groups = [];
        $last = null;
        foreach ($rows as $n => $r) {
            // Baris tanpa rujukan, tarikh dan nama ialah barang tambahan untuk order di atasnya.
            $k = $r['ref'] !== '' ? 'r'.Str::lower($r['ref']) : ($last !== null && $r['date'] === '' && $r['name'] === '' && $r['phone'] === '' ? $last : 'n'.$n);
            $groups[$k][$n] = $r;
            $last = $k;
        }
        $chan = [];
        foreach (config('orderia.channels') as $k => $c) {
            $chan[self::key($k)] = $chan[self::key($c['name'])] = $k;
        }
        $have = self::known(array_map(fn ($r) => ImportDesk::phone($r['phone']), $rows));
        $us = ($opts['date'] ?? 'dmy') === 'mdy';
        $soon = now()->addDay();
        $out = $same = [];
        foreach ($groups as $g) {
            $why = [];
            $at = array_key_first($g);
            $say = function (int $n, string $f, string $t) use (&$why, $names, $g) {
                $why[] = (count($g) > 1 ? __('Row :n', ['n' => $n]).', ' : '').$names[$f].': '.$t;
            };
            $d = [];
            foreach (['ref', 'date', 'name', 'phone', 'email', 'address', 'postcode', 'city', 'state', 'status', 'channel', 'tracking', 'note'] as $f) {
                $v = array_filter(array_column($g, $f), fn ($x) => $x !== '');
                $d[$f] = (string) reset($v);
            }
            foreach ($g as $n => $r) {
                foreach ($r as $f => $v) {
                    $v === '#ERROR' && $say($n, $f, __('the cell has an Excel error'));
                }
            }
            $day = self::date($d['date'], $us);
            if ($d['date'] === '') {
                $say($at, 'date', __('empty'));
            } elseif ($d['date'] !== '#ERROR' && (! $day || $day->year < 2000)) {
                $say($at, 'date', __('":v" is not a date', ['v' => Str::limit($d['date'], 25)]));
            } elseif ($day?->gt($soon)) {
                $say($at, 'date', __(':d has not happened yet', ['d' => $day->format('d/m/Y')]));
            }
            $status = self::status($d['status']);
            if ($status === 'open') {
                $say($at, 'status', __('":v" is still running. Add it under Orders instead', ['v' => Str::limit($d['status'], 30)]));
            } elseif ($status === null) {
                $say($at, 'status', __('":v" is not known. Use Completed, Returned or Cancelled', ['v' => Str::limit($d['status'], 30)]));
            }
            $items = $lines = $sums = [];
            $sum = 0;
            foreach ($g as $n => $r) {
                if ($r['total'] !== '' && $r['total'] !== '#ERROR') {
                    ($m = ImportDesk::money($r['total'])) === null || $m > 999999900 ? $say($n, 'total', __('":v" is not an amount', ['v' => Str::limit($r['total'], 20)])) : $sums[] = $m;
                }
                $item = $r['product'] !== '' ? $r['product'] : $r['sku'];
                if ($item === '' || $item === '#ERROR') {
                    continue;
                }
                $q = $r['qty'] === '' ? 1 : ImportDesk::whole($r['qty']);
                if ($q === null || $q > 99999) {
                    $say($n, 'qty', __('":v" must be a whole number up to :n', ['v' => Str::limit($r['qty'], 20), 'n' => '99,999']));

                    continue;
                }
                $rm = $r['price'] === '' ? null : ImportDesk::money($r['price']);
                $r['price'] !== '' && $rm === null && $r['price'] !== '#ERROR' && $say($n, 'price', __('":v" is not an amount', ['v' => Str::limit($r['price'], 20)]));
                $sum += $q * (int) $rm;
                $rm !== null && $lines[] = $q * $rm;
                count($items) < 100 && $items[] = ['name' => Str::limit(trim($item.' '.$r['variant']), 180), 'sku' => Str::limit($r['sku'], 60, ''), 'qty' => $q, 'price' => $rm];
            }
            if (! $sums && ! $lines) {
                $say($at, 'total', __('empty'));
            }
            // Ada fail yang ulang jumlah order pada setiap baris, ada yang letak jumlah setiap baris.
            $total = match (true) {
                ! $sums => $sum,
                count(array_unique($sums)) > 1 || (count($sums) > 1 && $lines === $sums) => array_sum($sums),
                default => $sums[0],
            };
            $phone = ImportDesk::phone($d['phone']);
            $phone = preg_match('/^\d{8,15}$/', $phone) ? $phone : null;
            $post = self::postcode($d['postcode']);
            $state = self::state($d['state']);
            $email = filter_var($d['email'], FILTER_VALIDATE_EMAIL) ? Str::limit($d['email'], 190, '') : null;
            $cut = fn (string $f, int $n) => $d[$f] === '' ? null : Str::limit($d[$f], $n, '');
            $source = $d['channel'] === '' ? ($opts['channel'] ?? null) : ($chan[self::key($d['channel'])] ?? Str::limit($d['channel'], 40, ''));
            $hash = $d['ref'] !== '' ? 'r'.Str::lower($d['ref']) : 'c'.json_encode([$day?->toDateTimeString(), Str::lower($d['name']), $phone, $total, $items]);
            // Dua baris yang memang serupa dalam satu fail masih dua order.
            $same[$hash] = ($same[$hash] ?? 0) + 1;
            $out[] = ['at' => array_keys($g), 'state' => $why ? 'bad' : 'new', 'why' => $why, 'title' => $d['name'] ?: ($d['ref'] ?: __('No name')), 'sub' => implode(', ', array_filter([$day ? tarikh($day) : '', $phone ? nomborTelefon($phone) : ''])), 'ref' => $d['name'] ? $d['ref'] : '',
                'what' => array_map(fn ($i) => "{$i['qty']} x {$i['name']}", $items), 'rm' => $total, 'stage' => $status, 'link' => $phone === null ? null : isset($have[$phone]),
                'data' => ['row' => ['token' => sha1($hash.'|'.$same[$hash]), 'ref' => $cut('ref', 60), 'placed_at' => $day, 'status' => $status, 'channel' => $source ?: null, 'name' => $cut('name', 100), 'phone' => $phone,
                    'address' => Str::limit(implode(', ', array_filter([$d['address'], trim("$post $d[city]"), $state ?: $d['state']])), 400, '') ?: null, 'tracking' => $cut('tracking', 60), 'note' => $cut('note', 400), 'items' => $items, 'total' => $total],
                    'who' => ['name' => $cut('name', 100), 'email' => $email, 'address' => $cut('address', 300), 'postcode' => $post ?: null, 'city' => $cut('city', 60), 'state' => $state ?: null]]];
        }

        return self::had($out);
    }

    /** Tanda order yang dah ada, sama ada daripada fail lain atau terus daripada marketplace. */
    private static function had(array $out): array
    {
        $old = $live = [];
        foreach (array_chunk($out, self::CHUNK) as $part) {
            $rows = array_column(array_column($part, 'data'), 'row');
            $old += PastOrder::whereIn('token', array_column($rows, 'token'))->pluck('id', 'token')->all();
            $live += Order::whereIn('ext', array_filter(array_column($rows, 'ref')))->pluck('number', 'ext')->all()
                + StoreOrder::whereIn('name', array_filter(array_column($rows, 'ref')))->with('order:id,number')->get()->mapWithKeys(fn ($x) => [$x->name => $x->order->number])->all();
        }
        foreach ($out as &$x) {
            $r = $x['data']['row'];
            if ($x['state'] === 'new' && (isset($old[$r['token']]) || isset($live[$r['ref']]))) {
                $x['state'] = 'same';
                $x['number'] = $live[$r['ref']] ?? null;
            }
        }

        return $out;
    }

    // ---------- simpan ----------

    /** @return array{added:int,changed:int,skipped:int} */
    public static function save(Import $i, array $rows): array
    {
        $rows = array_values(array_filter($rows, fn ($x) => $x['state'] !== 'bad'));
        $go = array_values(array_filter($rows, fn ($x) => $x['state'] !== 'same'));
        $n = ['added' => 0, 'changed' => 0];
        // Semua atau tiada langsung, supaya import yang terputus boleh dijalankan semula dari mula.
        DB::transaction(function () use ($i, $go, &$n) {
            foreach (array_chunk($go, self::CHUNK) as $part) {
                if ($i->kind === 'customers') {
                    $n['added'] += self::add($i, array_map(fn ($x) => ['phone' => $x['data']['phone']] + $x['data']['set'], array_filter($part, fn ($x) => $x['state'] === 'new')));
                    foreach (array_filter($part, fn ($x) => $x['state'] === 'change') as $x) {
                        Customer::findOrFail($x['data']['id'])->update($x['data']['set']);
                        $n['changed']++;
                    }

                    continue;
                }
                $n['added'] += self::keep($i, array_column($part, 'data'));
            }
        });

        return $n + ['skipped' => count($rows) - $n['added'] - $n['changed']];
    }

    private static function add(Import $i, array $people): int
    {
        $base = ['team_id' => $i->team_id, 'import_id' => $i->id, 'created_at' => now(), 'updated_at' => now()] + array_fill_keys(['email', 'address', 'postcode', 'city', 'state', 'note'], null);

        return $people ? Customer::insertOrIgnore(array_values(array_map(function ($p) use ($base) {
            $row = $p + $base;
            ksort($row);

            return $row;
        }, $people))) : 0;
    }

    /** @param array<int,array{row:array,who:array}> $part */
    private static function keep(Import $i, array $part): int
    {
        $new = [];
        $ids = self::known(array_column(array_column($part, 'row'), 'phone'));
        // Order terbaru yang menentukan nama dan alamat pelanggan baru.
        usort($part, fn ($a, $b) => $b['row']['placed_at'] <=> $a['row']['placed_at']);
        foreach ($part as ['row' => $r, 'who' => $w]) {
            if ($r['phone'] && $w['name'] && ! isset($ids[$r['phone']])) {
                $new[$r['phone']] ??= ['phone' => $r['phone']] + $w;
            }
        }
        self::add($i, $new);
        $ids = self::known(array_column(array_column($part, 'row'), 'phone'))->map->id->all();
        $n = PastOrder::insertOrIgnore(array_map(fn ($x) => ['placed_at' => $x['row']['placed_at']->toDateTimeString(), 'items' => json_encode($x['row']['items'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)] + $x['row']
            + ['team_id' => $i->team_id, 'import_id' => $i->id, 'customer_id' => $ids[$x['row']['phone']] ?? null, 'created_at' => now(), 'updated_at' => now()], $part));
        self::recount(array_values($ids));

        return $n;
    }

    /** Batalkan satu import. Pelanggan yang dah ada order atau dah diubah kekal, dan maklumat yang ditukar tak dikembalikan. @return array{orders:int,customers:int} */
    public static function undo(Import $i): array
    {
        return DB::transaction(function () use ($i) {
            if (! Import::whereKey($i->id)->where('status', 'done')->whereNull('undone_at')->whereIn('kind', ['customers', 'past'])->lockForUpdate()->exists()) {
                return ['orders' => 0, 'customers' => 0];
            }
            $ids = PastOrder::where('import_id', $i->id)->whereNotNull('customer_id')->distinct()->pluck('customer_id')->all();
            $orders = PastOrder::where('import_id', $i->id)->delete();
            self::recount($ids);
            $people = Customer::where('import_id', $i->id)->where('past_n', 0)->whereDoesntHave('orders')->whereDoesntHave('past')->where('updated_at', '<=', $i->done_at)->delete();
            $i->update(['undone_at' => now()]);
            $i->drop();

            return ['orders' => $orders, 'customers' => $people];
        });
    }

    /** Order marketplace yang ditarik kemudian menggantikan salinan daripada sistem lama, supaya tak dikira dua kali. */
    public static function replaced(string $ref): void
    {
        $x = PastOrder::where('ref', $ref)->first();
        if ($x) {
            $x->delete();
            self::recount(array_filter([$x->customer_id]));
        }
    }

    /** Hanya order yang selesai dikira, sama macam order biasa. */
    private static function recount(array $ids): void
    {
        $q = fn (string $x) => DB::raw("(select $x from past_orders p where p.customer_id = customers.id and p.status = 'done')");
        foreach (array_chunk($ids, self::CHUNK) as $part) {
            DB::table('customers')->whereIn('id', $part)->update(['past_n' => $q('count(*)'), 'past_rm' => $q('coalesce(sum(p.total), 0)'), 'past_at' => $q('max(p.placed_at)')]);
        }
    }

    // ---------- baca sel ----------

    /** Bulan dulu atau hari dulu? Satu tarikh seperti 03/25/2026 cukup untuk menjawab bagi seluruh fail. */
    public static function order(array $dates): string
    {
        $us = false;
        foreach ($dates as $v) {
            if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-]\d{2,4}\b#', $v, $m)) {
                if ($m[1] > 12) {
                    return 'dmy';
                }
                $us = $us || $m[2] > 12;
            }
        }

        return $us ? 'mdy' : 'dmy';
    }

    /** Fail ni guna tarikh yang boleh dibaca dua cara. */
    public static function twoWays(array $dates): bool
    {
        return (bool) array_filter($dates, fn ($v) => preg_match('#^\d{1,2}[/.\-]\d{1,2}[/.\-]\d{2,4}\b#', $v));
    }

    public static function date(string $v, bool $us = false): ?Carbon
    {
        $tz = config('app.timezone');
        try {
            // Tarikh yang selnya diformat sebagai nombor biasa.
            if (preg_match('/^\d{5}(\.\d+)?$/', $v)) {
                return $v >= 36526 && $v < 73051 ? Carbon::create(1899, 12, 30, 0, 0, 0, $tz)->addDays((int) $v)->addSeconds((int) round(fmod((float) $v, 1) * 86400)) : null;
            }
            if (preg_match('#^(\d{1,4})[/.\-](\d{1,2})[/.\-](\d{1,4})(?:[ T,]+(\d{1,2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?\s*([ap]m)?)?\s*(Z|UTC|[+\-]\d{2}:?\d{2})?$#i', $v, $m)) {
                [$y, $mo, $d] = strlen($m[1]) === 4 ? [$m[1], $m[2], $m[3]] : [$m[3], $m[$us ? 1 : 2], $m[$us ? 2 : 1]];
                $y = strlen($y) === 2 ? "20$y" : $y;
                $h = (int) ($m[4] ?? 0);
                $ap = strtolower($m[7] ?? '');
                $h = $ap === 'pm' && $h < 12 ? $h + 12 : ($ap === 'am' && $h === 12 ? 0 : $h);
                if (! checkdate((int) $mo, (int) $d, (int) $y) || $h > 23 || ($m[5] ?? 0) > 59 || ($m[6] ?? 0) > 59) {
                    return null;
                }

                return Carbon::create((int) $y, (int) $mo, (int) $d, $h, (int) ($m[5] ?? 0), (int) ($m[6] ?? 0), ($m[8] ?? '') ?: $tz)->setTimezone($tz);
            }
            // Tarikh dengan nama bulan. Perkataan seperti "semalam" tak diterima.
            $t = preg_replace_callback('/[a-z]+/i', fn ($w) => self::MONTHS[strtolower($w[0])] ?? $w[0], $v);

            return preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\b/i', $t) && preg_match('/\b\d{4}\b/', $t) && preg_match('/\b\d{1,2}\b/', $t) ? Carbon::parse($t, $tz)->setTimezone($tz) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** done, returned, cancelled, open (belum selesai), atau null kalau tak dikenali. */
    public static function status(string $v): ?string
    {
        $k = self::key($v);
        $any = fn (string $r) => (bool) preg_match("/$r/", $k);

        return match (true) {
            $k === '' => 'done',
            $any('cancel|batal|void|expired|rejected') => 'cancelled',
            $any('partiallyrefunded') => 'done',
            $any('return|refund|pulang|faileddelivery|gagal') => 'returned',
            $any('unpaid|unfulfil|partial|pending|process|proses|toship|readytoship|onhold|draft|belum|awaiting|menunggu|tunggu|packed') || in_array($k, ['new', 'baru', 'open', 'confirmed', 'topay'], true) => 'open',
            $any('complete|deliver|selesai|sampai|done|paid|bayar|success|berjaya|fulfil|ship|hantar|dipos|closed|receive|terima|transit|tamat|lunas') => 'done',
            default => null,
        };
    }

    /** Kosong kalau tiada, null kalau salah. Excel buang 0 di depan, jadi 05000 tinggal 5000. */
    private static function postcode(string $v): ?string
    {
        return $v === '' ? '' : (preg_match('/^\d{4,5}$/', $v = ltrim($v, "'")) ? str_pad($v, 5, '0', STR_PAD_LEFT) : null);
    }

    private static function state(string $v): ?string
    {
        static $all;
        $all ??= ImportDesk::states();

        return $v === '' ? '' : ($all[self::key($v)] ?? null);
    }

    private static function key(string $v): string
    {
        return ImportDesk::key($v);
    }

    /** Pelanggan yang dah ada, ikut nombor telefon. */
    private static function known(iterable $phones)
    {
        $got = (new Customer)->newCollection();
        foreach (collect($phones)->filter()->unique()->chunk(self::CHUNK) as $part) {
            $got = $got->concat(Customer::whereIn('phone', $part->values())->get());
        }

        return $got->keyBy('phone');
    }
}
