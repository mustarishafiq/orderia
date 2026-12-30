<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Export;
use App\Models\GatewayLink;
use App\Models\Import;
use App\Models\PastOrder;
use App\Models\Product;
use App\Models\Stock;
use App\Support\ExportDesk;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;
use ZipArchive;

class ExportTest extends TestCase
{
    private object $s;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->dir = sys_get_temp_dir().'/orderia-'.Str::random(10);
        File::makeDirectory($this->dir);
        $this->s = $this->shop();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function make(bool $photos = true): Export
    {
        $this->in($this->s->team);
        $x = ExportDesk::run(ExportDesk::start($this->s->admin, $photos))->refresh();
        $this->assertSame('ok', $x->status, (string) $x->error);

        return $x;
    }

    /** @return array<string,string> nama => isi */
    private function open(Export $x): array
    {
        $z = new ZipArchive;
        $this->assertTrue($z->open($x->path()) === true);
        $out = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $out[$z->getNameIndex($i)] = $z->getFromIndex($i);
        }
        $z->close();

        return $out;
    }

    /** @return array<string,list<list<mixed>>> helaian => baris */
    private function sheets(string $bytes): array
    {
        file_put_contents($f = "$this->dir/x.xlsx", $bytes);
        $r = new Reader;
        $r->open($f);
        $out = [];
        foreach ($r->getSheetIterator() as $s) {
            foreach ($s->getRowIterator() as $row) {
                $out[$s->getName()][] = $row->toArray();
            }
        }
        $r->close();

        return $out;
    }

    public function test_admin_buat_dan_muat_turun_dengan_kata_laluan(): void
    {
        $this->order($this->s, 2);
        $this->actingAs($this->s->admin)->get(route('export'))->assertOk()->assertSee('Buat fail');
        $this->post(route('export'), ['photos' => 1])->assertRedirect(route('export'));
        $x = Export::sole();
        $this->assertSame('ok', $x->status, (string) $x->error);
        $this->assertGreaterThan(0, $x->counts['orders']);
        $this->get(route('export'))->assertOk()->assertSee('Fail kau dah siap');
        $this->post(route('export.download', $x), ['current' => 'salah'])->assertSessionHasErrors('current');
        $this->post(route('export.download', $x), ['current' => ['rahsia123']])->assertSessionHasErrors('current');
        $r = $this->post(route('export.download', $x), ['current' => 'rahsia123'])->assertOk();
        $this->assertStringContainsString('orderia-kedai-a-', $r->headers->get('content-disposition'));
        $this->assertStringContainsString('no-store', $r->headers->get('cache-control'));
        $this->assertSame(1, Activity::where('type', 'export')->where('name', 'all')->count());
        $this->delete(route('export.destroy', $x))->assertRedirect(route('export'));
        $this->assertSame([], Storage::disk('local')->allFiles(ExportDesk::DIR));
    }

    public function test_selain_admin_dan_kedai_lain_tak_boleh_buka(): void
    {
        $x = $this->make();
        foreach ([$this->s->sales, $this->s->store] as $u) {
            $this->actingAs($u)->get(route('export'))->assertForbidden();
            $this->post(route('export'))->assertForbidden();
            $this->post(route('export.download', $x), ['current' => 'rahsia123'])->assertForbidden();
        }
        $b = $this->shop('B');
        $this->actingAs($b->admin)->post(route('export.download', $x), ['current' => 'rahsia123'])->assertNotFound();
        $this->delete(route('export.destroy', $x))->assertNotFound();
        $this->assertFileExists($x->path());
    }

    public function test_hanya_data_kedai_sendiri_dan_tiada_rahsia(): void
    {
        $b = $this->shop('B');
        $this->order($b, 1, ['name' => 'Orang Kedai Lain']);
        $this->order($this->s, 2, ['name' => '=1+1', 'note' => "nota\x01 pelik"]);
        GatewayLink::create(['kind' => 'billplz', 'account' => 'kol1', 'secret' => 'KUNCI-RAHSIA', 'sign' => 'TANDA-RAHSIA', 'hook' => Str::lower(Str::random(40))]);
        $all = '';
        foreach ($this->open($this->make()) as $n => $bytes) {
            $all .= str_ends_with($n, '.xlsx') ? json_encode($s = $this->sheets($bytes)) : $bytes;
            $n === 'order.xlsx' && $orders = $s;
        }
        foreach (['Orang Kedai Lain', 'Sambal B', 'KUNCI-RAHSIA', 'TANDA-RAHSIA', $this->s->admin->password] as $no) {
            $this->assertStringNotContainsString($no, $all);
        }
        $row = array_combine($orders['Order'][0], $orders['Order'][1]);
        $this->assertSame(['=1+1', '60123456789', 37.8, 'nota pelik'], [$row['Nama pelanggan'], $row['Telefon'], (float) $row['Jumlah produk (RM)'], $row['Nota']]);
        $line = array_combine($orders['Barang dalam order'][0], $orders['Barang dalam order'][1]);
        $this->assertSame(['SG-240', 2, $row['Order']], [$line['SKU'], $line['Bilangan'], $line['Order']]);
    }

    public function test_gambar_ikut_sku_dan_boleh_ditinggalkan(): void
    {
        $id = $this->s->team->id;
        foreach (["$id/aaa", "$id/bbb", '999/ccc'] as $p) {
            Storage::disk('local')->put("photos/$p.webp", $p);
        }
        $this->in($this->s->team);
        $this->s->p->update(['photo' => "$id/aaa.webp"]);
        Product::create(['name' => 'Kedua', 'sku' => 'SG/240', 'price' => 100, 'photo' => "$id/bbb.webp"]);
        Product::create(['name' => 'Ketiga', 'sku' => '../../x', 'price' => 100, 'photo' => '999/ccc.webp']);
        Product::create(['name' => 'Hilang', 'sku' => 'H1', 'price' => 100, 'photo' => "$id/tiada.webp"]);
        $z = $this->open($x = $this->make());
        $foto = array_filter(array_keys($z), fn ($n) => str_starts_with($n, 'gambar/'));
        $this->assertCount(2, $foto);
        $this->assertSame("$id/aaa", $z['gambar/SG-240.webp']);
        $this->assertSame(2, $x->counts['photos']);
        $z = $this->open($y = $this->make(false));
        $this->assertSame([], array_filter(array_keys($z), fn ($n) => str_starts_with($n, 'gambar/')));
        $this->assertFileDoesNotExist($x->path());
        $this->assertSame([$y->id], Export::pluck('id')->all());
    }

    public function test_fail_boleh_diimport_semula(): void
    {
        foreach (['ms' => ['produk', 'pelanggan', 'order-lama'], 'en' => ['products', 'customers', 'old-orders']] as $lang => [$fp, $fc, $fo]) {
            $a = $this->shop("A$lang");
            $a->admin->update(['locale' => $lang]);
            $this->s = $a;
            Stock::where('product_id', $a->p->id)->update(['shelf' => 'A-01']);
            $a->p->update(['barcode' => '0012345', 'grams' => 280]);
            $c = Customer::create(['name' => '=Siti', 'phone' => '60123456789', 'email' => 'siti@contoh.test', 'address' => '22, Jalan Satu', 'postcode' => '01000', 'city' => 'Kangar', 'state' => 'Perlis', 'note' => 'suka pedas']);
            PastOrder::create(['customer_id' => $c->id, 'ref' => 'L-1', 'placed_at' => '2025-03-04 10:30:00', 'name' => 'Siti', 'phone' => '60123456789', 'total' => 2500, 'status' => 'done', 'items' => [['name' => 'Sambal', 'sku' => 'X1', 'qty' => 2, 'price' => 1000]]] + ['token' => 'L-1']);
            $z = $this->open($this->make());
            $b = $this->shop("B$lang", 0);
            $this->in($b->team);
            Product::query()->delete();
            $b->admin->update(['locale' => $lang]);
            foreach (['products' => $fp, 'customers' => $fc, 'past' => $fo] as $kind => $f) {
                $this->actingAs($b->admin)->post(route('import.store'), ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent("$f.xlsx", $z["$f.xlsx"])])->assertSessionHasNoErrors()->assertRedirect();
                $this->in($b->team);
                $im = Import::latest('id')->first();
                $this->post(route('import.run', $im))->assertSessionHasNoErrors();
            }
            $this->in($b->team);
            $p = Product::sole();
            $this->assertSame(['SG-240', "Sambal A$lang", '240 g', 1890, 900, 10, '0012345', 280], [$p->sku, $p->name, $p->variant, $p->price, $p->cost, $p->on_hand, $p->barcode, $p->grams]);
            $n = Customer::where('phone', '60123456789')->sole();
            $this->assertSame(['=Siti', '01000', 'Perlis', 'suka pedas'], [$n->name, $n->postcode, $n->state, $n->note]);
            $o = PastOrder::sole();
            $this->assertSame(['L-1', 2500, '2025-03-04 10:30', 'done'], [$o->ref, $o->total, $o->placed_at->format('Y-m-d H:i'), $o->status]);
            $this->assertSame(2, (int) $o->items[0]['qty']);
        }
    }

    public function test_masih_boleh_selepas_langganan_tamat(): void
    {
        $this->s->team->forceFill(['trial_ends_at' => now()->subYear()])->save();
        $this->actingAs($this->s->admin)->post(route('export'))->assertRedirect(route('export'));
        $this->assertSame('ok', Export::sole()->status);
        $this->post(route('export.download', Export::sole()), ['current' => 'rahsia123'])->assertOk();
    }

    public function test_satu_kerja_pada_satu_masa_dan_yang_mati_ditutup(): void
    {
        $this->in($this->s->team);
        $x = ExportDesk::start($this->s->admin, true);
        $this->assertNull(ExportDesk::start($this->s->admin, true));
        $this->actingAs($this->s->admin)->get(route('export'))->assertOk()->assertSee('data-segar', false)->assertDontSee('p-buat');
        $this->delete(route('export.destroy', $x))->assertNotFound();
        $this->travel(2)->hours();
        $this->in($this->s->team);
        $this->assertNotNull($y = ExportDesk::start($this->s->admin, true));
        $this->assertSame(['failed', 'stopped'], [$x->refresh()->status, $x->error]);
        $this->assertSame('ok', ExportDesk::run($y)->status);
    }

    public function test_kegagalan_simpan_fail_lama_dan_kemas_sisa(): void
    {
        $ok = $this->make();
        Product::whereKey($this->s->p->id)->update(['photo' => $this->s->team->id.'/a.webp']);
        Storage::disk('local')->put('photos/'.$this->s->team->id.'/a.webp', 'x');
        $x = ExportDesk::start($this->s->admin, true);
        Product::retrieved(fn () => throw new \RuntimeException('rosak'));
        ExportDesk::run($x);
        Product::flushEventListeners();
        $this->assertSame('failed', $x->refresh()->status);
        $this->assertFileExists($ok->path());
        $this->assertSame([], Storage::disk('local')->directories(ExportDesk::DIR));
        $this->assertSame($this->s->team->id, app(Tenant::class)->id);
    }

    public function test_luput_dan_sisa_dibuang(): void
    {
        $x = $this->make();
        $p = $x->path();
        $disk = Storage::disk('local');
        $disk->put(ExportDesk::DIR.'/yatim.zip', 'x');
        touch($disk->path(ExportDesk::DIR.'/yatim.zip'), now()->subDays(2)->timestamp);
        ExportDesk::tidy();
        $this->assertFileExists($p);
        $disk->assertMissing(ExportDesk::DIR.'/yatim.zip');
        $this->travel(ExportDesk::DAYS)->days();
        $this->travel(1)->minutes();
        $this->actingAs($this->s->admin)->post(route('export.download', $x), ['current' => 'rahsia123'])->assertNotFound();
        $this->get(route('export'))->assertOk()->assertSee('Buat fail')->assertDontSee('p-turun');
        ExportDesk::tidy();
        $this->assertFileDoesNotExist($p);
        $this->assertSame(0, Export::withoutGlobalScopes()->count());
    }

    public function test_tajuk_lajur_tak_berulang(): void
    {
        $this->in($this->s->team);
        foreach (['ms', 'en'] as $lang) {
            app()->setLocale($lang);
            foreach (array_keys(ExportDesk::files()) as $f) {
                foreach ((new \ReflectionMethod(ExportDesk::class, 'sheets'))->invoke(null, $f) as $t => [$head, , $wide]) {
                    $this->assertSame(count($head), count(array_unique($head)), "$lang $t");
                    $this->assertLessThanOrEqual(27, mb_strlen($t), "$lang $t");
                    $this->assertCount(count($head), $wide);
                }
            }
        }
    }
}
