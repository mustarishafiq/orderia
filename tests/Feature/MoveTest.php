<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Import;
use App\Models\Order;
use App\Models\PastOrder;
use App\Support\ImportDesk;
use App\Support\MoveDesk;
use App\Support\OrderDesk;
use App\Support\Sheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MoveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-12-30 10:00:00');
    }

    private function up(string $kind, string $csv): Import
    {
        $this->post('/import', ['kind' => $kind, 'file' => UploadedFile::fake()->createWithContent('lama.csv', $csv)])->assertSessionHasNoErrors();

        return Import::latest('id')->first();
    }

    private function jalan(Import $i): Import
    {
        $this->post(route('import.run', $i))->assertRedirect(route('import.show', $i));

        return $i->fresh();
    }

    public function test_pelanggan_baru_dan_lama(): void
    {
        $s = $this->shop();
        $this->order($s);
        $old = Customer::sole();
        $old->update(['email' => null, 'note' => 'Suka pedas']);
        $this->actingAs($s->admin);
        $csv = "Nama,No. Tel,Emel,Alamat,Poskod,Bandar,Negeri,Nota\n"
            ."Siti Hajar Baru,012-3456789,siti@contoh.test,,,,,Lain\n"
            ."Ravi Kumar,198765432,,\"8, Lorong 2\",5000,Alor Setar,kedah,\n"
            ."Ravi K,0198765432,,,,,,\n"
            ."Tiada Telefon,,,,,,,\n"
            ."Mei Ling,0171112222,bukan-emel,,1,,Atlantis,\n";
        $i = $this->up('customers', $csv);
        $this->get(route('import.show', $i))->assertOk()->assertSee('Atlantis')->assertSee('bukan-emel');
        $this->get(route('import.show', [$i, 'see' => 'all']))->assertOk()->assertSee('siti@contoh.test')->assertSee('Nombor telefon sama dengan baris 3')->assertDontSee('Suka pedas');
        $i = $this->jalan($i);
        $this->assertSame(['done', 1, 1, 1, 2], [$i->status, $i->added, $i->changed, $i->skipped, $i->bad]);
        $this->assertSame(['Siti Hajar', 'siti@contoh.test', 'Suka pedas'], array_values($old->fresh()->only('name', 'email', 'note')));
        $r = Customer::firstWhere('phone', '60198765432');
        $this->assertSame(['Ravi Kumar', '05000', 'Kedah', $i->id], [$r->name, $r->postcode, $r->state, $r->import_id]);
        $this->assertStringNotContainsString('Siti Hajar Baru', $this->get('/customers')->assertOk()->getContent());

        // Dengan izin, maklumat dalam fail menggantikan yang lama. Sel kosong tak memadam apa-apa.
        $i = $this->up('customers', $csv);
        $this->put(route('import.update', $i), ['opts' => ['x' => 1, 'replace' => 1]]);
        $i = $this->jalan($i);
        $this->assertSame([0, 1], [$i->added, $i->changed]);
        $this->assertSame(['Siti Hajar Baru', 'Lain', '43000'], array_values($old->fresh()->only('name', 'note', 'postcode')));
        $f = $this->get(route('import.problems', $i))->assertOk()->baseResponse->getFile()->getPathname();
        $this->assertCount(3, Sheet::read(new UploadedFile($f, 'x.xlsx', null, null, true)));
    }

    private const LAMA = "No. Order,Tarikh,Pelanggan,Telefon,Produk,Kuantiti,Harga,Jumlah,Status,Saluran\n"
        ."A1,14/03/2025 09:30,Siti Hajar,0123456789,Kuih,2,10.00,28.00,Selesai,WhatsApp\n"
        ."A1,14/03/2025 09:30,Siti Hajar,0123456789,Biskut,1,,28.00,Selesai,WhatsApp\n"
        ."A2,02/04/2025,Ravi Kumar,0198765432,Kuih,1,10.00,,Dibatalkan,Kedai Lama\n"
        ."A3,05/06/2025,Ravi Kumar,0198765432,Kuih,3,10.00,30.00,Completed,Shopee\n"
        ."A4,05/06/2025,m*****i,*****12,Kuih,1,10,10,,\n"
        ."A5,31/02/2025,Salah,0131112222,Kuih,1,10,10,Selesai,\n"
        ."A6,01/01/2027,Esok,0131112222,Kuih,1,10,10,Selesai,\n"
        ."A7,01/12/2026,Jalan,0131112222,Kuih,1,10,10,Belum bayar,\n"
        ."A8,01/12/2026,Pelik,0131112222,Kuih,1,10,xx,Zzz,\n";

    public function test_order_lama_tak_menyentuh_apa_apa_yang_lain(): void
    {
        $s = $this->shop();
        $this->order($s);
        $before = [$s->p->fresh()->only('on_hand', 'reserved'), Order::count(), $s->team->fresh()->next_order];
        $this->actingAs($s->admin);
        $i = $this->up('past', self::LAMA);
        $this->get(route('import.show', $i))->assertOk()->assertSee('31/02/2025')->assertSee('01/01/2027 belum sampai')->assertSee('masih berjalan')->assertSee('Zzz');
        $this->get(route('import.show', [$i, 'see' => 'new']))->assertOk()->assertSee('2 x Kuih, 1 x Biskut')->assertSee('RM78.00');
        $i = $this->jalan($i);
        $this->assertSame(['done', 4, 0, 4], [$i->status, $i->added, $i->skipped, $i->bad]);
        $this->assertSame($before, [$s->p->fresh()->only('on_hand', 'reserved'), Order::count(), $s->team->fresh()->next_order]);

        $a = PastOrder::firstWhere('ref', 'A1');
        $this->assertSame(['2025-03-14 09:30:00', 2800, 'done', 'whatsapp', 2], [$a->placed_at->toDateTimeString(), $a->total, $a->status, $a->channel, count($a->items)]);
        $b = PastOrder::firstWhere('ref', 'A2');
        $this->assertSame(['cancelled', 1000, 'Kedai Lama'], [$b->status, $b->total, $b->channel]);
        $this->assertNull(PastOrder::firstWhere('ref', 'A4')->phone);

        // Pelanggan lama dapat sejarahnya, pelanggan baru dibuat, dan order batal tak dikira.
        $siti = Customer::firstWhere('phone', '60123456789');
        $this->assertSame([1, 2800], [$siti->past_n, $siti->past_rm]);
        $ravi = Customer::firstWhere('phone', '60198765432');
        $this->assertSame([1, 3000, $i->id], [$ravi->past_n, $ravi->past_rm, $ravi->import_id]);
        $this->assertSame(2, Customer::count());
        $this->get('/customers')->assertOk()->assertSeeInOrder(['Siti Hajar', '2 order', 'RM54.90', 'Ravi Kumar', '1 order', 'RM30.00'])->assertSee('Order lama');
        $this->get(route('customers.show', $siti))->assertOk()->assertSee('Daripada sistem lama')->assertSee('#A1')->assertSee('RM54.90');
        $this->get(route('past'))->assertOk()->assertSee('3 order selesai')->assertSee('RM68.00');
        $this->get(route('past', ['search' => 'biskut']))->assertOk()->assertSee('#A1')->assertDontSee('#A3');
        $this->get(route('past', ['customer' => $ravi->id]))->assertOk()->assertSee('#A3')->assertDontSee('#A1');
        $this->get('/orders?tab=all&search=A3')->assertOk()->assertSee('1 padanan dalam order lama');
        $this->get('/reports?from=2025-03-01&to=2025-03-31')->assertOk()->assertSee('Sistem lama jual RM28.00');

        // Fail yang sama sekali lagi tak menggandakan apa-apa.
        $j = $this->jalan($this->up('past', self::LAMA));
        $this->assertSame([0, 4], [$j->added, $j->skipped]);
        $this->assertSame(4, PastOrder::count());
        $this->assertFalse($j->canUndo());
    }

    public function test_import_boleh_dibatalkan(): void
    {
        $s = $this->shop();
        $this->order($s);
        $this->actingAs($s->admin);
        $i = $this->jalan($this->up('past', self::LAMA));
        $this->get(route('import.show', $i))->assertOk()->assertSee('Batalkan import ni');
        $this->actingAs($s->sales)->post(route('import.undo', $i))->assertForbidden();
        $this->actingAs($s->admin)->post(route('import.undo', $i))->assertSessionHas('ok');
        $this->assertSame([0, 1, 1], [PastOrder::count(), Customer::count(), Order::count()]);
        $this->assertSame([0, 0, null], array_values(Customer::sole()->only('past_n', 'past_rm', 'past_at')));
        $this->get(route('import.show', $i))->assertOk()->assertSee('dah dibatalkan');
        $this->post(route('import.undo', $i))->assertNotFound();
        $this->get('/activity')->assertOk()->assertSee('Import dibatalkan');

        // Boleh dimuat naik semula, dan pelanggan yang dah membuat order kekal.
        $i = $this->jalan($this->up('customers', "Nama,Telefon\nAli,0111111111\nAbu,0122222222\nAhmad,0133333333\n"));
        $this->assertSame(3, $i->added);
        $this->order($s, 1, ['name' => 'Ali', 'phone' => '60111111111']);
        $this->travel(5)->minutes();
        Customer::firstWhere('phone', '60122222222')->update(['note' => 'Penting']);
        $this->post(route('import.undo', $i));
        $this->assertEqualsCanonicalizing(['Siti Hajar', 'Ali', 'Abu'], Customer::pluck('name')->all());
    }

    public function test_hanya_admin_dan_kedai_sendiri(): void
    {
        $a = $this->shop();
        $b = $this->shop('B');
        $this->in($a->team);
        $this->actingAs($a->admin);
        $i = $this->jalan($this->up('past', self::LAMA));
        $this->get(route('move'))->assertOk()->assertSee('4 order lama');
        $this->actingAs($a->sales)->get(route('past'))->assertOk()->assertSee('#A1');
        $this->get(route('move'))->assertForbidden();
        $this->get(route('import.show', $i))->assertNotFound();
        $this->post('/import', ['kind' => 'past', 'file' => UploadedFile::fake()->createWithContent('x.csv', "a,b\n1,2\n")])->assertSessionHasErrors('kind');
        $this->actingAs($b->admin)->get(route('past'))->assertOk()->assertDontSee('#A1')->assertSee('Belum ada order lama');
        $this->get(route('import.show', $i))->assertNotFound();
        $this->post(route('import.undo', $i))->assertNotFound();
        $this->jalan($this->up('past', self::LAMA));
        $this->in($a->team);
        $this->assertSame(4, PastOrder::count());
    }

    public function test_eksport_sistem_lain(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin);
        // Shopify: "Name" ialah nombor order, dan baris barang tambahan hampir kosong.
        $i = $this->up('past', "Name,Email,Financial Status,Created at,Total,Lineitem quantity,Lineitem name,Lineitem price,Lineitem sku,Shipping Name,Shipping Street,Shipping Zip,Shipping City,Shipping Phone\n"
            ."#1001,x@contoh.test,paid,2025-05-01 08:00:00 +0000,50.00,1,Kuih,20.00,K1,Siti Hajar,Jalan 1,'43000,Kajang,+60 12-345 6789\n"
            ."#1001,x@contoh.test,,,,3,Biskut,10.00,B1,,,,,\n");
        $this->jalan($i);
        $o = PastOrder::sole();
        $this->assertSame(['#1001', 'Siti Hajar', '60123456789', 5000, '2025-05-01 16:00:00', 2], [$o->ref, $o->name, $o->phone, $o->total, $o->placed_at->toDateTimeString(), count($o->items)]);
        $this->assertSame(['43000', 'x@contoh.test'], array_values(Customer::sole()->only('postcode', 'email')));

        // Lazada: satu baris satu unit, tarikh dengan nama bulan. Jumlah datang daripada harga.
        $this->jalan($this->up('past', "orderNumber,createTime,customerName,itemName,sellerSku,paidPrice,status\n77,14 Mar 2025 10:22,Ali,Kuih,K1,12.50,delivered\n77,14 Mar 2025 10:22,Ali,Kuih,K1,12.50,delivered\n"));
        $this->assertSame(2500, PastOrder::firstWhere('ref', '77')->total);

        // Bulan dulu dikesan daripada satu tarikh yang tak boleh dibaca cara lain.
        $i = $this->up('past', "Order ID,Order Date,Total\nU1,03/04/2025,5\nU2,03/25/2025,5\n");
        $this->assertSame('mdy', $i->opts['date']);
        $this->get(route('import.show', $i))->assertOk()->assertSee('Bulan dulu');
        $this->jalan($i);
        $this->assertSame('2025-03-04', PastOrder::firstWhere('ref', 'U1')->placed_at->toDateString());
        $i = $this->up('past', "Order ID,Order Date,Total\nU3,03/04/2025,5\n");
        $this->assertSame('dmy', $i->opts['date']);
        $this->put(route('import.update', $i), ['opts' => ['x' => 1, 'date' => 'mdy', 'channel' => 'facebook']]);
        $this->jalan($i);
        $this->assertSame(['2025-03-04', 'facebook'], [PastOrder::firstWhere('ref', 'U3')->placed_at->toDateString(), PastOrder::firstWhere('ref', 'U3')->channel]);
    }

    public function test_order_marketplace_sebenar_menggantikan_salinan_lama(): void
    {
        $s = $this->shop();
        $this->actingAs($s->admin);
        $csv = "Order ID,Order Date,Total,Name,Phone\n250101ABC,01/01/2025,20,Siti,0123456789\n250102ABC,02/01/2025,30,Siti,0123456789\n";
        $this->jalan($this->up('past', $csv));
        $this->assertSame(2, Customer::sole()->past_n);
        OrderDesk::take(['channel' => 'shopee', 'ext' => '250101ABC', 'name' => 'S***i', 'phone' => '****89', 'courier' => 'market'], [['listing_id' => null, 'product_id' => $s->p->id, 'name' => 'Sambal', 'variant' => null, 'sku' => 'SG-240', 'price' => 2000, 'qty' => 1]], $s->team->id);
        $this->assertSame(['250102ABC'], PastOrder::pluck('ref')->all());
        $this->assertSame([1, 3000], array_values(Customer::sole()->only('past_n', 'past_rm')));
        $i = $this->jalan($this->up('past', $csv));
        $this->assertSame([0, 2], [$i->added, $i->skipped]);
    }

    public function test_tarikh_status_dan_templat(): void
    {
        foreach (['2025-03-14' => '2025-03-14 00:00', '14-03-25 1:05 PM' => '2025-03-14 13:05', '14 Mac 2025' => '2025-03-14 00:00', '1 Ogos 2025, 14:30' => '2025-08-01 14:30', '45730.5' => '2025-03-14 12:00', '2025-03-14T02:00:00Z' => '2025-03-14 10:00', 'Mar 14, 2025' => '2025-03-14 00:00'] as $v => $want) {
            $this->assertSame($want, MoveDesk::date((string) $v)?->format('Y-m-d H:i'), $v);
        }
        foreach (['semalam', '32/01/2025', '1234', 'mac', '99999', '2025-13-01', 'Mei 2025'] as $v) {
            $this->assertNull(MoveDesk::date($v), $v);
        }
        foreach (['Selesai' => 'done', 'wc-completed' => 'done', 'Delivered' => 'done', 'Dibatalkan' => 'cancelled', 'Refunded' => 'returned', 'partially_refunded' => 'done', 'To Ship' => 'open', 'unpaid' => 'open', 'Belum bayar' => 'open', 'Dah bayar' => 'done', '' => 'done', 'abc' => null, 'unfulfilled' => 'open', 'fulfilled' => 'done', 'Processing' => 'open'] as $v => $want) {
            $this->assertSame($want, MoveDesk::status((string) $v), (string) $v);
        }
        $s = $this->shop();
        $this->actingAs($s->admin);
        foreach (['ms', 'en'] as $l) {
            $s->admin->update(['locale' => $l]);
            app()->setLocale($l);
            foreach (['customers', 'past'] as $k) {
                $this->get(route('import', ['kind' => $k]))->assertOk();
                $f = ImportDesk::fields($k);
                $rows = [array_values(array_column($f, 0)), ...array_map(fn ($n) => array_map(fn ($x) => (string) $x[3][$n], array_values($f)), range(0, count(reset($f)[3]) - 1))];
                [, $map] = ImportDesk::open($k, $rows);
                $this->assertSame(array_combine(array_keys($f), range(0, count($f) - 1)), array_replace(array_flip(array_keys($f)), $map));
                $all = $k === 'past' ? MoveDesk::past(array_map(fn ($r) => array_combine(array_keys($f), $r), array_slice($rows, 1)), ['date' => 'dmy']) : MoveDesk::customers(array_map(fn ($r) => array_combine(array_keys($f), $r), array_slice($rows, 1)), []);
                $this->assertSame(['new', 'new'], array_column($all, 'state'), json_encode(array_column($all, 'why')));
                $this->get(route('import.template', $k))->assertOk();
            }
        }
    }
}
