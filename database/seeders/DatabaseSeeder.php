<?php

namespace Database\Seeders;

use App\Models\Basket;
use App\Models\BillingLink;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\ChatReply;
use App\Models\Coupon;
use App\Models\CourierLink;
use App\Models\CourierRule;
use App\Models\Customer;
use App\Models\GatewayLink;
use App\Models\InvoiceLink;
use App\Models\MarketShop;
use App\Models\Message;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Platform;
use App\Models\PriceTier;
use App\Models\Product;
use App\Models\Promo;
use App\Models\Purchase;
use App\Models\Review;
use App\Models\Seller;
use App\Models\Shopfront;
use App\Models\StoreOrder;
use App\Models\SubBill;
use App\Models\Supplier;
use App\Models\Team;
use App\Models\TillShift;
use App\Models\User;
use App\Models\Wait;
use App\Models\Warehouse;
use App\Models\WhatsAppLink;
use App\Support\AutoDesk;
use App\Support\BillDesk;
use App\Support\BuyerDesk;
use App\Support\ChatDesk;
use App\Support\ChatShare;
use App\Support\CodDesk;
use App\Support\Commission;
use App\Support\Hours;
use App\Support\InvoiceAsk;
use App\Support\InvoiceDesk;
use App\Support\Market\ShopifyDemo;
use App\Support\MarketDesk;
use App\Support\Message\BuyerText;
use App\Support\Message\WhatsApp;
use App\Support\OrderDesk;
use App\Support\Pay\Fact;
use App\Support\PayDesk;
use App\Support\Photos;
use App\Support\PickDesk;
use App\Support\PointDesk;
use App\Support\PurchaseDesk;
use App\Support\ReturnDesk;
use App\Support\ReviewDesk;
use App\Support\ShipDesk;
use App\Support\ShopDesk;
use App\Support\StockDesk;
use App\Support\Tenant;
use App\Support\TillDesk;
use App\Support\Trail;
use App\Support\WaDemo;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Data contoh, sama gaya dengan mockup. Semua nama dan nombor direka. Jangan jalankan di server sebenar. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Demo data cannot be added in production.');

            return;
        }
        mt_srand(7);
        $team = Team::create(['name' => 'Kedai Rasa Kampung', 'phone' => '60100000000', 'address' => '1, Jalan Contoh 1, 43000 Kajang, Selangor']);
        app(Tenant::class)->id = $team->id;
        $img = function (string $f) use ($team) {
            $p = "{$team->id}/demo".str_replace('-', '', $f).'.webp';
            Storage::disk('local')->put("photos/$p", file_get_contents(database_path("demo/$f.webp")));

            return $p;
        };
        $u = [];
        foreach ([['nadia', 'Nadia Rahman', 'admin'], ['aisyah', 'Aisyah Karim', 'sales'], ['hakim', 'Hakim Yusof', 'store'], ['rosli', 'Rosli Ahmad', 'store']] as [$k, $n, $role]) {
            $u[$k] = User::create(['team_id' => $team->id, 'name' => $n, 'role' => $role, 'email' => "$k@example.test", 'password' => 'password', 'photo' => $img("m-$k")]);
        }
        $end = now();
        Carbon::setTestNow($end->copy()->subDays(21)->setTime(7, 30));
        // Dua gudang: yang di Johor simpan sebahagian barang sahaja.
        $kajang = Warehouse::main();
        $kajang->update(['name' => 'Gudang Kajang', 'contact' => 'Hakim', 'phone' => '60100000000', 'address' => '1, Jalan Contoh 1', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor']);
        $johor = StockDesk::add(['name' => 'Gudang Johor', 'contact' => 'Rosli', 'phone' => '60100000009', 'address' => '8, Jalan Contoh 20', 'postcode' => '81100', 'city' => 'Johor Bahru', 'state' => 'Johor']);
        $p = [];
        foreach ([['Sambal Garing Bilis', '240 g', 'SG-240', 1890, 950, 'sambal', 1500, 60], ['Serunding Daging', '200 g', 'SD-200', 2450, 1400, 'serunding', 1100, 50], ['Kerepek Pisang', '300 g', 'KP-300', 1200, 520, 'kerepek', 1500, 60],
            ['Biskut Bangkit Kelapa', 'Balang', 'BB-500', 2200, 1100, 'bangkit', 900, 40], ['Tart Nanas', '40 biji', 'TN-040', 3200, 1650, 'tart', 900, 40], ['Rendang Pes', '180 g', 'RP-180', 1500, 640, 'rendang', 1000, 50],
            ['Kotak Hadiah', 'Besar', 'KH-001', 900, 350, 'kotak', 260, 40]] as [$n, $v, $sku, $rm, $kos, $f, $ada, $min]) {
            $p[] = $x = Product::create(['name' => $n, 'variant' => $v, 'sku' => $sku, 'price' => $rm, 'cost' => $kos, 'low_at' => $min, 'grams' => (int) $v >= 100 ? (int) $v + 60 : 700, 'photo' => $img($f),
                'barcode' => ['9550000010109', '9550000010208', '9550000010307', '9550000010406', '9550000010505', '9550000010604', '9550000010703'][count($p)]]);
            StockDesk::shelf($x, $kajang->id, ['A-01', 'A-02', 'A-10', 'B-01', 'B-02', 'C-04', 'Atas almari'][count($p) - 1]);
            OrderDesk::adjust($x, $ada, false, $u['hakim'], 'Stok awal');
            if ($n !== 'Kotak Hadiah') {
                StockDesk::shelf($x, $johor->id, 'R'.count($p));
                OrderDesk::adjust($x, intdiv($ada, 4), false, $u['rosli'], 'Stok awal', $johor->id);
            }
        }
        // Bundle: tiada stok sendiri, ikut barang yang paling sikit.
        foreach ([['Set Hadiah Kampung', 'Isi 5', 'SH-005', 9900, '9550000020108', 'kotak', [0 => 1, 1 => 1, 2 => 1, 3 => 1, 4 => 1, 6 => 1]], ['Combo Sambal', '3 balang', 'CB-003', 4900, null, 'sambal', [0 => 3]]] as [$n, $v, $sku, $rm, $kod, $f, $isi]) {
            $p[] = $x = Product::create(['name' => $n, 'variant' => $v, 'sku' => $sku, 'price' => $rm, 'bundle' => true, 'low_at' => 15, 'barcode' => $kod, 'photo' => $img($f)]);
            $x->parts()->sync(collect($isi)->mapWithKeys(fn ($q, $i) => [$p[$i]->id => ['qty' => $q]])->all());
        }
        $names = ['Siti Hajar', 'Amir Hamzah', 'Tan Mei Yee', 'Kavitha Raman', 'Nurul Izzah', 'Farid Zainal', 'Lim Wei Jie', 'Zulaikha Omar', 'Harith Danial', 'Chong Kah Mun', 'Suresh Kumar', 'Puteri Balqis', 'Azman Idris', 'Rohana Salleh', 'Ng Siew Ling', 'Irfan Hakimi', 'Marlia Yusuf', 'Daniel Raj', 'Salmah Bakar', 'Yap Chee Keong', 'Hidayah Latif', 'Iskandar Musa', 'Anita Devi', 'Rashid Noor', 'Wong Pui San', 'Khairul Anuar', 'Fatin Najwa', 'Joseph Anak Ujang', 'Maisarah Halim', 'Teoh Boon Hock'];
        $place = [['43000', 'Kajang', 'Selangor'], ['80100', 'Johor Bahru', 'Johor'], ['11900', 'Bayan Lepas', 'Pulau Pinang'], ['31400', 'Ipoh', 'Perak'], ['15200', 'Kota Bharu', 'Kelantan'], ['20000', 'Kuala Terengganu', 'Terengganu'], ['88300', 'Kota Kinabalu', 'Sabah'], ['93050', 'Kuching', 'Sarawak'], ['75450', 'Ayer Keroh', 'Melaka'], ['50480', 'Mont Kiara', 'Kuala Lumpur']];
        $pick = fn (array $w) => (function () use ($w) {
            $r = mt_rand(1, array_sum($w));
            foreach ($w as $k => $n) {
                if (($r -= $n) <= 0) {
                    return $k;
                }
            }
        })();
        $hours = [8 => 3, 9 => 6, 10 => 8, 11 => 9, 12 => 7, 13 => 6, 14 => 7, 15 => 6, 16 => 7, 17 => 6, 18 => 4, 19 => 5, 20 => 8, 21 => 9, 22 => 5];
        // Ejen dan staf jualan. Order diberi ikut giliran supaya data lain tak berubah.
        Commission::saveUsual($team, ['com_kind' => 'percent', 'com_value' => 800]);
        $jual = [Seller::create(['user_id' => $u['aisyah']->id, 'name' => 'Aisyah Karim', 'com_kind' => 'percent', 'com_value' => 300])];
        foreach ([['Nurain Salleh', '60170000001', 'Bank Contoh', '164000001234'], ['Faiz Hakimi', '60170000002', 'Bank Contoh', '7600001122'], ['Priya Nair', '60170000003', null, null], ['Kak Yah Frozen Food', '60170000004', 'Bank Contoh', '8001234567']] as [$n, $f, $b, $a]) {
            $jual[] = Seller::create(['name' => $n, 'phone' => $f, 'bank' => $b, 'account' => $a] + ($n === 'Faiz Hakimi' ? ['com_kind' => 'percent', 'com_value' => 1000] : []));
        }
        // Nurain ada login ejen, supaya halaman ejen boleh dicuba.
        $jual[1]->update(['user_id' => User::create(['team_id' => $team->id, 'name' => 'Nurain Salleh', 'role' => 'agent', 'email' => 'nurain@example.test', 'password' => 'password'])->id]);
        $p[7]->update(['com_kind' => 'unit', 'com_value' => 600]);
        $giliran = 0;
        for ($d = 20; $d >= 0; $d--) {
            $times = [];
            for ($n = 0; $n < ($d === 0 ? 62 : 38 + mt_rand(0, 14)); $n++) {
                $t = $end->copy()->subDays($d)->setTime($pick($hours), mt_rand(0, 59), mt_rand(0, 59));
                $times[] = $t->gt($end) ? $end->copy()->subMinutes(mt_rand(2, max(3, min(400, $end->hour * 60)))) : $t;
            }
            sort($times);
            foreach ($times as $t) {
                Carbon::setTestNow($t);
                $c = mt_rand(0, count($names) - 1);
                [$pc, $city, $state] = $place[$c % 10];
                $qty = [];
                for ($k = mt_rand(1, 2); $k; $k--) {
                    $qty[$p[$pick([28, 18, 20, 11, 11, 12, 0, 5, 6])]->id] = mt_rand(1, 3);
                }
                $old = $d > 1;
                $bad = ! $old && mt_rand(1, 14) === 1;
                $pay = $pick($old ? ['cod' => 45, 'paid' => 55] : ['cod' => 42, 'bank' => 7, 'paid' => 51]);
                $co = $pick(['jt' => 42, 'poslaju' => 24, 'ninja' => 16, 'spx' => 14, 'self' => 4]);
                OrderDesk::create(['channel' => $pick(['whatsapp' => 44, 'facebook' => 20, 'instagram' => 14, 'website' => 16, 'walkin' => 6]), 'token' => null, 'pay' => $pay,
                    'name' => $names[$c], 'phone' => '6011000'.sprintf('%05d', 1000 + $c), 'address' => $bad ? null : ($c + 3).', Jalan Contoh '.($c % 7 + 1), 'postcode' => $bad ? null : $pc, 'city' => $bad ? null : $city, 'state' => $bad ? null : $state,
                    'seller_id' => [$jual[0], $jual[1], null, $jual[2], $jual[0], $jual[1], null, $jual[3], null, $jual[4]][$giliran++ % 10]?->id,
                    'courier' => $co, 'shipping' => config("orderia.couriers.$co.fee"), 'discount' => mt_rand(1, 9) === 1 ? 500 : 0, 'note' => mt_rand(1, 16) === 1 ? 'Tolong balut elok-elok, hadiah.' : null], $qty, $u['aisyah']);
            }
            // Petang: pack dan serah. Hari ini sebahagian sahaja siap.
            Carbon::setTestNow($d ? $end->copy()->subDays($d)->setTime(23, 10) : $end);
            $ready = fn ($s) => Order::where('status', $s)->whereNull('hold')->orderBy('id')->pluck('id');
            $by = $u['hakim'];
            if ($d) {
                OrderDesk::advance($ready('new'), 'new', $by);
                OrderDesk::advance($ready('processing'), 'processing', $by);
                foreach ($ready('ready') as $id) {
                    Order::whereKey($id)->update(['tracking' => 'DEMO'.sprintf('%08d', $id * 7919 % 99999999)]);
                }
                OrderDesk::advance($ready('ready'), 'ready', $by);
                OrderDesk::advance(Order::where('status', 'shipped')->where('shipped_at', '<', now()->subDays(2))->pluck('id'), 'shipped', $by);
            } else {
                OrderDesk::advance($ready('new')->take(24), 'new', $by);
                OrderDesk::advance($ready('processing')->take(13), 'processing', $by);
            }
        }
        CodDesk::owed('due')->where('courier', 'self')->get()->each(fn ($o) => OrderDesk::confirmPaid($o, $u['aisyah']));
        // Courier bayar COD berkumpulan. Ninja Van sengaja lambat.
        foreach (['jt' => [[6, 4], [5, 1]], 'poslaju' => [[5, 2]], 'spx' => [[4, 1]], 'ninja' => [[12, 9]]] as $co => $rounds) {
            foreach ($rounds as $i => [$until, $ago]) {
                Carbon::setTestNow($end->copy()->subDays($ago)->setTime(11, 20 + $i));
                $q = CodDesk::owed('due')->where('courier', $co)->where('created_at', '<', $end->copy()->subDays($until - 1)->startOfDay());
                if ($sum = (int) $q->sum('total')) {
                    CodDesk::pay($co, $q->pluck('id')->all(), ['token' => null, 'expected' => $sum, 'received' => (int) round($sum * .98), 'received_on' => today(), 'ref' => 'DEMO-'.strtoupper($co).($i + 1)], $u['aisyah']);
                }
            }
        }
        Carbon::setTestNow($end);
        CodDesk::owed('due')->where('courier', 'ninja')->orderBy('id')->limit(9)->update(['done_at' => $end->copy()->subDays(9)]);
        // Bayaran komisen seminggu lepas. Pulangan di bawah buat sebahagiannya perlu ditolak balik.
        foreach ([[1, 0, null], [2, 5000, 'Bonus capai sasaran'], [0, 0, null]] as [$i, $extra, $why]) {
            Carbon::setTestNow($end->copy()->subDays(5)->setTime(16, 10 + $i));
            $to = $end->copy()->subDays(6)->startOfDay();
            if ($sum = Commission::pick($jual[$i], $to)->get()->sum(fn ($o) => $o->commissionDue())) {
                Commission::pay($jual[$i], $to, ['token' => null, 'expected' => $sum, 'extra' => $extra, 'extra_note' => $why, 'paid_on' => today(), 'ref' => 'DEMO-K'.($i + 1)], $u['nadia']);
            }
        }
        Carbon::setTestNow($end);
        // Pulangan contoh, sengaja di hujung supaya data lain tak berubah.
        $why = ['damaged', 'wrong', 'changed', 'damaged', 'other'];
        $some = Order::with('items')->where('status', 'done')->whereNotNull('paid_at')->latest('id')->limit(50)->get()->nth(4)
            ->concat(Order::with('items')->where('status', 'shipped')->oldest('id')->limit(40)->get()->nth(6));
        foreach ($some->values() as $i => $o) {
            Carbon::setTestNow($end->copy()->subHours(50 - $i * 2));
            $fail = $o->status === 'shipped';
            $qty = $fail ? $o->items->pluck('qty', 'id')->all() : [$o->items[0]->id => 1];
            $r = ReturnDesk::open($o, ['token' => null, 'reason' => $fail ? 'undelivered' : $why[$i % 5], 'parcel' => $fail || $i % 6 !== 5], $qty, $u['aisyah']);
            if ($r->parcel && $i % 3 !== 1) {
                Carbon::setTestNow(now()->addHours(3));
                ReturnDesk::receive($r, $r->items->mapWithKeys(fn ($x) => [$x->id => $r->reason === 'damaged' ? ['good' => 0, 'damaged' => $x->qty] : ['good' => $x->qty, 'damaged' => 0]])->all(), $u['hakim']);
            }
            if ($r->refresh()->status === 'refund' && $i % 2 === 0) {
                ReturnDesk::refund($r, $r->refund, "DEMO-R$i", $u['aisyah']);
            }
        }
        Carbon::setTestNow($end);
        // Mod cuba courier: sebahagian order hari ini dah ditempah.
        $team->update(['settings' => ['pickup' => ['grams' => 300, 'length' => 25, 'width' => 18, 'height' => 10]] + ($team->settings ?? [])]);
        CourierLink::create(['user_id' => $u['nadia']->id, 'access_token' => 'demo', 'demo' => true]);
        $some = ShipDesk::ready(Order::whereIn('status', ['processing', 'ready'])->pluck('id'))->orderBy('id')->limit(16)->get()->load('items.product');
        $team->refresh();
        $quotes = ShipDesk::quotes($some, $team);
        $pick = $some->mapWithKeys(fn ($o) => [$o->id => (collect($quotes[$o->id])->firstWhere('courier', $o->courier) ?? $quotes[$o->id][0])['id']])->all();
        ShipDesk::book($pick, today()->addDay(), 10_000_000, 'demo', $u['hakim']->refresh());
        // Mesej contoh kepada pembeli hari ini. Ditanda siap terus, jadi tiada apa yang dihantar.
        WhatsAppLink::create(['user_id' => $u['nadia']->id, 'phone_id' => '0', 'account_id' => '0', 'token' => 'demo', 'secret' => 'demo', 'name' => $team->name, 'hook' => Str::lower(Str::random(32)), 'verify' => Str::random(32), 'demo' => true]);
        $team->update(['settings' => ['messages' => ['lang' => 'ms', 'reply' => null, 'on' => ['received' => ['wa' => true, 'mail' => true], 'paid' => ['wa' => true], 'shipped' => ['wa' => true, 'mail' => true], 'pickup' => ['wa' => true], 'taxready' => ['wa' => true, 'mail' => true], 'taxfix' => ['wa' => true, 'mail' => true]]]] + $team->settings]);
        Hours::save($team->refresh(), ['on' => true, 'days' => array_fill(1, 5, ['09:00', '18:00']) + [6 => ['09:00', '13:00'], 7 => null], 'away' => ['wa' => true, 'market' => true, 'text' => null],
            'off' => [['from' => today()->addDays(12)->toDateString(), 'to' => today()->addDays(12)->toDateString(), 'name' => 'Kira stok tahunan'], ['from' => today()->addDays(40)->toDateString(), 'to' => today()->addDays(43)->toDateString(), 'name' => 'Cuti keluarga']]]);
        foreach (Order::whereDate('created_at', $end)->orderByDesc('id')->limit(18)->get()->reverse()->values() as $i => $o) {
            Carbon::setTestNow($o->created_at);
            $i % 3 === 0 && $o->update(['email' => Str::slug($o->name, '.').'@example.test']);
            BuyerDesk::tell([$o->id], 'received');
        }
        Message::query()->update(['status' => 'delivered', 'demo' => false, 'attempts' => 1]);
        Message::whereRaw('id % 3 = 0')->where('channel', 'wa')->update(['status' => 'read']);
        Message::where('channel', 'mail')->update(['status' => 'sent']);
        Message::where('channel', 'wa')->latest('id')->skip(2)->first()?->update(['status' => 'failed', 'error' => WhatsApp::why(131026)]);
        Carbon::setTestNow($end);
        // Kedai contoh. Beberapa iklan sengaja belum ada produk.
        foreach (['lazada', 'tiktok', 'shopee'] as $m) {
            $s = MarketShop::create(['user_id' => $u['nadia']->id, 'market' => $m, 'ext' => "demo-$team->id", 'claim' => "$m:demo-$team->id", 'name' => $team->name, 'access_token' => 'demo', 'demo' => true, 'since' => now()]);
            MarketDesk::sync($s, true);
            OrderDesk::advance(Order::where('market_shop_id', $s->id)->toArrange()->orderBy('id')->limit($m === 'shopee' ? 5 : 3)->pluck('id'), 'new', $u['hakim']);
        }
        foreach (ChatDesk::shops()->get() as $k) {
            ChatDesk::pull($k, true);
        }
        WaDemo::run(WhatsAppLink::first());
        foreach ([['Bila pos', 'Hai {nama}! Order {order} akan keluar hari ini sebelum pukul 5 petang.'], ['Nombor tracking', 'Hai {nama}, nombor tracking order {order} ialah {tracking}.'], ['Barang rosak', 'Maaf atas masalah ni. Boleh hantar gambar barang dan kotaknya? Kami akan gantikan.']] as [$a, $b]) {
            ChatReply::create(['title' => $a, 'text' => $b]);
        }
        // Chat dibahagi dua. Satu diserah dengan nota, dan yang paling lama menunggu belum ada pengurus.
        foreach (Chat::waiting()->orderBy('waiting_at')->skip(1)->limit(8)->get() as $i => $c) {
            ChatShare::give($c, $u[$i % 2 ? 'nadia' : 'aisyah'], null);
            $c->update(['given_at' => null]);
        }
        $c = Chat::where('name', 'Farid')->first();
        ChatMessage::create(['chat_id' => $c->id, 'user_id' => $u['aisyah']->id, 'from' => 'note', 'kind' => 'text', 'text' => 'Dah janji ganti satu balang. Tunggu dia sahkan alamat dulu.', 'sent_at' => $c->last_at->copy()->addMinutes(3)]);
        ChatShare::give($c, $u['nadia'], $u['aisyah']);
        $this->talked($u);
        // Kedai Shopify. Satu order ditukar pembeli selepas labelnya dicetak.
        $sf = MarketShop::create(['user_id' => $u['nadia']->id, 'market' => 'shopify', 'ext' => "demo-$team->id", 'claim' => "shopify:demo-$team->id", 'name' => $team->name, 'access_token' => 'demo', 'demo' => true, 'since' => now()] + ShopifyDemo::PLACE);
        MarketDesk::sync($sf, true);
        $kini = Order::where('market_shop_id', $sf->id)->where('status', 'new')->whereNull('hold')->orderBy('id')->limit(2)->pluck('id');
        OrderDesk::advance($kini, 'new', $u['hakim']);
        Order::whereKey($kini->last())->update(['printed_at' => now()]);
        StoreOrder::where('order_id', $kini->last())->update(['problem' => 'changed']);
        // Sebar order marketplace supaya graf seminggu nampak hidup.
        foreach (Order::whereNotNull('market_shop_id')->orderBy('id')->get() as $i => $o) {
            $o->update(['created_at' => $end->copy()->subDays([0, 1, 0, 3, 2, 5, 1, 4, 0, 6][$i % 10])]);
        }
        if ($o = Order::where('market_shop_id', $s->id)->where('status', 'new')->whereNull('hold')->first()) {
            OrderDesk::refresh($o, ['ext_status' => 'IN_CANCEL']);
            OrderDesk::log($o->id, null, 'asked', 'Tersalah pilih variasi');
        }
        Carbon::setTestNow();
        // Belian: satu dah siap, satu sampai sebahagian, satu lewat, satu draf.
        $sup = [];
        foreach ([['Dapur Mak Teh Enterprise', 'Mak Teh', '60190000001', 5], ['Kilang Kuih Seri Murni', 'Encik Zaki', '60190000002', 7], ['Pembungkusan Cahaya', 'Cik Lina', '60190000003', 4]] as [$n, $c, $f, $hari]) {
            $sup[] = Supplier::create(['name' => $n, 'contact' => $c, 'phone' => $f, 'lead_days' => $hari]);
        }
        foreach ([0, 1, 2, 5] as $i) {
            $p[$i]->update(['supplier_id' => $sup[0]->id]);
        }
        $p[6]->update(['supplier_id' => $sup[2]->id]);
        $p[3]->update(['supplier_id' => $sup[1]->id]);
        $p[4]->update(['supplier_id' => $sup[1]->id]);
        // Rak dikira semula dan rupanya nak habis, supaya cadangan beli ada isi.
        foreach ([0 => 150, 1 => 95, 2 => 120, 6 => 55] as $i => $n) {
            OrderDesk::adjust($p[$i], $n, true, $u['hakim'], 'Kira stok');
            $i < 6 && OrderDesk::adjust($p[$i], $p[$i]->stocks()->where('warehouse_id', $johor->id)->value('reserved') + 6 + $i * 3, true, $u['rosli'], 'Kira stok', $johor->id);
        }
        $beli = function (int $s, int $ago, array $l, int $ship, bool $go = true) use ($sup, $p, $u, $end) {
            Carbon::setTestNow($end->copy()->subDays($ago)->setTime(10, 15));
            $x = PurchaseDesk::save(null, ['supplier_id' => $sup[$s]->id, 'shipping' => $ship], collect($l)->mapWithKeys(fn ($q, $i) => [$p[$i]->id => ['qty' => $q, 'cost' => $p[$i]->cost]])->all(), $u['nadia']);
            $go && PurchaseDesk::order($x);

            return $x->fresh();
        };
        $terima = function (Purchase $x, int $ago, array $n, string $do) use ($p, $u, $end) {
            Carbon::setTestNow($end->copy()->subDays($ago)->setTime(15, 40));
            $ada = $x->items()->pluck('id', 'product_id');
            PurchaseDesk::receive($x, collect($n)->mapWithKeys(fn ($q, $i) => [$ada[$p[$i]->id] => ['good' => $q[0], 'damaged' => $q[1]]])->all(), $do, $do, $u['hakim']);
        };
        $a = $beli(2, 12, [6 => 40], 1500);
        $terima($a, 8, [6 => [40, 0]], 'DO 20418');
        PurchaseDesk::pay($a, $a->total, 'MBB 88210');
        $a = $beli(1, 9, [3 => 150, 4 => 120], 4500);
        $terima($a, 1, [3 => [100, 4], 4 => [120, 0]], 'DO 7731');
        $beli(0, 7, [0 => 60, 5 => 200], 3500);
        $beli(2, 0, [6 => 60], 0, false);
        Carbon::setTestNow($end);

        // Pemindahan: satu dah sampai tapi kurang dua unit, satu masih di jalan.
        Carbon::setTestNow($end->copy()->subDays(3)->setTime(11, 5));
        $t = StockDesk::send($kajang->id, $johor->id, [$p[3]->id => 60, $p[4]->id => 40], ['note' => 'Van syarikat'], $u['hakim']);
        Carbon::setTestNow($end->copy()->subDays(2)->setTime(9, 30));
        StockDesk::arrive($t, $t->items->mapWithKeys(fn ($i) => [$i->id => $i->qty - ($i->product_id === $p[3]->id ? 2 : 0)])->all(), $u['rosli']);
        Carbon::setTestNow($end);
        StockDesk::send($kajang->id, $johor->id, [$p[5]->id => 40, $p[3]->id => 24], [], $u['hakim']);

        // Dua senarai ambil: satu separuh jalan, satu baru dibuat.
        $l = PickDesk::make(PickDesk::waiting()->where('warehouse_id', $kajang->id)->orderBy('id')->limit(6)->pluck('id'), $u['hakim'])->sole();
        foreach (PickDesk::lines($l)->take(3) as $i => $x) {
            PickDesk::tick($l, $x->product->id, $i === 2 ? max(1, $x->need - 1) : $x->need, $u['hakim']);
        }
        // Awal pagi, Johor mungkin belum ada order yang diproses. make() terus proses yang baru.
        $j = Order::where('warehouse_id', $johor->id)->whereNull('hold')->whereNull('pick_list_id')->whereNull('ext')->whereIn('status', ['processing', 'new'])->orderBy('id')->limit(4)->pluck('id');
        $j->isNotEmpty() && PickDesk::make($j, $u['rosli']);

        // Automasi: peraturan courier, order website yang dah dibayar terus diproses, dan pindahan bank yang tak dibayar dibatalkan.
        foreach ([['poslaju', ['states' => CourierRule::EAST]], ['dhl', ['min_grams' => 3000]], ['ninja', ['pays' => ['cod'], 'max_total' => 10000]]] as $i => [$k, $x]) {
            CourierRule::create($x + ['courier' => $k, 'rank' => $i + 1]);
        }
        AutoDesk::save($team, 'courier', 'jt');
        AutoDesk::save($team, 'process', ['on' => true, 'skip' => ['whatsapp', 'facebook', 'instagram', 'walkin', 'shopee', 'tiktok', 'lazada', 'shopify'], 'pays' => ['paid'], 'max' => 30000]);
        AutoDesk::save($team, 'cancel', ['on' => true, 'days' => 3]);
        AutoDesk::catchUp($team, $u['nadia']);
        $u['aisyah']->unsetRelation('team');
        foreach ([['Mohd Faizal', '88000', 'Kota Kinabalu', 'Sabah', 'paid', [0 => 1]], ['Grace Anak Jimbun', '93350', 'Kuching', 'Sarawak', 'paid', [3 => 1, 4 => 1]], ['Wong Siew Ling', '41200', 'Klang', 'Selangor', 'cod', [2 => 2]]] as $i => [$n, $pc, $city, $state, $pay, $isi]) {
            OrderDesk::create(['channel' => 'website', 'token' => null, 'pay' => $pay, 'name' => $n, 'phone' => '6011000'.sprintf('%05d', 2000 + $i), 'address' => ($i + 5).', Jalan Contoh 9', 'postcode' => $pc, 'city' => $city, 'state' => $state,
                'courier' => 'auto', 'discount' => 0], collect($isi)->mapWithKeys(fn ($q, $k) => [$p[$k]->id => $q])->all(), $u['aisyah']);
        }

        // e-Invois dalam mod cubaan: beberapa pembeli yang minta, satu bulan gabungan, satu ditolak dan satu pulangan duit.
        InvoiceLink::create(['mode' => 'demo', 'name' => 'Rasa Kampung Enterprise', 'tin' => 'IG00000000000', 'id_no' => '202600000000', 'activity' => 'Retail sale of any kind of product over the Internet', 'address' => '1, Jalan Contoh 1', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor',
            'ask' => true, 'code' => 'kedai234', 'phone' => '60100000000', 'email' => 'kedai@example.test', 'since' => $end->copy()->startOfMonth()->subMonths(2), 'checked_at' => $end]);
        $own = Order::with('items')->whereNull('ext')->where('status', 'done')->whereNotNull('paid_at');
        $minta = (clone $own)->whereDoesntHave('returns')->where('paid_at', '<', $end->copy()->subDay())->latest('id')->limit(5)->get()->reverse()->values()->concat((clone $own)->whereHas('returns', fn ($q) => $q->whereNotNull('refunded_at')->where('refund', '>', 0))->latest('id')->limit(1)->get());
        foreach ($minta as $i => $o) {
            Carbon::setTestNow($i === 5 ? $o->paid_at->copy()->addHour() : $end->copy()->subHours(30 - $i * 5));
            $c = $i % 2 === 1;
            $x = InvoiceDesk::invoice($o, ($c ? ['type' => 'company', 'name' => ['Butik Seri Contoh Sdn Bhd', 'Kafe Contoh Enterprise', 'Hadiah Contoh Trading'][intdiv($i, 2)], 'tin' => 'C0000000000'.$i, 'id_type' => 'BRN', 'id_no' => '20260000000'.$i]
                : ['type' => 'person', 'name' => $o->name, 'tin' => 'EI00000000010', 'id_type' => 'NRIC', 'id_no' => '00000000000'.($i + 1)]) + ['sst' => 'NA', 'email' => ''] + $o->only(['phone', 'address', 'postcode', 'city', 'state']), $u['aisyah']);
            InvoiceDesk::push($x);
            if ($i === 1) {
                $x->refresh()->update(['status' => 'invalid', 'slot' => null, 'validated_at' => null, 'long_id' => null, 'error' => ['en' => 'The TIN does not match the registration number.', 'ms' => 'TIN tak sepadan dengan nombor pendaftaran.']]);
                $x->covers()->updateExistingPivot($o->id, ['live' => null]);
            }
        }
        Carbon::setTestNow($end);
        $lepas = $end->copy()->startOfMonth()->subMonth();
        InvoiceDesk::pending(InvoiceLink::live(), $lepas, false)->exists() && InvoiceDesk::month($lepas, null)->each(fn ($x) => InvoiceDesk::push($x));
        // Pembeli yang isi borang sendiri: seorang dah bayar, sebuah syarikat, dan seorang lagi masih menunggu COD.
        $borang = Order::whereNull('ext')->whereNotIn('status', Order::VOID)->whereDoesntHave('returns')->whereNotExists(fn ($q) => $q->from('einvoice_orders as x')->whereColumn('x.order_id', 'orders.id')->whereNotNull('x.live'));
        $minta = (clone $borang)->whereNotNull('paid_at')->latest('id')->skip(3)->limit(2)->get()->concat((clone $borang)->whereNull('paid_at')->where('pay', 'cod')->whereNull('done_at')->latest('id')->skip(2)->limit(1)->get());
        foreach ($minta as $i => $o) {
            Carbon::setTestNow($end->copy()->subHours(5 - $i));
            InvoiceAsk::ask($o, InvoiceLink::live(), ($i === 1 ? ['type' => 'company', 'name' => 'Rasa Contoh Trading', 'tin' => 'C00000000009', 'id_type' => 'BRN', 'id_no' => '202600000009'] : ['type' => 'person', 'name' => $o->name, 'tin' => 'EI00000000010', 'id_type' => 'NRIC', 'id_no' => '00000000001'.$i])
                + ['sst' => 'NA', 'email' => ''] + $o->only(['phone', 'address', 'postcode', 'city', 'state']));
        }
        Carbon::setTestNow($end);

        // Kaunter: dua syif semalam dan kelmarin yang dah ditutup, dan satu yang sedang berjalan.
        $jual = fn (TillShift $k, array $isi, string $by, array $x = []) => OrderDesk::sell($k, $x + ['token' => Str::random(20), 'expected' => collect($isi)->map(fn ($q, $i) => $p[$i]->price * $q)->sum() - ($x['discount'] ?? 0), 'discount' => 0, 'pay_by' => $by, 'pay_ref' => null, 'tendered' => null, 'name' => null, 'phone' => null, 'seller_id' => null], collect($isi)->mapWithKeys(fn ($q, $i) => [$p[$i]->id => $q])->all(), $u['aisyah']);
        foreach ([[2, 'nadia', 0, [[[0 => 2], 'cash'], [[3 => 1, 4 => 1], 'qr'], [[2 => 3], 'cash'], [[7 => 1], 'card'], [[5 => 2], 'qr']]], [1, 'aisyah', -200, [[[4 => 2], 'card'], [[0 => 1, 1 => 1], 'cash'], [[8 => 1], 'qr'], [[2 => 2, 5 => 1], 'cash'], [[1 => 2], 'transfer'], [[3 => 2], 'cash']]]] as [$hari, $siapa, $beza, $jualan]) {
            $h = $end->copy()->subDays($hari)->setTime(9, 58);
            Carbon::setTestNow($h);
            $k = TillDesk::open($kajang->id, 15000, $u[$siapa]);
            foreach ($jualan as $i => [$isi, $by]) {
                Carbon::setTestNow($h->copy()->addMinutes(40 + $i * 75));
                $jual($k, $isi, $by);
            }
            Carbon::setTestNow($h->copy()->addHours(8));
            $hari === 1 && TillDesk::move($k, 'out', 5000, 'Masuk bank', null, $u[$siapa]);
            TillDesk::close($k, TillDesk::sums($k)->expected + $beza, $beza ? 'Mungkin tersalah beri baki.' : null, $u[$siapa]);
        }
        Carbon::setTestNow($end->copy()->subHours(4)->max($end->copy()->startOfDay()));
        $k = TillDesk::open($kajang->id, 15000, $u['nadia']);
        foreach ([[[0 => 1, 2 => 2], 'cash', ['tendered' => 5000]], [[4 => 1], 'qr', []], [[3 => 1, 5 => 1], 'cash', ['tendered' => 4000, 'name' => 'Hanis Contoh', 'phone' => '60110003001']], [[7 => 1], 'card', ['pay_ref' => 'A1B2C3']], [[1 => 1, 0 => 1], 'qr', ['discount' => 340]]] as $i => [$isi, $by, $x]) {
            Carbon::setTestNow($k->created_at->copy()->addMinutes(($i + 1) * 40)->min($end));
            $jual($k, $isi, $by, $x);
        }
        TillDesk::move($k, 'out', 1250, 'Beli beg plastik', null, $u['aisyah']);
        Carbon::setTestNow($end);

        // Kod diskaun, promosi dan harga borong, termasuk yang belum mula dan yang dah tamat.
        $hari = fn (int $n) => $end->copy()->addDays($n)->toDateString();
        foreach ([['MERDEKA', 'percent', 1500, null, 0, -140, -110, 100, null], ['TAHUNBARU', 'percent', 1200, 2000, 8000, 2, 20, 300, null], ['BARU5', 'rm', 500, null, 3000, -45, null, null, 1], ['GAJI10', 'percent', 1000, 1500, 5000, -6, 9, 40, null]] as [$kod, $jenis, $v, $had, $min, $a, $b, $kali, $orang]) {
            Coupon::create(['code' => $kod, 'off_kind' => $jenis, 'off_value' => $v, 'max_off' => $had, 'min_spend' => $min, 'starts_on' => $hari($a), 'ends_on' => $b === null ? null : $hari($b), 'max_uses' => $kali, 'per_buyer' => $orang]);
        }
        foreach ([['Jualan 11.11', 'percent', 1100, -50, -49, []], ['Raya awal', 'rm', 200, 40, 60, [0, 1, 5]], ['Jualan hujung tahun', 'percent', 1500, -2, 5, [2, 3]]] as [$nama, $jenis, $v, $a, $b, $isi]) {
            Promo::create(['name' => $nama, 'off_kind' => $jenis, 'off_value' => $v, 'everything' => ! $isi, 'starts_on' => $hari($a), 'ends_on' => $hari($b)])->products()->sync(array_map(fn ($i) => $p[$i]->id, $isi));
        }
        foreach ([0 => [[12, 1700], [36, 1550]], 4 => [[10, 3000], [30, 2850], [60, 2700]], 6 => [[20, 750]]] as $i => $tangga) {
            foreach ($tangga as [$n, $rm]) {
                PriceTier::create(['product_id' => $p[$i]->id, 'min_qty' => $n, 'price' => $rm]);
            }
        }
        foreach ([[[0 => 12], null], [[2 => 4, 3 => 1], 'GAJI10'], [[4 => 2], 'GAJI10'], [[4 => 10], 'BARU5'], [[3 => 3, 2 => 2], 'GAJI10'], [[4 => 30, 6 => 20], null], [[1 => 2, 2 => 1], 'BARU5']] as $i => [$isi, $kod]) {
            Carbon::setTestNow($end->copy()->subMinutes(200 - $i * 25)->max($end->copy()->startOfDay()));
            OrderDesk::create(['channel' => ['whatsapp', 'facebook'][$i % 2], 'pay' => 'paid', 'name' => $names[$i + 12], 'phone' => '6011000400'.$i, 'address' => (10 + $i).', Jalan Contoh 7', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor',
                'courier' => 'jt', 'shipping' => 800, 'discount' => 0, 'coupon' => $kod], collect($isi)->mapWithKeys(fn ($q, $k) => [$p[$k]->id => $q])->all(), $u['aisyah']);
        }
        Carbon::setTestNow($end);

        // Kedai online yang dah dibuka, dengan pembeli yang order sendiri.
        foreach ([['Sambal', "Sambal ikan bilis yang rangup, digoreng perlahan sampai garing.\n\nBahan: cili kering, ikan bilis, bawang, gula Melaka, asam jawa.\nTahan 3 bulan di tempat kering."], ['Lauk', "Serunding daging lembu, dimasak dengan santan dan rempah sampai kering.\n\nSedia dimakan dengan nasi, roti atau ketupat."], ['Snek', 'Kerepek pisang nipis dan rangup, digoreng kecil-kecilan setiap hari.'],
            ['Kuih', 'Biskut kelapa yang cair di mulut.'], ['Kuih', 'Tart nanas dengan jem buatan sendiri. Satu balang ada 40 biji.'], ['Lauk', 'Pes rendang siap digoreng. Tambah daging dan santan sahaja.'], [null, null], ['Set hadiah', 'Set lengkap untuk dihadiahkan. Dibungkus dalam kotak besar.'], ['Sambal', 'Tiga balang Sambal Garing Bilis, lebih jimat daripada beli satu-satu.']] as $i => [$k, $cerita]) {
            $p[$i]->refresh()->update(['category' => $k, 'about' => $cerita, 'shop' => $k !== null]);
        }
        $kedai = Shopfront::create(['slug' => 'rasa-kampung', 'open' => true, 'intro' => 'Sambal, serunding dan kuih buatan sendiri, dihantar setiap hari dari Kajang.', 'cod' => true, 'bank' => true, 'bank_name' => 'Bank Contoh', 'bank_account' => '514000001234', 'bank_holder' => 'Rasa Kampung Enterprise', 'pickup' => true]);
        foreach ([[[0 => 2, 2 => 1], 'bank', 'auto', true], [[4 => 1], 'bank', 'auto', false], [[7 => 1], 'cod', 'auto', false], [[1 => 1, 5 => 2], 'bank', 'self', false], [[0 => 1, 3 => 1], 'cod', 'auto', false]] as $i => [$isi, $bayar, $cara, $resit]) {
            Carbon::setTestNow($end->copy()->subMinutes(150 - $i * 28)->max($end->copy()->startOfDay()));
            $o = ShopDesk::buy(['token' => Str::random(40), 'pay' => $bayar, 'courier' => $cara, 'name' => ['Hanis Contoh', 'Lee Contoh', 'Devi Contoh', 'Aiman Contoh', 'Rina Contoh'][$i], 'phone' => '6011000500'.$i, 'address' => (3 + $i).', Jalan Contoh 12', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor'],
                collect($isi)->mapWithKeys(fn ($q, $k) => [$p[$k]->id => $q])->all());
            if ($resit) {
                $o->update(['proof' => $this->resit($team->id, $o->total, $kedai), 'proof_at' => now()]);
                OrderDesk::log($o->id, null, 'proof');
            }
        }
        Carbon::setTestNow($end);
        $this->online($kedai, $p, $u['nadia'], $end);
        Carbon::setTestNow($end);
        $this->ulasan($p, $end);
        Carbon::setTestNow($end);
        $this->tertinggal($p, $u['nadia'], $end);
        Carbon::setTestNow($end);
        $this->tunggu($p, $u['nadia'], $end);
        Carbon::setTestNow($end);
        $this->mata($team, $u['nadia'], $end);
        Carbon::setTestNow($end);
        Message::whereIn('kind', BuyerText::TAX)->update(['status' => 'delivered', 'demo' => false, 'attempts' => 1]);
        InvoiceDesk::fresh($team->id);
        $this->jejak($team, $u, $p, $end);
        $this->langganan($u['nadia'], $team, $end);

        $this->command?->info('Log in with nadia@example.test and the password "password".');
    }

    /** Pembeli yang berhenti di halaman bayar: ada yang belum diingatkan, dah diingatkan, dan jadi order. */
    private function tertinggal(array $p, User $by, Carbon $end): void
    {
        foreach ([['Farah Contoh', [0 => 2, 4 => 1], 95, null], ['Kumar Contoh', [7 => 1], 260, null], [null, [1 => 1, 5 => 2, 3 => 1], 900, null], ['Mei Contoh', [2 => 3], 1500, null], ['Zul Contoh', [6 => 1, 0 => 1], 2900, 1400], ['Aina Contoh', [3 => 2], 4300, 2800]] as $i => [$nama, $isi, $lalu, $ingat]) {
            Carbon::setTestNow($end->copy()->subMinutes($lalu));
            $qty = collect($isi)->filter(fn ($q, $k) => $p[$k]->shop)->mapWithKeys(fn ($q, $k) => [$p[$k]->id => $q])->all();
            Basket::create(['key' => Str::random(24), 'phone' => '6011000600'.$i, 'name' => $nama, 'lang' => 'ms', 'items' => $qty, 'total' => ShopDesk::sub($qty), 'seen_at' => now(), 'reminded_at' => $ingat ? $end->copy()->subMinutes($ingat) : null, 'user_id' => $ingat ? $by->id : null]);
        }
        foreach (Order::with('items')->where('from_shop', true)->whereNotIn('status', Order::VOID)->where('created_at', '>=', $end->copy()->subDays(12))->latest('id')->skip(8)->limit(3)->get() as $o) {
            Carbon::setTestNow($o->created_at);
            Basket::create(['key' => Str::random(24), 'lang' => 'ms', 'items' => $o->items->pluck('qty', 'product_id')->all(), 'total' => $o->subtotal, 'seen_at' => $o->created_at->copy()->subHours(9), 'reminded_at' => $o->created_at->copy()->subHours(3), 'user_id' => $by->id, 'order_id' => $o->id]);
        }
    }

    /** Pembeli yang menunggu stok: ada yang stoknya dah masuk, belum masuk, dah diberitahu, dan dah beli. */
    private function tunggu(array $p, User $by, Carbon $end): void
    {
        $habis = Product::create(['name' => 'Kerepek Pisang', 'variant' => 'Pedas, 300 g', 'sku' => 'KP-300P', 'price' => 1290, 'cost' => 600, 'low_at' => 10, 'photo' => $p[2]->photo, 'category' => $p[2]->category, 'about' => 'Kerepek pisang nipis dengan salutan cili.']);
        $minta = fn (Product $x, int $i, ?string $nama, int $hari, ?int $beritahu = null, ?Order $o = null) => Wait::create(['product_id' => $x->id, 'key' => Str::random(24), 'phone' => $o ? null : '6011000700'.$i, 'name' => $o ? null : $nama, 'lang' => 'ms',
            'asked_at' => $end->copy()->subDays($hari)->subMinutes($i * 47), 'told_at' => $beritahu === null ? null : $end->copy()->subHours($beritahu), 'user_id' => $beritahu === null ? null : $by->id, 'order_id' => $o?->id]);
        foreach ([[3, 'Hana Contoh', 6], [3, 'Vijay Contoh', 5], [3, null, 3], [5, 'Suraya Contoh', 4], [5, 'Alicia Contoh', 2]] as $i => [$k, $nama, $hari]) {
            $minta($p[$k], $i, $nama, $hari);
        }
        foreach (['Hafiz Contoh', 'Mei Contoh', null, 'Rina Contoh'] as $i => $nama) {
            $minta($habis, $i, $nama, 7 - $i);
        }
        $minta($p[1], 5, 'Ravi Contoh', 8, 20);
        $minta($p[1], 6, 'Syafiq Contoh', 7, 21);
        if ($o = Order::where('from_shop', true)->whereNotIn('status', Order::VOID)->whereHas('items', fn ($q) => $q->where('product_id', $p[1]->id))->latest('id')->first()) {
            $minta($p[1], 7, null, 9, 30, $o);
        }
    }

    /** Mata ganjaran untuk order yang selesai, beberapa kod yang ditukar, dan satu hadiah. */
    private function mata(Team $team, User $by, Carbon $end): void
    {
        PointDesk::save($team, ['on' => true, 'rate' => 1, 'value' => 100, 'min' => 100, 'months' => 12]);
        foreach (Order::where('status', 'done')->whereNull('ext')->whereNotNull('customer_id')->where('done_at', '>=', $end->copy()->subDays(45))->orderBy('done_at')->get(['id', 'done_at']) as $o) {
            Carbon::setTestNow($o->done_at);
            PointDesk::earn([$o->id]);
        }
        Carbon::setTestNow($end);
        $c = Customer::orderByDesc('points')->orderBy('id')->limit(4)->get();
        foreach ($c as $i => $x) {
            Carbon::setTestNow($end->copy()->subHours(9 - $i * 2));
            $i === 3 ? PointDesk::adjust($x, 50, 'Hadiah hari jadi', $by) : PointDesk::swap($x, max(5, intdiv($x->points, 200)), $i === 1 ? $by : null);
        }
    }

    /** Order laman web yang dah sampai dijadikan order kedai online, dan sebahagiannya diulas. */
    private function ulasan(array $p, Carbon $end): void
    {
        $kata = [
            [5, 'Sedap sangat, pedas dia cukup. Dah repeat kali ketiga.', null], [5, 'Bungkusan kemas, sampai elok tanpa tumpah.', 'Terima kasih! Kami memang balut lebih sikit untuk balang.'], [4, 'Rasa macam mak buat. Cuma harap ada saiz lebih besar.', null],
            [5, null, null], [3, 'Rasa okay, tapi penghantaran lambat dua hari.', 'Maaf ya, courier tersangkut minggu lepas. Order seterusnya kami hantar lebih awal.'], [5, 'Anak-anak suka. Habis dalam sehari.', null], [4, 'Rangup dan tak berminyak.', null],
            [2, 'Balang kemek sikit masa sampai.', 'Maaf, sila WhatsApp kami gambar balang tu dan kami ganti yang baru.'], [5, 'Beli untuk hadiah, semua orang puji.', null], [5, 'Berbaloi dengan harga.', null], [4, null, null], [5, 'Fresh, tarikh luput pun lama lagi.', null],
        ];
        $ids = collect($p)->pluck('id', 'id');
        $ke = 0;
        $all = Order::where('channel', 'website')->where('status', 'done')->whereNull('ext')->whereNotNull('done_at')->where('from_shop', false)->with('items.product')->orderBy('done_at')->limit(60)->get();
        foreach ($all->values() as $i => $o) {
            $o->timestamps = false;
            $o->update(['from_shop' => true]);
            foreach (ReviewDesk::items($o)->filter(fn ($x) => $ids->has($x->product_id)) as $x) {
                Carbon::setTestNow($o->done_at->copy()->addHours(6 + $i % 9)->min($end->copy()->subMinutes(($all->count() - $i) * 7)));
                $baru = $i >= $all->count() - 4;
                // Yang belum disemak semuanya ada kata-kata, supaya ada yang perlu dibaca.
                $guna = $baru ? array_values(array_filter($kata, fn ($k) => $k[1])) : $kata;
                [$s, $t, $b] = $guna[$ke++ % count($guna)];
                $foto = $i % 6 === 5 && $x->product->photo ? Photos::keep(Storage::disk('local')->get("photos/{$x->product->photo}"), 900) : null;
                Review::create(['order_id' => $o->id, 'product_id' => $x->product_id, 'stars' => $s, 'text' => $t, 'photo' => $foto, 'name' => ReviewDesk::mask($o->name), 'shown' => $baru ? null : true, 'reply' => $baru ? null : $b, 'sent_at' => now()]);
            }
        }
    }

    /** Beberapa perubahan sebenar supaya log aktiviti ada isi. */
    private function jejak(Team $team, array $u, array $p, Carbon $end): void
    {
        $p = array_map(fn ($x) => $x->fresh(), array_values($p));
        $go = function (string $who, int $day, int $h, int $m, callable $do) use ($u, $end) {
            Carbon::setTestNow($end->copy()->subDays($day)->setTime($h, $m)->min($end));
            app(Tenant::class)->by = $u[$who];
            $do();
        };
        $log = fn (string $who, int $day, int $h, string $ua) => $go($who, $day, $h, 5, fn () => Trail::login($u[$who], Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.'.(10 + $day), 'HTTP_USER_AGENT' => $ua])));
        $log('hakim', 3, 8, 'Mozilla/5.0 (Linux; Android 14) Chrome/140.0');
        $go('nadia', 3, 15, 20, fn () => $team->fresh()->update(['phone' => '60123450000']));
        $go('nadia', 2, 10, 12, fn () => array_map(fn ($x) => $x->update(['price' => $x->price + 100, 'cost' => $x->cost + 40]), array_slice($p, 0, 3)));
        $go('aisyah', 2, 11, 30, fn () => Trail::note('access', 'export', 'export', name: 'orders.csv'));
        $log('aisyah', 1, 9, 'Mozilla/5.0 (Windows NT 10.0) Chrome/140.0');
        $go('nadia', 1, 14, 5, fn () => Warehouse::main()->update(['phone' => '60123450000']));
        $go('nadia', 1, 16, 40, fn () => Seller::where('user_id', $u['aisyah']->id)->first()?->update(['com_kind' => 'percent', 'com_value' => 650]));
        $go('nadia', 0, 8, 10, fn () => $p[4]->update(['price' => $p[4]->price - 150, 'low_at' => $p[4]->low_at + 5]));
        $go('hakim', 0, 8, 25, fn () => OrderDesk::adjust($p[1], 24, false, $u['hakim'], 'Kotak baru dari dapur'));
        $go('nadia', 0, 8, 40, fn () => Coupon::first()?->update(['off_kind' => 'percent', 'off_value' => 1500]));
        app(Tenant::class)->by = null;
        Carbon::setTestNow($end);
    }

    /** Bayaran online dalam mod cubaan: beberapa yang dah dibayar, seorang masih membayar, dan seorang terbayar dua kali. */
    private function online(Shopfront $f, array $p, User $by, Carbon $end): void
    {
        $l = GatewayLink::create(['user_id' => $by->id, 'kind' => 'billplz', 'secret' => 'demo', 'hook' => Str::lower(Str::random(40)), 'test' => true, 'demo' => true]);
        $f->update(['online' => true]);
        foreach ([[0, 2, 'fpx'], [8, 1, 'card'], [4, 1, 'fpx'], [5, 2, 'qr'], [2, 3, 'wallet'], [1, 1, 'fpx'], [3, 2, null]] as $i => [$k, $q, $how]) {
            Carbon::setTestNow($end->copy()->subMinutes(200 - $i * 27)->max($end->copy()->startOfDay()));
            $o = ShopDesk::buy(['token' => Str::random(40), 'pay' => 'online', 'courier' => 'auto', 'name' => ['Farah Contoh', 'Kumar Contoh', 'Mei Contoh', 'Izzat Contoh', 'Puteri Contoh', 'Jason Contoh', 'Salmah Contoh'][$i], 'phone' => '6011000600'.$i, 'address' => (20 + $i).', Jalan Contoh 5', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor'], [$p[$k]->id => $q]);
            foreach (range(1, $i === 5 ? 2 : 1) as $n) {
                $b = Payment::create(['order_id' => $o->id, 'gateway_link_id' => $l->id, 'amount' => $o->total, 'test' => true]);
                $b->update(['ref' => "DEMO$b->id", 'url' => route('pay.demo', [$o->pay_key, $b->id])]);
                $how && PayDesk::settle($b, new Fact($b->ref, paid: true, amount: $o->total, test: true, method: $how, at: now()));
            }
        }
    }

    /** Kedai lain yang melanggan, dengan Nadia sebagai pemilik sistem. Farid masuk ke kedai dalam tempoh percuma, Mei ke kedai yang dah bayar. */
    private function langganan(User $owner, Team $home, Carbon $end): void
    {
        $owner->forceFill(['operator' => true])->save();
        $home->forceFill(['created_at' => $end->copy()->subDays(120)])->save();
        Platform::mine()->update(['on' => true, 'name' => 'Syarikat Contoh', 'reg_no' => '000000-X', 'address' => '1, Jalan Contoh 1, 43000 Kajang, Selangor', 'phone' => '60100000000', 'email' => 'help@example.test', 'bank_name' => 'Bank Contoh', 'bank_account' => '1234 5678 9012', 'bank_holder' => 'Syarikat Contoh']);
        $l = BillingLink::create(['user_id' => $owner->id, 'kind' => 'billplz', 'secret' => 'demo', 'hook' => Str::lower(Str::random(40)), 'test' => true, 'demo' => true]);
        $plan = Plan::orderBy('month')->get();
        // Nama, admin, hari sejak daftar, pelan, bulan, order sebulan, dan hari sejak bayaran terakhir.
        foreach ([['Butik Seri Contoh', 'Laila Contoh', 96, 1, 1, 214, 6], ['Dapur Contoh', 'Mei Contoh', 80, 1, 1, 128, 12], ['Kasut Contoh', 'Kumar Contoh', 70, 2, 12, 330, 40], ['Gajet Contoh', 'Irfan Contoh', 52, 0, 1, 61, 34], ['Buku Contoh', 'Anita Contoh', 47, 0, 1, 24, 60],
            ['Kosmetik Contoh', 'Balqis Contoh', 40, 1, 12, 187, 22], ['Mainan Contoh', 'Daniel Contoh', 26, 0, 1, 43, 9], ['Kraf Contoh', 'Rohana Contoh', 19, null, 0, 5, 0], ['Tudung Contoh', 'Farid Contoh', 11, null, 0, 38, 0], ['Kopi Contoh', 'Hidayah Contoh', 3, null, 0, 9, 0]] as [$n, $who, $ago, $p, $m, $order, $paid]) {
            Carbon::setTestNow($end->copy()->subDays($ago)->setTime(10, 20));
            $t = Team::create(['name' => $n, 'phone' => '6010000'.str_pad((string) $ago, 4, '0', STR_PAD_LEFT), 'sub' => 'plan', 'trial_ends_at' => today()->addDays(15)]);
            app(Tenant::class)->id = $t->id;
            $a = User::create(['team_id' => $t->id, 'name' => $who, 'role' => 'admin', 'email' => Str::lower(Str::before($who, ' ')).'@example.test', 'password' => 'password']);
            User::create(['team_id' => $t->id, 'name' => 'Staf Contoh', 'role' => 'sales', 'email' => "staf$t->id@example.test", 'password' => 'password']);
            Order::insert(array_map(fn ($i) => ['team_id' => $t->id, 'number' => $i, 'channel' => 'whatsapp', 'status' => 'done', 'pay' => 'bank', 'courier' => 'jt', 'name' => 'Pembeli Contoh', 'phone' => '60100000001', 'address' => '1, Jalan Contoh', 'postcode' => '43000', 'city' => 'Kajang', 'state' => 'Selangor', 'total' => 2500, 'subtotal' => 2500,
                'created_at' => $x = $end->copy()->subHours(($i * 37) % min(696, max(24, $ago * 24))), 'updated_at' => $x], range(1, $order)));
            for ($d = $paid + ($m === 1 ? 31 * intdiv(max(0, $ago - 14 - $paid), 31) : 0); $p !== null && $d >= $paid; $d -= 31) {
                Carbon::setTestNow($end->copy()->subDays($d)->setTime(11, 5));
                $b = SubBill::create(['team_id' => $t->id, 'user_id' => $a->id, 'plan_id' => $plan[$p]->id, 'plan_name' => $plan[$p]->name, 'months' => $m, 'amount' => $plan[$p]->price($m), 'billing_link_id' => $l->id, 'test' => true]);
                $b->update(['ref' => "DEMOSUB$b->id", 'url' => route('billing.demo', $b->id)]);
                BillDesk::settle($b, new Fact($b->ref, paid: true, amount: $b->amount, test: true, method: ['fpx', 'card', 'wallet'][$b->id % 3], at: now()));
            }
        }
        // Kedai yang baru mendaftar, untuk melihat panduan mula dari langkah pertama.
        Carbon::setTestNow($end);
        $t = Team::create(['name' => 'Kek Contoh', 'phone' => '60100000001', 'sub' => 'plan', 'trial_ends_at' => today()->addDays(15), 'settings' => ['guide' => ['on' => true]]]);
        User::create(['team_id' => $t->id, 'name' => 'Salmah Contoh', 'role' => 'admin', 'email' => 'salmah@example.test', 'password' => 'password']);
        app(Tenant::class)->id = $home->id;
    }

    /** Resit pindahan contoh, dilukis terus supaya tiada gambar orang sebenar. */
    private function resit(int $team, int $rm, Shopfront $f): string
    {
        $g = imagecreatetruecolor(480, 640);
        $c = fn (int $r, int $h, int $b) => imagecolorallocate($g, $r, $h, $b);
        imagefill($g, 0, 0, $c(255, 255, 255));
        imagefilledrectangle($g, 0, 0, 480, 120, $c(74, 63, 145));
        imagestring($g, 5, 30, 50, 'BANK CONTOH', $c(255, 255, 255));
        foreach (['Transfer successful', 'Amount: '.rm($rm), "To: $f->bank_holder", "Account: $f->bank_account", 'Date: '.now()->format('d/m/Y H:i'), 'SAMPLE ONLY'] as $i => $t) {
            imagestring($g, 5, 30, 170 + $i * 60, $t, $c(30, 40, 60));
        }
        ob_start();
        imagewebp($g, null, 85);
        Storage::disk('local')->put('photos/'.($p = "$team/demoresit.webp"), ob_get_clean());

        return $p;
    }

    /** Chat yang dah dijawab sebulan lepas, supaya laporan chat ada isi. */
    private function talked(array $u): void
    {
        $ask = ['Hai, ada stok lagi?', 'Berapa hari sampai ke Sabah?', 'Boleh COD tak?', 'Ada harga borong?', 'Tahan berapa lama lepas buka?', 'Pedas tak yang ni?'];
        $say = ['Ada ya, boleh terus order.', 'Dalam 3 hingga 5 hari bekerja.', 'Boleh, untuk Semenanjung.', 'Ada, mula 10 unit.', 'Sebulan dalam peti sejuk.', 'Pedas sedang sahaja.'];
        // Minit menunggu. Aisyah biasanya lebih cepat, dan ada yang ditanya tengah malam.
        $wait = ['aisyah' => [4, 11, 7, 26, 9, 18, 52, 6, 14, 95], 'nadia' => [21, 48, 12, 75, 33, 160, 27, 540, 40, 66], '' => [15, 130, 44]];
        $have = Chat::whereNotNull('phone')->pluck('phone')->all();
        $wa = Order::where('channel', 'whatsapp')->whereNull('market_shop_id')->whereNotIn('phone', $have)->where('created_at', '<', now()->subHours(3))->orderBy('id')->get()->map(fn ($o) => [$o, null]);
        $mp = Order::whereIn('market_shop_id', ChatDesk::shops()->select('id'))->whereNotNull('ext_buyer')->whereNotIn('ext_buyer', Chat::whereNotNull('buyer')->select('buyer'))->where('created_at', '<', now()->subHours(3))->orderBy('id')->get()->map(fn ($o) => [$o, $o->market_shop_id]);
        $i = 0;
        foreach ($wa->concat($mp)->values() as $k => [$o, $shop]) {
            // Tak semua order bermula dengan chat, dan tak semua chat jadi order.
            if (! $shop && $k % 5) {
                continue;
            }
            $by = $i % 11 === 10 ? '' : ($i % 5 < 3 ? 'aisyah' : 'nadia');
            $min = $wait[$by][$i % count($wait[$by])];
            $sold = $i % 2 === 0 || $shop;
            $answered = $sold ? $o->created_at->copy()->subMinutes(8 + $i * 37 % 300) : $o->created_at->copy()->addHours(2);
            $answered = $answered->min(now()->subHour());
            $c = Chat::firstOrCreate($shop ? ['market_shop_id' => $shop, 'buyer' => $o->ext_buyer] : ['wa' => '0', 'phone' => $o->phone], ['name' => $o->name, 'ext' => "lama-$o->id"]);
            foreach ([['buyer', $ask[$i % 6], $answered->copy()->subMinutes($min), null], ['shop', $say[$i % 6], $answered, $by ? $u[$by]->id : null]] as $n => [$from, $text, $at, $who]) {
                ChatMessage::create(['chat_id' => $c->id, 'ext' => "lama-$o->id-$n", 'user_id' => $who, 'from' => $from, 'kind' => 'text', 'text' => $text, 'status' => 'sent', 'step' => 3, 'sent_at' => $at]);
            }
            $c->user_id ??= $by ? $u[$by]->id : null;
            ChatDesk::settle($c);
            $c->update(['unread' => 0]);
            $i++;
        }
    }
}
