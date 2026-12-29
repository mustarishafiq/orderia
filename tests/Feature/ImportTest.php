<?php

namespace Tests\Feature;

use App\Models\CourierRule;
use App\Models\Import;
use App\Models\Message;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Warehouse;
use App\Support\Commission;
use App\Support\ImportDesk;
use App\Support\OrderDesk;
use App\Support\Sheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class ImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function xlsx(array $head, array $rows, string $name = 'fail.xlsx'): UploadedFile
    {
        $path = Sheet::send($name, ['Data' => [$head, $rows, []]])->getFile()->getPathname();

        return new UploadedFile($path, $name, null, null, true);
    }

    private function csv(string $t): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('fail.csv', $t);
    }

    private function up(string $kind, UploadedFile $f): Import
    {
        $this->post('/import', ['kind' => $kind, 'file' => $f])->assertSessionHasNoErrors();

        return Import::latest('id')->first();
    }

    private function jalan(Import $i): Import
    {
        $this->post(route('import.run', $i))->assertRedirect(route('import.show', $i));

        return $i->fresh();
    }

    public function test_produk_baru_dan_lama_dari_excel(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin);
        $i = $this->up('products', $this->xlsx(['Kod Produk', 'Nama', 'Harga (RM)', 'Kos', 'Stok', 'Kod bar', 'Rak'], [
            ['sg-240', '', 21.5, '', 99, '9556001234567', 'A-01'],
            ['KP-1', '=SUM(1)', 'RM 1,250.00', 4.1, 7, 9556009999999, ''],
            ['KP-1', 'Berganda', 5, '', '', '', ''],
            ['KP-2', '', 5, '', '', '9556001234567', ''],
            ['KP-3', 'Harga pelik', 'dua', '', 1.5, '', ''],
            ['', '', '', '', '', '', ''],
            ['SET', 'Baik', 3, '', 0, '', ''],
        ]));
        $this->assertSame(['sku' => 0, 'name' => 1, 'price' => 2, 'cost' => 3, 'stock' => 4, 'barcode' => 5, 'shelf' => 6], $i->map);
        $this->get(route('import.show', $i))->assertOk()->assertSee('KP-2')->assertDontSee('=SUM(1)');
        $this->get(route('import.show', [$i, 'see' => 'all']))->assertOk()->assertSee('RM21.50')->assertSee('=SUM(1)');
        $this->assertSame(1, Product::count());
        $i = $this->jalan($i);
        $this->assertSame(['done', 2, 1, 0, 3], [$i->status, $i->added, $i->changed, $i->skipped, $i->bad]);
        $p = $s->p->fresh();
        $this->assertSame([2150, 'Sambal A', 900, 10, '9556001234567', 'A-01'], [$p->price, $p->name, $p->cost, $p->on_hand, $p->barcode, $p->shelfAt(Warehouse::main()->id)]);
        $k = Product::firstWhere('sku', 'KP-1');
        $this->assertSame(['=SUM(1)', 125000, 410, 7, '9556009999999'], [$k->name, $k->price, $k->cost, $k->on_hand, $k->barcode]);
        $this->assertSame('Excel: fail.xlsx', $k->moves()->sole()->note);

        // Hanya baris bermasalah dalam fail pembetulan, dan fail tu boleh dimuat naik semula.
        $f = $this->get(route('import.problems', $i))->assertOk()->baseResponse->getFile()->getPathname();
        $rows = Sheet::read(new UploadedFile($f, 'x.xlsx', null, null, true));
        $this->assertCount(4, $rows);
        $this->assertStringContainsString('dah diguna', end($rows[3]) ?: '');
        $this->assertSame(3, $this->up('products', new UploadedFile($f, 'x.xlsx', null, null, true))->total);
    }

    public function test_stok_produk_lama_hanya_berubah_bila_dibenarkan(): void
    {
        $s = $this->shop();
        $this->order($s, 4);
        $this->actingAs($s->admin);
        $f = fn ($n) => $this->csv("SKU;Stok\nSG-240;$n\n");
        $i = $this->jalan($this->up('products', $f(50)));
        $this->assertSame([0, 0, 1], [$i->added, $i->changed, $i->skipped]);
        $this->assertSame(10, $s->p->fresh()->on_hand);

        $i = $this->up('products', $f(50));
        $this->put(route('import.update', $i), ['opts' => ['x' => 1, 'stock' => 1]]);
        $this->jalan($i);
        $this->assertSame([50, 4], [$s->p->fresh()->on_hand, $s->p->fresh()->reserved]);

        $i = $this->up('products', $f(3));
        $this->put(route('import.update', $i), ['opts' => ['x' => 1, 'stock' => 1]]);
        $this->get(route('import.show', $i))->assertOk()->assertSee('4 unit dah ditempah');
        $this->assertSame(1, $this->jalan($i)->bad);
        $this->assertSame(50, $s->p->fresh()->on_hand);
    }

    public function test_templat_dan_eksport_boleh_dibaca_semula(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin);
        foreach (['ms', 'en'] as $l) {
            $s->admin->update(['locale' => $l]);
            foreach (['products' => 10, 'orders' => 17] as $k => $n) {
                $f = $this->get(route('import.template', $k))->assertOk()->baseResponse->getFile()->getPathname();
                $z = new ZipArchive;
                $z->open($f);
                $this->assertNotFalse($z->locateName('xl/worksheets/sheet3.xml'));
                $z->close();
                // Templat kosong ditolak dengan jelas, bukan jadi import kosong.
                $this->post('/import', ['kind' => $k, 'file' => new UploadedFile($f, 'x.xlsx', null, null, true)])->assertSessionHasErrors('file');
                $this->assertCount($n, ImportDesk::fields($k));
            }
        }
        $f = $this->get(route('import.template', ['products', 'full' => 1]))->assertOk()->baseResponse->getFile()->getPathname();
        $i = $this->up('products', new UploadedFile($f, 'x.xlsx', null, null, true));
        $this->assertCount(10, $i->map);
        $this->assertSame(1, $this->jalan($i)->skipped);
    }

    public function test_order_dari_excel(): void
    {
        $s = $this->shop('A', 100);
        $k = Product::create(['name' => 'Kerepek', 'sku' => 'KP-1', 'barcode' => '955777', 'price' => 1000]);
        OrderDesk::adjust($k, 50, false, $s->admin);
        $this->actingAs($s->sales);
        $head = ['Order ID', 'Nama Penerima', 'No Tel', 'Alamat', 'Poskod', 'Bandar', 'Negeri', 'SKU', 'Kuantiti', 'Bayaran', 'Kurier', 'Diskaun', 'Nota'];
        $rows = [
            ['A1', 'Siti', 123456789, '22, Jalan A', 5000, 'Alor Setar', 'Kedah', 'sg-240', 2, 'COD', 'Pos Laju', '', 'Balut'],
            ['A1', '', '', '', '', '', '', '955777', '', '', '', '', ''],
            ['A2', 'Ravi', '+60 19-876 5432', '8, Lorong B', '10200', 'George Town', 'Penang', 'KP-1', 1, 'Dah bayar', '', 5, ''],
            ['', 'Mei', '0161112222', '1, Jalan C', '50000', 'KL', 'KL', 'SG-240', 1, '', '', '', ''],
            ['', '', '', '', '', '', '', 'KP-1', 3, '', '', '', ''],
            ['A4', 'Salah', 'abc', '', '123456', '', 'Mars', 'TIADA', 0, '', '', '', ''],
        ];
        $i = $this->up('orders', $this->xlsx($head, $rows));
        $this->put(route('import.update', $i), ['opts' => ['channel' => 'facebook', 'courier' => 'ninja', 'pay' => 'bank']])->assertSessionHasNoErrors();
        $this->get(route('import.show', $i))->assertOk()->assertSee('TIADA')->assertSee('Mars')->assertSee('bukan nombor telefon');
        $this->assertSame(0, Order::count());
        $i = $this->jalan($i);
        $this->assertSame([3, 0, 1], [$i->added, $i->skipped, $i->bad]);
        [$a, $b, $c] = Order::with('items')->orderBy('id')->get()->all();
        $this->assertSame(['Siti', '60123456789', '05000', 'Kedah', 'poslaju', 'cod', 'facebook', 'Ruj A1. Balut', 2 * 1890 + 1000 + 900], [$a->name, $a->phone, $a->postcode, $a->state, $a->courier, $a->pay, $a->channel, $a->note, $a->total]);
        $this->assertSame([2, 1], $a->items->pluck('qty')->all());
        $this->assertSame(['60198765432', 'Pulau Pinang', 'paid', 'ninja', 1000 + 700 - 500], [$b->phone, $b->state, $b->pay, $b->courier, $b->total]);
        $this->assertSame(['Kuala Lumpur', 'bank', 2], [$c->state, $c->pay, $c->items->count()]);
        $this->assertFalse((bool) $a->notify);
        $this->assertSame(0, Message::count());
        $this->assertSame(3, $s->p->fresh()->reserved);

        // Fail sama sekali lagi: tiada order berganda, melainkan disuruh.
        $i = $this->up('orders', $this->xlsx($head, array_slice($rows, 0, 5)));
        $this->get(route('import.show', $i))->assertOk()->assertSee('#'.$a->number);
        $this->assertSame([0, 3], [$this->jalan($i)->added, $i->fresh()->skipped]);
        $i = $this->up('orders', $this->xlsx($head, array_slice($rows, 0, 5)));
        $this->put(route('import.update', $i), ['opts' => ['again' => 1]]);
        $this->assertSame(3, $this->jalan($i)->added);
        $this->jalan($i);
        $this->assertSame(6, Order::count());
    }

    public function test_order_dari_excel_boleh_guna_peraturan_courier(): void
    {
        $s = $this->shop('A', 100);
        CourierRule::create(['courier' => 'poslaju', 'states' => ['Kedah']]);
        CourierRule::create(['courier' => 'dhl', 'min_total' => 10000, 'rank' => 2]);
        $this->actingAs($s->sales);
        $head = ['Order ID', 'Nama Penerima', 'No Tel', 'Alamat', 'Poskod', 'Bandar', 'Negeri', 'SKU', 'Kuantiti', 'Bayaran', 'Kurier', 'Shipping'];
        $i = $this->up('orders', $this->xlsx($head, [
            ['A1', 'Siti', 123456789, 'Jalan A', 5000, 'Alor Setar', 'Kedah', 'SG-240', 1, 'COD', '', ''],
            ['A2', 'Ravi', 123456788, 'Jalan B', 80000, 'JB', 'Johor', 'SG-240', 9, 'COD', '', 3],
            ['A3', 'Mei', 123456787, 'Jalan C', 5000, 'Alor Setar', 'Kedah', 'SG-240', 1, 'COD', 'Ninja Van', ''],
        ]));
        $this->assertSame('auto', $i->opts['courier']);
        $this->get(route('import.show', $i))->assertOk()->assertSee(__('Orderia chooses'));
        $this->jalan($i);
        $this->assertSame([['poslaju', 900, true], ['dhl', 300, true], ['ninja', 700, false]], Order::orderBy('id')->get()->map(fn ($o) => [$o->courier, $o->shipping, $o->courier_auto])->all());
    }

    public function test_lajur_boleh_dipadankan_sendiri(): void
    {
        $s = $this->shop();
        $this->actingAs($s->sales);
        $i = $this->up('orders', $this->csv("Kedai Makcik,,\nAAA,BBB,CCC\nSiti,0123456789,SG-240\nSiti,0123456789,SG-240\n"));
        $this->get(route('import.show', $i))->assertOk()->assertSee('tak jumpa');
        $this->post(route('import.run', $i));
        $this->assertSame('draft', $i->fresh()->status);
        $this->put(route('import.update', $i), ['map' => ['name' => 0, 'phone' => 0, 'sku' => 2]])->assertSessionHasErrors('map');
        $this->put(route('import.update', $i), ['map' => ['name' => 0, 'phone' => 1, 'sku' => 2, 'hack' => 3]])->assertSessionHasNoErrors();
        $this->assertSame(['name' => 0, 'phone' => 1, 'sku' => 2], $i->fresh()->map);
        $i = $this->jalan($i);
        // Dua baris serupa dalam satu fail ialah dua order. Dua baris tajuk pelik jadi masalah.
        $this->assertSame(2, $i->added);
        $this->assertSame(1, $i->bad);
    }

    public function test_fail_pelik_ditolak_tanpa_ralat(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin);
        $bom = tempnam(sys_get_temp_dir(), 'z');
        $z = new ZipArchive;
        $z->open($bom, ZipArchive::OVERWRITE);
        $z->addFromString('xl/workbook.xml', '<workbook/>');
        $z->addFromString('xl/worksheets/sheet1.xml', str_repeat('0', 90 << 20));
        $z->close();
        $buruk = [
            UploadedFile::fake()->createWithContent('a.xlsx', "PK\x03\x04rosak"), UploadedFile::fake()->createWithContent('a.xlsx', "\0\0\0\0"),
            UploadedFile::fake()->createWithContent('a.php', 'SKU'), $this->csv(''), $this->csv("SKU\n"), new UploadedFile($bom, 'bom.xlsx', null, null, true), $this->csv("SKU\n".str_repeat("a\n", Sheet::MAX_ROWS + 5)),
        ];
        foreach ($buruk as $k => $f) {
            $this->post('/import', ['kind' => 'products', 'file' => $f])->assertSessionHasErrors('file', "fail $k");
        }
        $this->post('/import', ['kind' => 'lain', 'file' => $this->csv("SKU\na\n")])->assertSessionHasErrors('kind');
        $this->assertSame(0, Import::count());
    }

    public function test_siapa_boleh_import_dan_fail_dipadam(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin);
        $p = $this->up('products', $this->csv("SKU,Nama,Harga\nX1,Satu,abc\n"));
        $o = $this->up('orders', $this->csv("SKU,Nama,Telefon\nSG-240,Siti,0123456789\n"));
        $this->jalan($p);
        $this->actingAs($s->sales)->get('/import?kind=products')->assertOk()->assertDontSee('kind=products');
        $this->get(route('import.show', $p))->assertNotFound();
        $this->get(route('import.problems', $p))->assertNotFound();
        $this->get(route('import.template', ['products', 'full' => 1]))->assertNotFound();
        $this->post('/import', ['kind' => 'products', 'file' => $this->csv("SKU\na\n")])->assertSessionHasErrors('kind');
        $this->get(route('import.show', $o))->assertOk();
        $this->actingAs($s->store)->get('/import')->assertForbidden();
        $b = $this->shop('B');
        $this->actingAs($b->admin);
        foreach ([route('import.show', $o), route('import.problems', $p)] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->post(route('import.run', $o))->assertNotFound();
        $this->delete(route('import.destroy', $o))->assertNotFound();

        Storage::disk('local')->assertExists([$p->path(), $o->path()]);
        $this->travel(2)->days();
        Import::tidy();
        $this->in($s->team);
        $this->assertSame([$p->id], Import::pluck('id')->all());
        Storage::disk('local')->assertMissing($o->path());
        Storage::disk('local')->assertExists($p->path());
        $this->travel(6)->days();
        Import::tidy();
        Storage::disk('local')->assertMissing($p->path());
        $this->actingAs($s->admin)->get(route('import.show', $p))->assertOk()->assertSee('dipadam selepas seminggu');
        $this->get('/import')->assertOk()->assertSee('fail.csv');
    }

    public function test_penjual_dari_fail_atau_pilihan(): void
    {
        $s = $this->shop('A', 50);
        Commission::saveUsual($s->team, ['com_kind' => 'percent', 'com_value' => 1000]);
        [$a, $b] = [Seller::create(['name' => 'Nurain Salleh']), Seller::create(['name' => 'Faiz'])];
        $baris = fn (string $n, string $e) => "$n,Pembeli $n,012345678$n,No $n Jalan Contoh,43000,Kajang,Selangor,{$s->p->sku},1,$e";
        $csv = "Order,Nama,Telefon,Alamat,Poskod,Bandar,Negeri,SKU,Kuantiti,Ejen\n".$baris('1', 'nurain  salleh')."\n".$baris('2', '')."\n".$baris('3', 'Entah')."\n";
        $this->actingAs($s->admin)->post('/import', ['kind' => 'orders', 'file' => UploadedFile::fake()->createWithContent('x.csv', $csv)])->assertSessionHasNoErrors();
        $i = Import::sole();
        $this->put(route('import.update', $i), ['opts' => ['channel' => 'whatsapp', 'courier' => 'jnt', 'pay' => 'paid', 'seller' => $b->id]])->assertSessionHasNoErrors();
        $this->get(route('import.show', $i))->assertOk()->assertSee('Nurain Salleh');
        $this->post(route('import.run', $i));
        $dapat = Order::orderBy('id')->pluck('seller_id', 'name');
        $this->assertSame([$a->id, $b->id], [$dapat['Pembeli 1'], $dapat['Pembeli 2']]);
        $this->assertSame((int) round($s->p->price * .1), Order::where('name', 'Pembeli 1')->value('commission'));
    }
}
