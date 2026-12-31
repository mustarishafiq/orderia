<?php

namespace App\Support;

use App\Models\CodPayout;
use App\Models\CommissionPayout;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Export;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\PastOrder;
use App\Models\Payment;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\Promo;
use App\Models\Purchase;
use App\Models\Review;
use App\Models\Seller;
use App\Models\Stock;
use App\Models\StockMove;
use App\Models\Supplier;
use App\Models\TillShift;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Semua data satu kedai dalam satu zip: beberapa fail Excel dan gambar.
 *
 * Dibuka juga selepas langganan tamat, sebab data tu milik kedai. Fail produk, pelanggan dan order
 * lama guna tajuk lajur yang sama dengan import, jadi ia boleh dimasukkan semula. Kata laluan staf dan
 * kunci sambungan tak dimasukkan.
 */
class ExportDesk
{
    public const DIR = 'exports';

    /** Berapa hari fail disimpan. */
    public const DAYS = 3;

    private const CHUNK = 500;

    /** @return array<string,array{0:string,1:string,2:string,3:string}> kunci => ikon, warna, nama, isi */
    public static function files(): array
    {
        return [
            'orders' => ['order', 'a', __('Orders'), __('Every order, its products, and returns.')],
            'products' => ['kotak', 'c', __('Products'), __('Prices, bundles, wholesale, promotions, stock per warehouse and stock history.')],
            'customers' => ['orang', 'b', __('Customers'), __('Contacts, addresses, notes and how much they bought.')],
            'past' => ['sejarah', 'a', __('Old orders'), __('Orders brought in from the system you used before.')],
            'purchases' => ['lori', 'c', __('Purchases'), __('Suppliers, purchase orders and stock moved between warehouses.')],
            'money' => ['duit', 'b', __('Money'), __('Online payments, COD, commission, e-Invoices and counter shifts.')],
        ];
    }

    /** @return array<string,int> */
    public static function counts(): array
    {
        return ['orders' => Order::count(), 'products' => Product::count(), 'customers' => Customer::count(), 'past' => PastOrder::count(), 'purchases' => Purchase::count(),
            'photos' => Product::whereNotNull('photo')->count() + Order::whereNotNull('proof')->count() + Review::whereNotNull('photo')->count()];
    }

    public static function start(User $by, bool $photos): ?Export
    {
        return Cache::lock("export:$by->team_id", 10)->get(function () use ($by, $photos) {
            // Kerja yang mati di tengah jalan tak akan menutup rekodnya sendiri.
            Export::where('status', 'running')->where('updated_at', '<', now()->subHour())->update(['status' => 'failed', 'error' => 'stopped', 'done_at' => now()]);

            return Export::where('status', 'running')->exists() ? null : Export::create(['user_id' => $by->id, 'photos' => $photos]);
        }) ?: null;
    }

    public static function run(Export $x): Export
    {
        if ($x->status !== 'running') {
            return $x;
        }
        set_time_limit(0);
        ignore_user_abort(true);
        ini_set('memory_limit', '768M');
        // Berjalan selepas halaman dihantar, jadi kedai dan bahasa ditetapkan sendiri.
        $tenant = app(Tenant::class);
        [$id, $by, $lang] = [$tenant->id, $tenant->by, app()->getLocale()];
        $tenant->id = $x->team_id;
        $tenant->by = null;
        app()->setLocale($x->user?->locale ?: $lang);
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIR);
        $tmp = $disk->path(self::DIR.'/.kerja-'.Str::random(12));
        try {
            mkdir($tmp, 0700) || throw new RuntimeException('folder');
            $file = Str::random(40).'.zip';
            $counts = self::make($x, $tmp, $disk->path(self::DIR.'/'.$file));
            $x->update(['status' => 'ok', 'file' => $file, 'size' => $disk->size(self::DIR.'/'.$file), 'counts' => $counts, 'done_at' => now()]);
            // Satu fail sahaja disimpan. Yang lama dah tak perlu.
            Export::where('id', '<', $x->id)->get()->each->drop();
        } catch (\Throwable $e) {
            report($e);
            isset($file) && $disk->delete(self::DIR.'/'.$file);
            $x->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 280), 'done_at' => now()]);
        } finally {
            $disk->deleteDirectory(self::DIR.'/'.basename($tmp));
            $tenant->id = $id;
            $tenant->by = $by;
            app()->setLocale($lang);
        }

        return $x;
    }

    private static function make(Export $x, string $tmp, string $to): array
    {
        $photos = $x->photos ? self::photos() : [];
        $free = @disk_free_space($tmp);
        $need = array_sum(array_map(fn ($p) => (int) @filesize($p), $photos)) + 100 * 1048576;
        $free !== false && $free < $need && throw new RuntimeException('space');

        $made = [];
        $counts = self::counts();
        $step = 0;
        foreach (self::files() as $k => [, , $name]) {
            $x->update(['step' => ++$step]);
            Sheet::write("$tmp/$k.xlsx", self::sheets($k), fn () => $x->touch(), $tmp) && $made["$k.xlsx"] = Str::slug($name).'.xlsx';
        }
        $x->update(['step' => ++$step]);

        $team = $x->team()->firstOrFail();
        for ($try = 1; ; $try++) {
            $zip = new ZipArchive;
            $zip->open("$tmp/all.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || throw new RuntimeException('zip');
            foreach ($made as $f => $name) {
                $zip->addFile("$tmp/$f", $name);
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
            foreach ($photos as $name => $path) {
                $zip->addFile($path, $name);
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
            $zip->addFromString(__('read-me').'.txt', self::about($team->name, array_values($made), $photos));
            if (@$zip->close()) {
                break;
            }
            // Gambar mungkin baru dipadam semasa zip ditulis.
            $try < 3 || throw new RuntimeException('zip');
            $photos = array_filter($photos, 'is_file');
        }
        @chmod("$tmp/all.zip", 0600);
        $z = new ZipArchive;
        $z->open("$tmp/all.zip", ZipArchive::RDONLY | ZipArchive::CHECKCONS) === true && $z->numFiles === count($made) + count($photos) + 1 || throw new RuntimeException('damaged');
        $z->close();
        rename("$tmp/all.zip", $to) || throw new RuntimeException('zip');

        return ['photos' => count($photos)] + $counts;
    }

    private static function about(string $shop, array $files, array $photos): string
    {
        return implode("\r\n", [
            $shop, __('All shop data from :app, :d', ['app' => config('app.name'), 'd' => now()->locale(app()->getLocale())->translatedFormat('j F Y, H:i')]), '',
            ...array_map(fn ($f) => "- $f", $files), ...($photos ? ['- '.__('photos').'/ , '.__('receipts').'/'] : []), '',
            __('Open the .xlsx files in Excel, Google Sheets or LibreOffice. Some files hold more than one list: see the tabs at the bottom.'),
            __('The products, customers and old orders files can be imported into :app again, up to :n rows at a time.', ['app' => config('app.name'), 'n' => number_format(Sheet::MAX_ROWS)]),
            __('Not included: passwords, connection keys, messages sent to buyers and the activity log.'),
            __('These files hold customer details. Keep them somewhere safe and delete them when you are done.'), '',
        ]);
    }

    /** @return array<string,string> nama dalam zip => fail */
    private static function photos(): array
    {
        $disk = Storage::disk('local');
        $out = [];
        $add = function (string $dir, string $name, ?string $photo) use (&$out, $disk) {
            // Hanya gambar milik kedai ni, walaupun rekodnya rosak.
            $photo && preg_match('#^(\d+)/[A-Za-z0-9]+\.webp$#', $photo, $m) && (int) $m[1] === app(Tenant::class)->id && is_file($p = $disk->path("photos/$photo")) && $out["$dir/$name"] = $p;
        };
        foreach (self::photoNames() as $id => [$name, $photo]) {
            $add(__('photos'), $name, $photo);
        }
        Order::whereNotNull('proof')->select('id', 'number', 'proof')->lazyById(self::CHUNK)->each(fn ($o) => $add(__('receipts'), "$o->number.webp", $o->proof));
        Review::whereNotNull('photo')->select('id', 'photo')->lazyById(self::CHUNK)->each(fn ($v) => $add(__('review photos'), "$v->id.webp", $v->photo));

        return $out;
    }

    /** Nama fail ikut SKU. Dua SKU yang jadi sama selepas dibersihkan diberi nombor. @return array<int,array{0:string,1:string}> */
    private static function photoNames(): array
    {
        $seen = $out = [];
        foreach (Product::whereNotNull('photo')->orderBy('id')->get(['id', 'sku', 'photo']) as $p) {
            $n = trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $p->sku), '-.') ?: (string) $p->id;
            isset($seen[Str::lower($n)]) && $n .= "-$p->id";
            $seen[Str::lower($n)] = true;
            $out[$p->id] = ["$n.webp", $p->photo];
        }

        return $out;
    }

    // ---------- isi setiap fail ----------

    /** @return array<string,array{0:list<string>,1:iterable,2:list<int>}> */
    private static function sheets(string $file): array
    {
        return match ($file) {
            'orders' => self::orders(),
            'products' => self::products(),
            'customers' => self::customers(),
            'past' => self::past(),
            'purchases' => self::purchases(),
            'money' => self::money(),
        };
    }

    /**
     * Senarai id diambil sekali dahulu, kemudian barisnya sedikit demi sedikit. Tanpa ni, pangkalan data menyusun
     * semula semua order kedai untuk setiap kumpulan. Baris yang masuk selepas mula turut ditinggalkan.
     */
    private static function each(Builder|string $q, bool $newest = false): LazyCollection
    {
        $q = is_string($q) ? $q::query() : $q;
        $ids = $q->clone()->toBase()->select('id')->pluck('id')->all();
        $newest ? rsort($ids) : sort($ids);

        return LazyCollection::make(function () use ($q, $ids) {
            foreach (array_chunk($ids, self::CHUNK) as $some) {
                $rows = $q->clone()->whereKey($some)->get()->keyBy('id');
                foreach ($some as $id) {
                    isset($rows[$id]) && yield $rows[$id];
                }
            }
        });
    }

    private static function rm(?int $sen): float|string
    {
        return $sen === null ? '' : $sen / 100;
    }

    private static function name(?Product $p): string
    {
        return trim("$p?->name $p?->variant");
    }

    /** @param array<string,int> $cols tajuk => lebar */
    private static function sheet(array $cols, iterable $rows): array
    {
        return [array_map('strval', array_keys($cols)), $rows, array_values($cols)];
    }

    private static function orders(): array
    {
        // Order yang masuk selepas ni ditinggalkan, supaya ketiga-tiga helaian sepadan.
        $max = (int) Order::max('id');
        $all = fn () => Order::where('orders.id', '<=', $max);

        return [
            __('Orders') => self::sheet([__('Order') => 10, __('Date') => 17, __('Channel') => 14, __('Shop') => 18, __('Marketplace order number') => 24, __('Status') => 14, __('Customer name') => 26, __('Phone') => 16, __('Email') => 24, __('Address') => 38, __('Postcode') => 10, __('City') => 16, __('State') => 16,
                __('Courier') => 14, __('Tracking') => 20, __('Payment') => 16, __('Paid') => 17, __('Shipped') => 17, __('Delivered') => 17, __('Products total (RM)') => 14, __('Shipping (RM)') => 13, __('Discount (RM)') => 13, __('Discount code') => 14, __('Total (RM)') => 12, __('Refunded (RM)') => 13, __('Marketplace fee (RM)') => 14, __('Courier cost (RM)') => 14,
                __('Commission (RM)') => 14, __('Seller') => 18, __('Warehouse') => 18, __('Note') => 34],
                self::each($all()->with(['warehouse', 'seller', 'shop', 'store'])->withSum(['returns as refunded' => fn ($q) => $q->whereNotNull('refunded_at')], 'refund'), true)->map(fn ($o) => [
                    $o->number, $o->created_at, $o->channelInfo()['name'], $o->shop?->name, $o->ext ?? $o->store?->name, $o->statusName(), $o->name, $o->phone, $o->email, $o->address, $o->postcode, $o->city, $o->state,
                    __($o->courierInfo()['name']), $o->tracking, $o->payName(), $o->paid_at, $o->shipped_at, $o->done_at, self::rm($o->subtotal), self::rm($o->shipping), self::rm($o->discount), $o->coupon, self::rm($o->total), self::rm((int) $o->refunded), self::rm($o->market_fee), self::rm($o->courier_cost),
                    self::rm($o->commissionNow()), $o->seller?->name, $o->warehouse?->name, $o->note,
                ])),
            __('Products in orders') => self::sheet([__('Order') => 10, __('Date') => 17, 'SKU' => 16, __('Product name') => 32, __('Variant') => 14, __('Quantity') => 11, __('Price (RM)') => 12, __('Cost (RM)') => 12, __('Total (RM)') => 12],
                self::each($all()->select('id', 'team_id', 'number', 'created_at')->with('items'), true)->flatMap(fn ($o) => $o->items->map(fn ($i) => [$o->number, $o->created_at, $i->sku, $i->name, $i->variant, $i->qty, self::rm($i->price), self::rm($i->cost), self::rm($i->price * $i->qty)]))),
            __('Returns') => self::sheet([__('Order') => 10, __('Date') => 17, __('Reason') => 20, __('Status') => 18, __('Products') => 44, __('Good units') => 11, __('Damaged units') => 13, __('Refund (RM)') => 12, __('Refunded') => 17, __('Refund reference') => 20, __('Tracking') => 20, __('Note') => 34],
                self::each(OrderReturn::where('order_id', '<=', $max)->with(['order', 'items.item']), true)->map(fn ($r) => [$r->order->number, $r->created_at, $r->reasonName(), $r->statusName(), $r->items->map(fn ($i) => "$i->qty x ".trim($i->item->name.' '.$i->item->variant))->implode(', '), (int) $r->items->sum('good'), (int) $r->items->sum('damaged'), self::rm($r->refund), $r->refunded_at, $r->refund_ref, $r->tracking, $r->note])),
        ];
    }

    private static function products(): array
    {
        $f = ImportDesk::fields('products');
        $foto = self::photoNames();
        $rak = Stock::whereNotNull('shelf')->orderBy('warehouse_id')->get()->groupBy('product_id');
        $diskaun = fn ($x) => [$x->offText(), $x->starts_on, $x->ends_on, ['live' => __('Running'), 'soon' => __('Starts soon'), 'ended' => __('Ended'), 'off' => __('Off')][$x->state()]];

        return [
            __('Products') => self::sheet(array_combine(array_column($f, 0), array_column($f, 2)) + [__('Reserved') => 12, __('Category') => 16, __('About') => 40, __('Bundle') => 10, __('Status') => 12, __('Photo') => 20],
                self::each(Product::class)->map(fn ($p) => [$p->sku, $p->name, $p->variant, self::rm($p->price), $p->bundle ? '' : self::rm($p->cost), $p->bundle ? '' : $p->on_hand, $p->low_at, $p->grams ?: '', $p->barcode, $p->bundle ? '' : $rak->get($p->id)?->first()?->shelf,
                    $p->bundle ? '' : $p->reserved, $p->category, $p->about, $p->bundle ? __('Yes') : __('No'), $p->active ? __('On sale') : __('Closed'), $foto[$p->id][0] ?? ''])),
            __('Bundles') => self::sheet([__('Bundle') => 32, __('Bundle SKU') => 16, __('Product') => 32, 'SKU' => 16, __('Quantity') => 11],
                self::each(Product::where('bundle', true)->with('parts'))->flatMap(fn ($b) => $b->parts->map(fn ($p) => [self::name($b), $b->sku, self::name($p), $p->sku, $p->pivot->qty]))),
            __('Wholesale') => self::sheet([__('Product') => 32, 'SKU' => 16, __('From quantity') => 14, __('Price (RM)') => 12],
                PriceTier::with('product')->orderBy('product_id')->orderBy('min_qty')->get()->map(fn ($t) => [self::name($t->product), $t->product->sku, $t->min_qty, self::rm($t->price)])),
            __('Promotions') => self::sheet([__('Name') => 28, __('Discount') => 12, __('Starts') => 13, __('Ends') => 13, __('Status') => 14, __('Products') => 60],
                Promo::with('products')->orderBy('id')->get()->map(fn ($p) => [$p->name, ...$diskaun($p), $p->everything ? __('All products') : $p->products->pluck('sku')->implode(', ')])),
            __('Discount codes') => self::sheet([__('Code') => 18, __('Discount') => 12, __('Starts') => 13, __('Ends') => 13, __('Status') => 14, __('Conditions') => 50, __('Used') => 10],
                Coupon::shared()->withCount(['orders as used' => fn ($q) => $q->where('status', '!=', 'cancelled')])->orderBy('id')->get()->map(fn ($c) => [$c->code, ...$diskaun($c), implode(', ', $c->says()), $c->getAttribute('used')])),
            __('Reviews') => self::sheet([__('Date') => 18, __('Product') => 32, 'SKU' => 16, __('Order') => 11, __('Name') => 20, __('Stars') => 9, __('Review') => 60, __('Reply') => 40, __('Status') => 14, __('Photo') => 14],
                self::each(Review::with(['product', 'order:id,number']), true)->map(fn ($v) => [$v->sent_at, self::name($v->product), $v->product->sku, $v->order->number, $v->who(), $v->stars, $v->text, $v->reply, $v->stage()[0], $v->photo ? "$v->id.webp" : ''])),
            __('Stock per warehouse') => self::sheet([__('Warehouse') => 20, __('Product') => 32, 'SKU' => 16, __('Stock') => 11, __('Reserved') => 12, __('Shelf') => 12],
                self::each(Stock::with(['warehouse', 'product']))->map(fn ($s) => [$s->warehouse->name, self::name($s->product), $s->product->sku, $s->on_hand, $s->reserved, $s->shelf])),
            __('Stock history') => self::sheet([__('Date') => 17, __('Product') => 32, 'SKU' => 16, __('Warehouse') => 20, __('What happened') => 22, __('Quantity') => 11, __('Balance') => 11, __('Order') => 10, __('By') => 20, __('Note') => 34],
                self::each(StockMove::with(['product', 'warehouse', 'user', 'order:id,number']), true)->map(fn ($m) => [$m->created_at, self::name($m->product), $m->product?->sku, $m->warehouse?->name, $m->kindName(), $m->qty, $m->balance, $m->order?->number, $m->user?->name, $m->note])),
        ];
    }

    private static function customers(): array
    {
        $f = ImportDesk::fields('customers');
        $real = fn ($q) => $q->whereNotIn('status', Order::VOID);

        return [__('Customers') => self::sheet(array_combine(array_column($f, 0), array_column($f, 2)) + ['TIN' => 16, __('Orders') => 10, __('Total spent (RM)') => 15, __('Last order') => 17, __('WhatsApp stopped') => 17, __('Added') => 17, __('Reward points') => 14],
            self::each(Customer::withCount(['orders as n' => $real])->withSum(['orders as spent' => $real], 'total')->withMax(['orders as last' => $real], 'created_at'))->map(function ($c) {
                $last = max((string) $c->last, (string) $c->getRawOriginal('past_at'));

                return [$c->name, $c->phone, $c->email, $c->address, $c->postcode, $c->city, $c->state, $c->note, $c->tax['tin'] ?? '', $c->n + $c->past_n, self::rm((int) $c->spent + $c->past_rm), $last === '' ? '' : Carbon::parse($last), $c->wa_stopped_at ? Carbon::parse($c->wa_stopped_at) : '', $c->created_at, $c->points];
            }))];
    }

    private static function past(): array
    {
        $f = ImportDesk::fields('past');

        // Satu baris satu barang dan tarikh sebagai teks, sama macam fail yang diterima oleh import.
        return [__('Old orders') => self::sheet(array_combine(array_column($f, 0), array_column($f, 2)),
            self::each(PastOrder::with('customer'), true)->flatMap(function ($o) {
                $c = $o->customer;
                $rows = [];
                foreach ($o->items ?: [null] as $i) {
                    $rows[] = [$o->ref, $o->placed_at->format('d/m/Y H:i'), $o->name, $o->phone, $c?->email, $o->address, '', '', '', $i['name'] ?? '', '', $i['sku'] ?? '', $i['qty'] ?? '', isset($i['price']) ? self::rm($i['price']) : '', self::rm($o->total), $o->stage()[0], $o->channelName(), $o->tracking, $o->note];
                }

                return $rows;
            }))];
    }

    private static function purchases(): array
    {
        return [
            __('Purchases') => self::sheet([__('Number') => 12, __('Date') => 17, __('Supplier') => 26, __('Status') => 16, __('Warehouse') => 20, __('Expected') => 13, __('Products total (RM)') => 14, __('Shipping (RM)') => 13, __('Total (RM)') => 12, __('Paid (RM)') => 12, __('Paid') => 17, __('Payment reference') => 20, __('Note') => 34],
                self::each(Purchase::with(['supplier', 'warehouse']), true)->map(fn ($p) => [$p->code(), $p->created_at, $p->supplier?->name, $p->stage()[0], $p->warehouse?->name, $p->expect_on, self::rm($p->subtotal), self::rm($p->shipping), self::rm($p->total), self::rm($p->paid), $p->paid_at, $p->paid_ref, $p->note])),
            __('Products in purchases') => self::sheet([__('Number') => 12, __('Product') => 32, 'SKU' => 16, __('Quantity') => 11, __('Cost (RM)') => 12, __('Arrived') => 11, __('Damaged units') => 13],
                self::each(Purchase::with('items.product'), true)->flatMap(fn ($p) => $p->items->map(fn ($i) => [$p->code(), self::name($i->product), $i->product?->sku, $i->qty, self::rm($i->cost), $i->got, $i->damaged]))),
            __('Suppliers') => self::sheet([__('Name') => 26, __('Contact person') => 22, __('Phone') => 16, __('Email') => 24, __('Address') => 38, __('Days to arrive') => 14, __('Note') => 34],
                Supplier::orderBy('name')->get()->map(fn ($s) => [$s->name, $s->contact, $s->phone, $s->email, $s->address, $s->lead_days, $s->note])),
            __('Stock transfers') => self::sheet([__('Number') => 12, __('Date') => 17, __('From') => 20, __('To') => 20, __('Status') => 14, __('Product') => 32, 'SKU' => 16, __('Sent') => 10, __('Arrived') => 11],
                self::each(Transfer::with(['from', 'to', 'items.product']), true)->flatMap(fn ($t) => $t->items->map(fn ($i) => [$t->code(), $t->created_at, $t->from?->name, $t->to?->name, $t->stage()[0], self::name($i->product), $i->product?->sku, $i->qty, $i->got]))),
        ];
    }

    private static function money(): array
    {
        return [
            __('Online payments') => self::sheet([__('Order') => 10, __('Reference') => 28, __('Amount (RM)') => 13, __('Method') => 18, __('Status') => 16, __('Paid') => 17, __('Problem') => 34, __('Test') => 9],
                self::each(Payment::with('order:id,number'), true)->map(fn ($p) => [$p->order?->number, $p->ref, self::rm($p->amount), $p->method ? $p->methodName() : '', ['open' => __('Waiting for the buyer'), 'closing' => __('Closed'), 'closed' => __('Closed'), 'paid' => __('Paid')][$p->status] ?? $p->status, $p->paid_at, $p->trouble()[0], $p->test ? __('Yes') : __('No')])),
            __('COD money') => self::sheet([__('Received on') => 13, __('Courier') => 16, __('Orders') => 10, __('Expected (RM)') => 14, __('Received (RM)') => 14, __('Difference (RM)') => 14, __('Reference') => 24],
                self::each(CodPayout::class, true)->map(fn ($c) => [$c->received_on, __($c->courierInfo()['name'] ?? $c->courier), $c->orders, self::rm($c->expected), self::rm($c->received), self::rm($c->received - $c->expected), $c->ref])),
            __('Commission') => self::sheet([__('Number') => 12, __('Paid on') => 13, __('Seller') => 24, __('Orders') => 10, __('Commission (RM)') => 14, __('Extra (RM)') => 12, __('What the extra is') => 26, __('Total (RM)') => 12, __('Reference') => 24],
                self::each(CommissionPayout::with('seller'), true)->map(fn ($c) => [$c->code(), Carbon::parse($c->paid_on), $c->seller?->name, $c->orders, self::rm($c->amount), self::rm($c->extra), $c->extra_note, self::rm($c->total()), $c->ref])),
            __('Sellers') => self::sheet([__('Name') => 24, __('Kind') => 16, __('Phone') => 16, __('Bank') => 18, __('Account number') => 20, __('Status') => 12],
                Seller::with('user')->orderBy('name')->get()->map(fn ($s) => [$s->name, $s->kindName(), $s->phone, $s->bank, $s->account, $s->active ? __('Open') : __('Closed')])),
            __('e-Invoice') => self::sheet([__('Number') => 18, __('Date') => 17, __('Kind') => 20, __('Status') => 22, __('Order') => 10, __('Buyer') => 26, 'TIN' => 16, __('Total (RM)') => 12, __('Validated') => 17, 'UUID' => 30, __('Reason') => 40],
                self::each(Invoice::with('order:id,number'), true)->map(fn ($i) => [$i->number, $i->issued_at ?? $i->created_at, $i->kindName(), $i->statusName(), $i->order?->number, $i->buyer('name'), $i->buyer('tin'), self::rm($i->total), $i->validated_at, $i->uuid, $i->reason ?: $i->why()])),
            __('Counter shifts') => self::sheet([__('Opened') => 17, __('Closed') => 17, __('Warehouse') => 20, __('Shift opened by') => 20, __('Closed by') => 20, __('Opening cash (RM)') => 15, __('Expected (RM)') => 14, __('Counted (RM)') => 14, __('Difference (RM)') => 14, __('Note') => 34],
                self::each(TillShift::with(['warehouse', 'user', 'closer']), true)->map(fn ($s) => [$s->created_at, $s->closed_at, $s->warehouse?->name, $s->user?->name, $s->closer?->name, self::rm($s->opening), self::rm($s->expected), self::rm($s->counted), $s->live ? '' : self::rm($s->gap()), $s->note])),
            __('Cash in and out') => self::sheet([__('Date') => 17, __('Shift opened') => 17, __('What happened') => 20, __('Amount (RM)') => 13, __('By') => 20, __('Note') => 34],
                self::each(TillShift::with('moves.user'), true)->flatMap(fn ($s) => $s->moves->map(fn ($m) => [$m->created_at, $s->created_at, $m->kindName(), self::rm($m->signed()), $m->user?->name, $m->note]))),
        ];
    }

    /** Admin kedai tak dapat membetulkan server, jadi beritahu apa yang dia boleh buat. */
    public static function why(?string $e): string
    {
        return ['space' => __('The server does not have enough space right now. Try again later.'), 'stopped' => __('It stopped halfway. The server may have restarted.')][$e] ?? __('Something went wrong. Try again, and contact :app support if it keeps happening.', ['app' => config('app.name')]);
    }

    /** Buang fail yang dah luput dan sisa kerja yang terputus, untuk semua kedai. */
    public static function tidy(): void
    {
        Export::withoutGlobalScopes()->where('status', '!=', 'running')->where('done_at', '<', now()->subDays(self::DAYS))->get()->each->drop();
        $disk = Storage::disk('local');
        $has = Export::withoutGlobalScopes()->whereNotNull('file')->pluck('file')->flip();
        foreach ($disk->files(self::DIR) as $f) {
            isset($has[basename($f)]) || $disk->lastModified($f) > now()->subDay()->timestamp || $disk->delete($f);
        }
        foreach ($disk->directories(self::DIR) as $d) {
            filemtime($disk->path($d)) < now()->subDay()->timestamp && $disk->deleteDirectory($d);
        }
    }
}
