<?php

namespace App\Support;

use App\Models\Import;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Stock;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tukar baris Excel jadi produk atau order.
 *
 * check() tak mengubah apa-apa, dan run() guna hasil check() yang sama,
 * jadi apa yang dilihat orang dalam semakan itulah yang akan disimpan.
 */
class ImportDesk
{
    public const MAX = ['products' => 2000, 'orders' => 1000, 'customers' => MoveDesk::MAX, 'past' => MoveDesk::MAX];

    /** Fail daripada sistem lama, dibaca dan disimpan oleh MoveDesk. */
    public const MOVES = ['customers', 'past'];

    /**
     * Medan => [nama lajur, wajib, lebar, contoh, penerangan].
     *
     * @return array<string,array{0:string,1:bool,2:int,3:array<int,string|int|float>,4:string}>
     */
    public static function fields(string $kind): array
    {
        if (in_array($kind, self::MOVES, true)) {
            return MoveDesk::fields($kind);
        }

        return $kind === 'products' ? [
            'sku' => ['SKU', true, 18, ['SG-240', 'KK-500'], __('Your own code. An existing SKU is updated, a new one is added.')],
            'name' => [__('Product name'), true, 32, [__('Sambal garing'), __('Banana chips')], __('Needed for new products.')],
            'variant' => [__('Variant'), false, 14, ['240 g', '500 g'], __('Size, colour or flavour.')],
            'price' => [__('Price (RM)'), true, 12, [18.9, 12.5], __('Needed for new products.')],
            'cost' => [__('Cost (RM)'), false, 12, [9, 6.2], __('Used to work out the profit.')],
            'stock' => [__('Stock on the shelf'), false, 18, [120, 80], __('Opening stock for new products.')],
            'low_at' => [__('Warn me when stock reaches'), false, 26, [20, 10], __('Left empty means warn at 0.')],
            'grams' => [__('Weight (g)'), false, 12, [280, 540], __('Used for courier prices.')],
            'barcode' => [__('Barcode'), false, 18, ['9556001234567', ''], __('Used when scanning.')],
            'shelf' => [__('Shelf'), false, 14, ['A-03', 'B-01'], __('Where the product is kept.')],
        ] : [
            'ref' => [__('Order reference'), false, 18, ['A101', 'A101', 'A102'], __('Rows with the same reference become one order.')],
            'name' => [__('Customer name'), true, 24, ['Siti Hajar', 'Siti Hajar', 'Ravi Kumar'], __('Name on the parcel.')],
            'phone' => [__('Phone'), true, 16, ['0123456789', '0123456789', '0198765432'], __('Malaysian numbers can start with 0 or 60.')],
            'email' => [__('Email'), false, 24, ['', '', 'ravi@example.com'], __('Used for messages to the buyer.')],
            'address' => [__('Address'), false, 38, ['22, Jalan Contoh 4', '22, Jalan Contoh 4', '8, Lorong Contoh 2'], __('Street and area only.')],
            'postcode' => [__('Postcode'), false, 11, ['43000', '43000', '10200'], __('Five digits.')],
            'city' => [__('City'), false, 16, ['Kajang', 'Kajang', 'George Town'], ''],
            'state' => [__('State'), false, 16, ['Selangor', 'Selangor', 'Pulau Pinang'], __('Short names such as KL or Penang are fine.')],
            'sku' => ['SKU', true, 14, ['SG-240', 'KK-500', 'SG-240'], __('Must match a SKU or barcode in Products.')],
            'qty' => [__('Quantity'), false, 11, [2, 1, 3], __('Left empty means 1.')],
            'channel' => [__('Channel'), false, 14, ['WhatsApp', 'WhatsApp', 'Facebook'], __('Where the order came from.')],
            'courier' => [__('Courier'), false, 16, ['J&T Express', 'J&T Express', 'Pos Laju'], __('Left empty means the courier you choose when importing.')],
            'seller' => [__('Seller'), false, 18, ['', '', ''], __('Agent or sales staff who gets the commission.')],
            'pay' => [__('Payment'), false, 14, ['COD', 'COD', __('Paid')], __('COD, bank transfer or paid.')],
            'shipping' => [__('Shipping (RM)'), false, 14, [8, 8, 9], __('Left empty means your usual courier fee.')],
            'discount' => [__('Discount (RM)'), false, 14, [0, 0, 5], __('Discount for the whole order.')],
            'note' => [__('Note'), false, 28, [__('Wrap it as a gift'), '', ''], __('Note for the packer.')],
        ];
    }

    /** Nama lajur lain yang biasa orang guna, dalam dua bahasa. Huruf kecil tanpa simbol. */
    private const ALSO = [
        'products' => [
            'sku' => ['sku', 'kodproduk', 'productcode', 'itemcode', 'kod', 'code', 'skuid', 'kodsku'], 'name' => ['productname', 'namaproduk', 'name', 'nama', 'product', 'produk', 'item', 'title', 'barang'],
            'variant' => ['variant', 'variasi', 'variation', 'jenis', 'option', 'size', 'saiz'], 'price' => ['price', 'harga', 'sellingprice', 'hargajual', 'hargajualan', 'retailprice', 'unitprice', 'hargarm', 'pricerm'],
            'cost' => ['cost', 'kos', 'costprice', 'hargakos', 'hargabeli', 'modal', 'costrm', 'kosrm'], 'stock' => ['stock', 'stok', 'qty', 'quantity', 'kuantiti', 'stockontheshelf', 'stokdirak', 'onhand', 'baki', 'balance'],
            'low_at' => ['lowstock', 'minstock', 'stokminimum', 'reorderlevel', 'warnmewhenstockreaches', 'alert'], 'grams' => ['weightg', 'weight', 'berat', 'beratg', 'grams', 'gram', 'weightgram'],
            'barcode' => ['barcode', 'kodbar', 'ean', 'upc', 'gtin'], 'shelf' => ['shelf', 'rak', 'location', 'lokasi', 'bin'],
        ],
        'orders' => [
            'ref' => ['orderreference', 'ref', 'reference', 'rujukan', 'orderno', 'ordernumber', 'orderid', 'noorder', 'nomborpesanan', 'nomborder', 'nopesanan', 'invoiceno', 'invoice', 'order'],
            'name' => ['customername', 'name', 'nama', 'namapelanggan', 'customer', 'pelanggan', 'recipient', 'recipientname', 'receiver', 'receivername', 'penerima', 'namapenerima', 'buyer', 'buyername', 'pembeli'],
            'phone' => ['phone', 'telefon', 'phonenumber', 'nombortelefon', 'notelefon', 'notel', 'hp', 'nohp', 'mobile', 'contact', 'contactno', 'tel', 'whatsapp', 'receiverphone'],
            'email' => ['email', 'emel', 'emailaddress'], 'address' => ['address', 'alamat', 'shippingaddress', 'deliveryaddress', 'alamatpenghantaran', 'address1', 'fulladdress', 'alamatpenuh'],
            'postcode' => ['postcode', 'poskod', 'zip', 'zipcode', 'postalcode'], 'city' => ['city', 'bandar', 'town', 'daerah'], 'state' => ['state', 'negeri', 'province'],
            'sku' => ['sku', 'productcode', 'kodproduk', 'itemcode', 'productsku', 'barcode', 'code', 'kod'], 'qty' => ['quantity', 'qty', 'kuantiti', 'bilangan', 'unit', 'units', 'jumlahunit'],
            'channel' => ['channel', 'saluran', 'source', 'sumber', 'platform'], 'courier' => ['courier', 'kurier', 'shippingmethod', 'penghantaran'], 'seller' => ['seller', 'penjual', 'agent', 'ejen', 'agen', 'dropship', 'dropshipper', 'salesperson', 'jurujual', 'namaejen', 'agentname'], 'pay' => ['payment', 'bayaran', 'paymentmethod', 'carabayaran', 'pembayaran', 'paymentstatus'],
            'shipping' => ['shippingrm', 'shipping', 'shippingfee', 'postage', 'postagerm', 'caj', 'cajpos', 'pos', 'kospenghantaran', 'penghantaranrm', 'deliveryfee'], 'discount' => ['discountrm', 'discount', 'diskaun', 'diskaunrm', 'potongan'],
            'note' => ['note', 'nota', 'remark', 'remarks', 'catatan', 'notes'],
        ],
    ];

    private const STATES = ['kl' => 'Kuala Lumpur', 'wpkualalumpur' => 'Kuala Lumpur', 'wilayahpersekutuankualalumpur' => 'Kuala Lumpur', 'wilayahpersekutuan' => 'Kuala Lumpur', 'penang' => 'Pulau Pinang', 'ppinang' => 'Pulau Pinang', 'pinang' => 'Pulau Pinang', 'malacca' => 'Melaka', 'nsembilan' => 'Negeri Sembilan', 'n9' => 'Negeri Sembilan', 'ns' => 'Negeri Sembilan', 'johore' => 'Johor', 'wpputrajaya' => 'Putrajaya', 'wplabuan' => 'Labuan', 'wilayahpersekutuanputrajaya' => 'Putrajaya', 'wilayahpersekutuanlabuan' => 'Labuan', 'trengganu' => 'Terengganu', 'jhr' => 'Johor', 'sgor' => 'Selangor', 'sel' => 'Selangor'];

    private const PAID = ['cod' => ['cod', 'cashondelivery', 'bayarmasaterima', 'tunaimasaterima'], 'bank' => ['banktransfer', 'bank', 'transfer', 'pindahanbank', 'unpaid', 'belumbayar', 'pending'], 'paid' => ['paid', 'onlinepayment', 'bayaranonline', 'sudahbayar', 'dahbayar', 'telahbayar', 'online', 'fpx', 'ewallet', 'qr', 'cash', 'tunai', 'card', 'lunas']];

    /** @return array<string,string> nama pendek dan penuh => negeri */
    public static function states(): array
    {
        $all = self::STATES;
        foreach (config('orderia.states') as $s) {
            $all[self::key($s)] = $s;
        }

        return $all;
    }

    public static function key(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($s)));
    }

    /**
     * Cari baris tajuk dan padankan lajur. Ada fail yang letak nama kedai di atas jadual.
     *
     * @return array{0:array{head:array,rows:array},1:array<string,?int>}
     */
    public static function open(string $kind, array $rows): array
    {
        $best = [0, array_key_first($rows), []];
        foreach (array_slice($rows, 0, 10, true) as $n => $c) {
            $map = self::guess($kind, $c);
            if (count($map) > $best[0]) {
                $best = [count($map), $n, $map];
            }
        }
        $head = $rows[$best[1]];
        $rows = array_filter($rows, fn ($n) => $n > $best[1], ARRAY_FILTER_USE_KEY);
        // Lajur tanpa nama pun perlu boleh dipilih.
        $wide = max(count($head), ...array_map('count', $rows) ?: [0]);
        for ($i = 0; $i < $wide; $i++) {
            $head[$i] = ($head[$i] ?? '') !== '' ? Str::limit($head[$i], 60) : __('Column :n', ['n' => self::letter($i)]);
        }

        return [['head' => $head, 'rows' => $rows], $best[2]];
    }

    private static function letter(int $i): string
    {
        return $i < 26 ? chr(65 + $i) : chr(64 + intdiv($i, 26)).chr(65 + $i % 26);
    }

    private static function guess(string $kind, array $head): array
    {
        $keys = array_map(fn ($h) => self::key((string) $h), $head);
        // Templat Melayu mesti boleh dibaca oleh orang yang guna Orderia dalam Inggeris, dan sebaliknya.
        $lang = app()->getLocale();
        $names = [];
        foreach (['ms', 'en'] as $l) {
            app()->setLocale($l);
            $names[] = array_map(fn ($f) => self::key($f[0]), self::fields($kind));
        }
        app()->setLocale($lang);
        $map = [];
        foreach (self::ALSO[$kind] ?? MoveDesk::also($kind) as $f => $also) {
            foreach ([...array_column($names, $f), ...$also] as $k) {
                $i = array_search($k, $keys, true);
                if ($k !== '' && $i !== false && ! in_array($i, $map, true)) {
                    $map[$f] = $i;
                    break;
                }
            }
        }

        return $kind === 'past' ? MoveDesk::fix($map, $keys) : $map;
    }

    /** Medan wajib yang belum ada lajur. */
    public static function missing(Import $i): array
    {
        $need = ['products' => ['sku'], 'orders' => ['name', 'phone', 'sku'], 'customers' => ['name', 'phone'], 'past' => ['date', isset($i->map['price']) ? 'date' : 'total']][$i->kind];

        return array_map(fn ($f) => self::fields($i->kind)[$f][0], array_values(array_filter(array_unique($need), fn ($f) => ! isset($i->map[$f]))));
    }

    /**
     * state ialah new, change, same atau bad.
     *
     * @return array<int,array{at:array<int,int>,state:string,why:array<int,string>,title:string,sub:string,rm:int,data:array}>
     */
    public static function check(Import $i, array $sheet, User $by): array
    {
        $rows = array_map(fn ($c) => array_map(fn ($at) => $at === null ? '' : ($c[$at] ?? ''), $i->map + array_fill_keys(array_keys(self::fields($i->kind)), null)), $sheet['rows']);

        return match ($i->kind) {
            'products' => self::products($rows, $i->opts),
            'customers' => MoveDesk::customers($rows, $i->opts),
            'past' => MoveDesk::past($rows, $i->opts),
            default => self::orders($rows, $i->opts + ['id' => $i->id], $by),
        };
    }

    // ---------- produk ----------

    private static function products(array $rows, array $opts): array
    {
        $have = Product::get(['id', 'name', 'variant', 'sku', 'barcode', 'price', 'cost', 'low_at', 'grams', 'on_hand', 'reserved', 'bundle', 'active', 'photo']);
        // Lajur stok dan rak ialah untuk satu gudang.
        $w = Warehouse::pick($opts['warehouse'] ?? null)->id;
        $at = Stock::where('warehouse_id', $w)->get()->keyBy('product_id');
        $have->each(fn ($p) => $p->forceFill(['on_hand' => $at[$p->id]->on_hand ?? 0, 'reserved' => $at[$p->id]->reserved ?? 0, 'shelf' => $at[$p->id]->shelf ?? null]));
        $bySku = $have->keyBy('sku');
        // Setiap kod, SKU atau barcode, hanya boleh milik satu produk.
        $owner = [];
        foreach ($have as $p) {
            $owner[$p->sku] = $p->sku;
            $p->barcode && $owner[$p->barcode] = $p->sku;
        }
        $seen = $out = [];
        foreach ($rows as $n => $r) {
            $why = [];
            $sku = Str::upper($r['sku']);
            $p = $bySku[$sku] ?? null;
            $say = function (string $f, string $t) use (&$why) {
                $why[] = self::fields('products')[$f][0].': '.$t;
            };
            foreach ($r as $f => $v) {
                $v === '#ERROR' && $say($f, __('the cell has an Excel error'));
            }
            $long = fn (string $f, int $max) => mb_strlen($r[$f]) > $max && $say($f, __('too long, up to :n letters', ['n' => $max]));
            foreach (['sku' => 60, 'name' => 120, 'variant' => 60, 'barcode' => 60, 'shelf' => 30] as $f => $max) {
                $long($f, $max);
            }
            if ($sku === '') {
                $say('sku', __('empty'));
            } elseif (isset($seen[$sku])) {
                $say('sku', __('already in row :n', ['n' => $seen[$sku]]));
            } elseif (! $p && isset($owner[$sku])) {
                $say('sku', __('already the barcode of :s', ['s' => $owner[$sku]]));
            }
            $code = Str::upper($r['barcode']);
            if (preg_match('/^\d(\.\d+)?E\+?\d+$/', $code)) {
                $say('barcode', __('Excel shortened this number. Format the column as text'));
            } elseif ($code !== '' && isset($owner[$code]) && $owner[$code] !== $sku) {
                $say('barcode', __('already used by :s', ['s' => $owner[$code]]));
            }
            $d = [];
            foreach (['name' => $r['name'], 'variant' => $r['variant'], 'shelf' => $r['shelf'], 'barcode' => $code] as $f => $v) {
                $v !== '' && $d[$f] = $v;
            }
            foreach (['price' => 99999900, 'cost' => 99999900] as $f => $max) {
                if ($r[$f] !== '' && $r[$f] !== '#ERROR') {
                    ($m = self::money($r[$f])) === null || $m > $max ? $say($f, __('":v" is not an amount', ['v' => Str::limit($r[$f], 20)])) : $d[$f] = $m;
                }
            }
            foreach (['low_at' => 9999999, 'grams' => 30000, 'stock' => 9999999] as $f => $max) {
                if ($r[$f] !== '' && $r[$f] !== '#ERROR') {
                    ($m = self::whole($r[$f])) === null || $m > $max ? $say($f, __('":v" must be a whole number up to :n', ['v' => Str::limit($r[$f], 20), 'n' => number_format($max)])) : $d[$f] = $m;
                }
            }
            if (! $p) {
                $r['name'] === '' && $say('name', __('empty'));
                $r['price'] === '' && $say('price', __('empty'));
            }
            $stock = $d['stock'] ?? null;
            unset($d['stock']);
            if ($p?->bundle) {
                unset($d['cost']);
                $stock = null;
            }
            if ($p && empty($opts['stock'])) {
                $stock = null;
            }
            if ($p && $stock !== null && $stock < $p->reserved) {
                $say('stock', __(':n units are already promised to orders', ['n' => number_format($p->reserved)]));
            }
            $new = $p ? array_filter($d, fn ($v, $f) => (string) $p->$f !== (string) $v, ARRAY_FILTER_USE_BOTH) : $d;
            $stock = $p && $stock === $p->on_hand ? null : $stock;
            if (! $why) {
                $owner[$sku] = $sku;
                $code !== '' && $owner[$code] = $sku;
            }
            $sku !== '' && ($seen[$sku] ??= $n);
            $names = self::fields('products');
            $sub = [];
            foreach ($p ? $new : [] as $f => $v) {
                $show = fn ($x) => in_array($f, ['price', 'cost'], true) ? rm((int) $x) : ((string) $x === '' ? __('empty') : Str::limit((string) $x, 40));
                $sub[] = [$names[$f][0], $show($p->$f), $show($v)];
            }
            $p && $stock !== null && $sub[] = [$names['stock'][0], number_format($p->on_hand), number_format($stock)];
            $out[] = ['at' => [$n], 'state' => $why ? 'bad' : (! $p ? 'new' : ($new || $stock !== null ? 'change' : 'same')), 'why' => $why,
                'title' => trim(($r['name'] ?: $p?->name).' '.($r['variant'] ?: $p?->variant)) ?: __('No name'), 'sub' => $sku ?: '-', 'moves' => $sub, 'rm' => $d['price'] ?? $p?->price ?? 0,
                'stock' => $p ? null : (int) $stock, 'data' => ['id' => $p?->id, 'sku' => $sku, 'set' => $new, 'stock' => $stock]];
        }

        return $out;
    }

    // ---------- order ----------

    private static function orders(array $rows, array $opts, User $by): array
    {
        $names = array_map(fn ($f) => $f[0], self::fields('orders'));
        $groups = [];
        $last = null;
        foreach ($rows as $n => $r) {
            // Baris tanpa rujukan, nama dan telefon ialah barang tambahan untuk order di atasnya.
            $k = $r['ref'] !== '' ? 'r'.Str::lower($r['ref']) : ($last !== null && $r['name'] === '' && $r['phone'] === '' ? $last : 'n'.$n);
            $groups[$k][$n] = $r;
            $last = $k;
        }
        $goods = Product::where('active', true)->with('parts')->get();
        $steps = PriceDesk::steps($goods);
        $code = [];
        foreach ($goods as $p) {
            foreach ($p->codes() as $c) {
                $code[Str::upper($c)] = $p;
            }
        }
        $couriers = $by->team->couriers();
        $rules = $opts['courier'] === 'auto' ? AutoDesk::rules($by->team) : null;
        $ways = [];
        foreach ($couriers as $k => $c) {
            foreach ([$k, $c['name'], __($c['name']), $c['mark']] as $w) {
                $ways[self::key($w)] = $k;
            }
        }
        $chan = [];
        foreach (config('orderia.channels') as $k => $c) {
            if ($c['manual']) {
                $chan[self::key($k)] = $chan[self::key($c['name'])] = $k;
            }
        }
        $sold = Seller::open()->get()->mapWithKeys(fn ($s) => [self::key($s->name) => $s->id])->all();
        $states = self::states();

        $out = $same = [];
        foreach ($groups as $g) {
            $why = [];
            $say = function (int $n, string $f, string $t) use (&$why, $names, $g) {
                $why[] = (count($g) > 1 ? __('Row :n', ['n' => $n]).', ' : '').$names[$f].': '.$t;
            };
            $d = [];
            $at = array_key_first($g);
            foreach (['name', 'phone', 'email', 'address', 'postcode', 'city', 'state', 'channel', 'courier', 'seller', 'pay', 'shipping', 'discount', 'note', 'ref'] as $f) {
                $v = array_filter(array_column($g, $f), fn ($x) => $x !== '');
                $d[$f] = reset($v) ?: (reset($v) === '0' ? '0' : '');
            }
            foreach ($g as $n => $r) {
                foreach ($r as $f => $v) {
                    $v === '#ERROR' && $say($n, $f, __('the cell has an Excel error'));
                }
                if ($r['phone'] !== '' && self::phone($r['phone']) !== self::phone($d['phone'])) {
                    $say($n, 'phone', __('different from the other rows of this order'));
                }
            }
            $d['name'] === '' && $say($at, 'name', __('empty'));
            foreach (['name' => 100, 'email' => 190, 'address' => 300, 'city' => 60, 'note' => 400, 'ref' => 60] as $f => $max) {
                mb_strlen($d[$f]) > $max && $say($at, $f, __('too long, up to :n letters', ['n' => $max]));
            }
            $phone = self::phone($d['phone']);
            if (! preg_match('/^\d{8,15}$/', $phone)) {
                $say($at, 'phone', $d['phone'] === '' ? __('empty') : __('":v" is not a phone number', ['v' => Str::limit($d['phone'], 25)]));
            }
            if ($d['email'] !== '' && ! filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
                $say($at, 'email', __('":v" is not an email address', ['v' => Str::limit($d['email'], 40)]));
            }
            // Excel buang 0 di depan, jadi 05000 tinggal 5000.
            $post = $d['postcode'] === '' ? '' : str_pad($d['postcode'], 5, '0', STR_PAD_LEFT);
            if ($post !== '' && ! (preg_match('/^\d{5}$/', $post) && strlen($d['postcode']) > 3)) {
                $say($at, 'postcode', __('must be five digits'));
            }
            $pick = function (string $f, array $list, string|int|null $else) use ($d, $say, $at) {
                if ($d[$f] === '') {
                    return $else;
                }
                $hit = $list[self::key($d[$f])] ?? null;
                $hit === null && $say($at, $f, __('":v" is not known', ['v' => Str::limit($d[$f], 30)]));

                return $hit ?? $else;
            };
            $state = $pick('state', $states, '');
            $courier = $pick('courier', $ways, $opts['courier']);
            $seller = $pick('seller', $sold, $opts['seller'] ?? null);
            $channel = $pick('channel', $chan, $opts['channel']);
            $pays = [];
            foreach (self::PAID as $k => $w) {
                $pays += array_fill_keys([...$w, self::key(Order::payNames()[$k])], $k);
            }
            $pay = $pick('pay', $pays, $opts['pay']);
            $rm = [];
            foreach (['shipping' => $couriers[$courier]['fee'] ?? 0, 'discount' => 0] as $f => $else) {
                $m = $d[$f] === '' ? $else : self::money($d[$f]);
                $m === null || $m > 9999900 ? $say($at, $f, __('":v" is not an amount', ['v' => Str::limit($d[$f], 20)])) : null;
                $rm[$f] = (int) $m;
            }
            $qty = $what = [];
            foreach ($g as $n => $r) {
                if ($r['sku'] === '') {
                    $say($n, 'sku', __('empty'));

                    continue;
                }
                $p = $code[Str::upper($r['sku'])] ?? null;
                if (! $p) {
                    $say($n, 'sku', __('":v" is not in Products', ['v' => Str::limit($r['sku'], 40)]));

                    continue;
                }
                $q = $r['qty'] === '' ? 1 : self::whole($r['qty']);
                if (! $q || $q + ($qty[$p->id] ?? 0) > 9999) {
                    $say($n, 'qty', __('":v" must be a whole number up to :n', ['v' => Str::limit($r['qty'], 20), 'n' => '9,999']));

                    continue;
                }
                $qty[$p->id] = ($qty[$p->id] ?? 0) + $q;
                $what[$p->id] = $qty[$p->id].' x '.trim("$p->name $p->variant");
            }
            count($qty) > 100 && $say($at, 'sku', __('up to :n different products in one order', ['n' => 100]));
            $sub = PriceDesk::sub($steps, $qty);
            if ($courier === 'auto' && $d['shipping'] === '') {
                $rm['shipping'] = AutoDesk::courier($by->team, ['state' => $state ?: null, 'pay' => $pay, 'channel' => $channel] + AutoDesk::goods($by->team, $goods->only(array_keys($qty)), $qty, $steps), $rules)['fee'];
            }
            $total = $sub + $rm['shipping'] - $rm['discount'];
            if ($qty && $total < 0) {
                $say($at, 'discount', __('more than the order total'));
            }
            ksort($qty);
            $note = trim(($d['ref'] !== '' ? __('Ref').' '.$d['ref'].($d['note'] !== '' ? '. ' : '') : '').$d['note']);
            $row = ['name' => $d['name'], 'phone' => $phone, 'email' => $d['email'] ?: null, 'address' => $d['address'] ?: null, 'postcode' => $post ?: null, 'city' => $d['city'] ?: null, 'state' => $state ?: null,
                'courier' => $courier, 'seller_id' => $seller, 'channel' => $channel, 'pay' => $pay, 'shipping' => $rm['shipping'], 'discount' => $rm['discount'], 'note' => $note ?: null, 'notify' => ! empty($opts['notify'])];
            // Fail yang sama dimuat naik dua kali tak boleh jadi order berganda. Dua baris yang memang serupa dalam satu fail masih dua order.
            $hash = $d['ref'] !== '' ? 'r'.Str::lower($d['ref']) : 'c'.json_encode([Str::lower($d['name']), $phone, Str::lower($d['address']), $qty, $d['note']]);
            $same[$hash] = ($same[$hash] ?? 0) + 1;
            $row['token'] = 'x:'.sha1($hash.'|'.$same[$hash].(empty($opts['again']) ? '' : '|'.$opts['id']));
            $out[] = ['at' => array_keys($g), 'state' => $why ? 'bad' : 'new', 'why' => $why, 'title' => $d['name'] ?: __('No name'), 'sub' => nomborTelefon($phone), 'ref' => $d['ref'],
                'what' => array_values($what), 'rm' => max(0, $total), 'data' => $row + ['qty' => $qty]];
        }
        foreach (array_chunk(array_column(array_column($out, 'data'), 'token'), 500) as $tokens) {
            $had = Order::whereIn('token', $tokens)->pluck('number', 'token');
            foreach ($out as &$x) {
                if ($x['state'] === 'new' && isset($had[$x['data']['token']])) {
                    $x['state'] = 'same';
                    $x['number'] = $had[$x['data']['token']];
                }
            }
            unset($x);
        }

        return $out;
    }

    /** Pulangkan nombor telefon dalam satu bentuk. Excel buang 0 di depan, jadi 123456789 bermaksud 0123456789. */
    public static function phone(string $v): string
    {
        $n = preg_match('/[a-z]/i', $v) ? '' : preg_replace('/\D/', '', $v);

        return telefon(! str_contains($v, '+') && preg_match('/^(1\d{8,9}|[3-9]\d{7,8})$/', $n) && ! str_starts_with($n, '60') ? '0'.$n : $n);
    }

    public static function money(string $v): ?int
    {
        $v = preg_replace('/^(RM|MYR)\s*/i', '', $v);
        $v = preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $v) ? str_replace(',', '', $v) : $v;

        return preg_match('/^\d{1,9}(\.\d+)?$/', $v) ? (int) round((float) $v * 100) : null;
    }

    public static function whole(string $v): ?int
    {
        $v = preg_match('/^\d{1,3}(,\d{3})+$/', $v) ? str_replace(',', '', $v) : $v;

        return preg_match('/^\d{1,9}(\.0+)?$/', $v) ? (int) $v : null;
    }

    // ---------- simpan ----------

    /** Simpan semua baris yang elok. Baris bermasalah ditinggalkan untuk dimuat turun. */
    public static function run(Import $i, User $by): void
    {
        // Tekan dua kali atau dua orang serentak: hanya satu yang jalan. Yang terputus di tengah boleh disambung.
        $mine = Import::whereKey($i->id)->where(fn ($q) => $q->where('status', 'draft')->orWhere(fn ($w) => $w->where('status', 'running')->where('updated_at', '<', now()->subMinutes(10))))->update(['status' => 'running', 'updated_at' => now()]);
        if (! $mine) {
            return;
        }
        $n = ['added' => 0, 'changed' => 0, 'skipped' => 0];
        $why = [];
        try {
            $sheet = $i->sheet();
            $all = self::check($i, $sheet, $by);
            $move = in_array($i->kind, self::MOVES, true);
            $move && $n = MoveDesk::save($i, $all);
            foreach ($all as $x) {
                if ($x['state'] === 'bad') {
                    $why += array_fill_keys($x['at'], implode('. ', $x['why']));

                    continue;
                }
                if ($move) {
                    continue;
                }
                if ($x['state'] === 'same') {
                    $n['skipped']++;

                    continue;
                }
                try {
                    $i->kind === 'products' ? self::product($x['data'], $i, $by) : self::order($x['data'], $by);
                    $n[$x['state'] === 'new' ? 'added' : 'changed']++;
                } catch (ValidationException $e) {
                    $why += array_fill_keys($x['at'], $e->getMessage());
                } catch (UniqueConstraintViolationException) {
                    $why += array_fill_keys($x['at'], __('Someone else just saved this SKU. Try this row again.'));
                }
            }
        } catch (\Throwable $e) {
            // Apa yang dah disimpan kekal dan akan dilangkau bila dijalankan semula.
            $i->update(['status' => 'draft']);
            throw $e;
        }
        ksort($why);
        $i->update($n + ['bad' => count($why), 'status' => 'done', 'done_at' => now()]);
        $why ? $i->keep(['head' => $sheet['head'], 'rows' => array_intersect_key($sheet['rows'], $why), 'why' => $why]) : $i->drop();
    }

    private static function product(array $d, Import $i, User $by): void
    {
        DB::transaction(function () use ($d, $i, $by) {
            $w = Warehouse::pick($i->opts['warehouse'] ?? null)->id;
            $shelf = $d['set']['shelf'] ?? null;
            unset($d['set']['shelf']);
            $p = $d['id'] ? Product::findOrFail($d['id']) : Product::create(['sku' => $d['sku']] + $d['set'] + ['low_at' => 0, 'grams' => 0]);
            $d['id'] && $d['set'] && $p->update($d['set']);
            $shelf !== null && StockDesk::shelf($p, $w, $shelf);
            $d['stock'] !== null && ($d['id'] || $d['stock']) && OrderDesk::adjust($p, $d['stock'], (bool) $d['id'], $by, Str::limit(__('Excel: :f', ['f' => $i->name]), 190), $w);
        });
    }

    private static function order(array $d, User $by): void
    {
        $qty = $d['qty'];
        unset($d['qty']);
        OrderDesk::create($d, $qty, $by);
    }
}
