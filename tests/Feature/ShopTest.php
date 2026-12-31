<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\CourierRule;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shopfront;
use App\Support\AutoDesk;
use App\Support\BuyerDesk;
use App\Support\Hours;
use App\Support\OrderDesk;
use App\Support\Photos;
use App\Support\ShopDesk;
use App\Support\StockDesk;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShopTest extends TestCase
{
    /** Kedai online yang dah dibuka. */
    private function kedai(string $n = 'A', int $stok = 10, array $x = []): object
    {
        $s = $this->shop($n, $stok);
        $s->team->update(['phone' => '60123334444', 'address' => '1, Jalan Kedai', 'settings' => ['couriers' => ['jt' => 800, 'poslaju' => 1200, 'self' => 0]]]);
        AutoDesk::save($s->team, 'courier', 'jt');
        CourierRule::create(['courier' => 'poslaju', 'rank' => 1, 'states' => ['Sabah']]);
        $s->f = Shopfront::create($x + ['slug' => 'kedai-'.strtolower($n), 'open' => true, 'cod' => true, 'bank' => true, 'bank_name' => 'Bank Contoh', 'bank_account' => '1234567890', 'bank_holder' => 'Kedai Contoh', 'pickup' => true]);
        $s->u = '/s/kedai-'.strtolower($n);

        return $s;
    }

    private function isi(object $s, array $x = []): array
    {
        return $x + ['qty' => [$s->p->id => 2], 'token' => Str::random(40), 'expected' => 4580, 'courier' => 'auto', 'pay' => 'cod', 'name' => 'Pembeli Baru', 'phone' => '019-876 5432', 'address' => '9, Jalan Baru', 'postcode' => '50000', 'city' => 'Kuala Lumpur', 'state' => 'Kuala Lumpur'];
    }

    public function test_pembeli_lihat_pilih_dan_order_tanpa_akaun(): void
    {
        $s = $this->kedai();
        $s->p->update(['cost' => 777, 'about' => "Rangup\nsedap", 'category' => 'Sambal']);
        $this->get($s->u)->assertOk()->assertSee('Sambal A')->assertSee('RM18.90')->assertDontSee('7.77')->assertDontSee('SG-240')->assertHeaderMissing('X-Robots-Tag');
        $this->get("$s->u/items/{$s->p->id}")->assertOk()->assertSee('Rangup')->assertSee('og:title', false)->assertDontSee('7.77');
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 1]])->assertOk()->assertJson(['n' => 1, 'total' => 1890, 'say' => null]);
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 1]])->assertJson(['n' => 2, 'total' => 3780]);
        $this->get("$s->u/checkout")->assertOk()->assertSee('value="2"', false)->assertDontSee('J&amp;T', false);
        $r = $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasNoErrors();
        $o = Order::sole();
        $r->assertRedirect("$s->u/orders/$o->number/".$o->slip());
        $this->assertSame(['website', 'cod', 'jt', 800, 3780, 4580, null, true, '60198765432', null, true], [$o->channel, $o->pay, $o->courier, $o->shipping, $o->subtotal, $o->total, $o->user_id, $o->from_shop, $o->phone, $o->hold, $o->stock_held]);
        $this->assertSame(['bought', 'courier'], $o->events()->pluck('kind')->sort()->values()->all());
        $this->assertSame(8, $s->p->fresh()->free());
        $this->get("$s->u/orders/$o->number/".$o->slip())->assertOk()->assertSee('RM45.80')->assertDontSee('019-876')->assertDontSee('9, Jalan Baru')->assertHeader('X-Robots-Tag');
        // Troli dikosongkan selepas order.
        $this->get("$s->u/checkout")->assertOk()->assertDontSee('data-manual', false);
        $this->actingAs($s->sales)->get("/orders/$o->id")->assertOk()->assertSee('Pembeli order sendiri');
    }

    public function test_harga_pos_dan_potongan_dikira_oleh_kedai(): void
    {
        $s = $this->kedai();
        // Jumlah yang diubah dalam browser tak dipakai, dan pembeli tak dicaj lebih daripada yang dia nampak.
        $this->post("$s->u/checkout", $this->isi($s, ['expected' => 100]))->assertSessionHasErrors('expected');
        $this->post("$s->u/checkout", $this->isi($s, ['state' => 'Sabah', 'expected' => 4580]))->assertSessionHasErrors('expected');
        $this->assertSame(0, Order::count());
        $this->assertSame(10, $s->p->fresh()->free());
        $this->post("$s->u/checkout", $this->isi($s, ['state' => 'Sabah', 'expected' => 4980, 'shipping' => '0', 'discount' => '30', 'seller_id' => 1, 'warehouse_id' => 9, 'channel' => 'shopee', 'pay' => 'cod', 'user_id' => $s->admin->id]))->assertSessionHasNoErrors();
        $o = Order::sole();
        $this->assertSame(['poslaju', 1200, 0, 4980, 'website', null, null], [$o->courier, $o->shipping, $o->discount, $o->total, $o->channel, $o->seller_id, $o->user_id]);
        $this->post("$s->u/checkout", $this->isi($s, ['pay' => 'paid']))->assertSessionHasErrors('pay');
        $this->post("$s->u/checkout", $this->isi($s, ['courier' => 'poslaju']))->assertSessionHasErrors('courier');
        // Harga turun selepas halaman dibuka: pembeli dapat harga yang lebih murah.
        $s->p->update(['price' => 1000]);
        $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasNoErrors();
        $this->assertSame(2800, Order::latest('id')->first()->total);
    }

    public function test_caj_pos_dan_kod_semasa_mengisi(): void
    {
        $s = $this->kedai();
        Coupon::create(['code' => 'BARU5', 'off_kind' => 'rm', 'off_value' => 500, 'starts_on' => today(), 'per_buyer' => 1]);
        $q = ['qty' => [$s->p->id => 1], 'pay' => 'cod'];
        $this->postJson("$s->u/shipping", $q)->assertOk()->assertExactJson(['name' => '', 'fee' => null, 'why' => '']);
        $this->postJson("$s->u/shipping", $q + ['state' => 'Sabah'])->assertJson(['name' => 'Pos Laju', 'fee' => 1200, 'why' => '']);
        $this->postJson("$s->u/shipping", ['state' => 'Sabah', 'qty' => 'x'])->assertJson(['fee' => null]);
        $this->postJson("$s->u/code", ['code' => 'baru5'])->assertOk()->assertJson(['code' => 'BARU5', 'value' => 500]);
        $this->postJson("$s->u/code", ['code' => 'TIADA'])->assertStatus(422);
        $this->post("$s->u/checkout", $this->isi($s, ['coupon' => 'BARU5', 'expected' => 4080]))->assertSessionHasNoErrors();
        $this->assertSame([500, 4080], [Order::sole()->coupon_off, Order::sole()->total]);
        // Semakan awal tak membocorkan siapa yang pernah guna kod, tapi order kedua tetap ditolak.
        $this->postJson("$s->u/code", ['code' => 'BARU5', 'phone' => '0198765432'])->assertOk();
        $this->post("$s->u/checkout", $this->isi($s, ['coupon' => 'BARU5']))->assertSessionHasErrors('coupon');
        $this->assertSame(1, Order::count());
    }

    public function test_barang_yang_habis_tak_boleh_diorder(): void
    {
        $s = $this->kedai(stok: 3);
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 5]])->assertJson(['n' => 3])->assertJsonPath('say', 'Tinggal 3 Sambal A sahaja.');
        $this->post("$s->u/checkout", $this->isi($s, ['qty' => [$s->p->id => 4], 'expected' => 99999]))->assertSessionHasErrors('qty');
        // Dua barang yang berkongsi stok sama: bundle dan isinya.
        $b = Product::create(['name' => 'Set', 'sku' => 'S-2', 'price' => 3000, 'bundle' => true]);
        $b->parts()->sync([$s->p->id => ['qty' => 2]]);
        $this->post("$s->u/checkout", $this->isi($s, ['qty' => [$s->p->id => 2, $b->id => 1], 'expected' => 99999]))->assertSessionHasErrors('qty');
        $this->assertSame([0, 0], [Order::count(), Customer::count()]);
        $this->assertSame(3, $s->p->fresh()->free());
        $this->post("$s->u/checkout", $this->isi($s, ['qty' => [$s->p->id => 1, $b->id => 1], 'expected' => 99999]))->assertSessionHasNoErrors();
        $this->get($s->u)->assertSee('Habis');
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 1]])->assertJson(['n' => 0])->assertJsonPath('say', 'Sambal A dah habis.');
    }

    public function test_stok_terbahagi_dua_gudang_tetap_diterima_dan_menunggu_kedai(): void
    {
        $s = $this->kedai(stok: 1);
        $w = StockDesk::add(['name' => 'Kedua']);
        OrderDesk::adjust($s->p, 1, false, $s->admin, null, $w->id);
        $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasNoErrors();
        $this->assertSame(['stock', false], [Order::sole()->hold, Order::sole()->stock_held]);
    }

    public function test_produk_yang_disorok_atau_tak_dijual_tak_boleh_dibeli(): void
    {
        $s = $this->kedai();
        $s->p->update(['shop' => false]);
        $this->get($s->u)->assertOk()->assertDontSee('Sambal A');
        $this->get("$s->u/items/{$s->p->id}")->assertNotFound();
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 1]])->assertJson(['n' => 0]);
        $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasErrors('qty');
        $s->p->update(['shop' => true, 'active' => false]);
        $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasErrors('qty');
        $this->post("$s->u/checkout", $this->isi($s, ['qty' => []]))->assertSessionHasErrors('qty');
        $this->assertSame(0, Order::count());
    }

    public function test_kedai_lain_tak_bercampur(): void
    {
        $a = $this->kedai('A');
        $b = $this->kedai('B');
        $this->get($a->u)->assertSee('Sambal A')->assertDontSee('Sambal B');
        $this->get("$a->u/items/{$b->p->id}")->assertNotFound();
        $this->postJson("$a->u/cart", ['add' => [$b->p->id => 1]])->assertJson(['n' => 0]);
        $this->post("$a->u/checkout", $this->isi($a, ['qty' => [$b->p->id => 1]]))->assertSessionHasErrors('qty');
        $this->post("$b->u/checkout", $this->isi($b))->assertSessionHasNoErrors();
        $this->in($b->team);
        $o = Order::sole();
        $this->get("$a->u/orders/$o->number/".$o->slip())->assertNotFound();
        $this->get("$b->u/orders/$o->number/000000000000")->assertNotFound();
        // Pembeli tak dibawa ke Dashboard bila halaman tak ada.
        $this->get("$a->u/items/999999")->assertNotFound()->assertSee($a->u)->assertDontSee('Dashboard');
        $this->get('/s/tiada-kedai')->assertNotFound()->assertDontSee('Dashboard');
    }

    public function test_waktu_buka_untuk_pembeli(): void
    {
        Carbon::setTestNow('2027-03-10 22:00');
        $s = $this->kedai();
        $this->get($s->u)->assertOk()->assertDontSee('p-waktu');
        Hours::save($s->team, ['on' => true, 'off' => [['from' => '2027-03-20', 'to' => '2027-03-21', 'name' => 'Sebab dalaman'], ['from' => '2027-12-01', 'to' => '2027-12-01', 'name' => null]]]);
        $this->get($s->u)->assertSee('Sedang tutup, buka esok pukul 09:00')->assertSee('09:00 - 18:00')->assertSee('Sabtu, 20 Mac hingga Ahad, 21 Mac')->assertDontSee('Sebab dalaman')->assertDontSee('1 Disember');
        $this->get("$s->u/items/{$s->p->id}")->assertSee('Tutup, buka esok pukul 09:00');
        // Pembeli tetap boleh order waktu tutup.
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 2]]);
        $this->get("$s->u/checkout")->assertSee('Anda masih boleh order')->assertSeeInOrder(['Isnin hingga Jumaat', '09:00 - 18:00']);
        $this->post("$s->u/checkout", $this->isi($s, ['courier' => 'self', 'expected' => 3780]))->assertSessionHasNoErrors();
        $this->in($s->team);
        $o = Order::sole();
        $page = "$s->u/orders/$o->number/".$o->slip();
        $this->get($page)->assertSee('dibuka semula esok pukul 09:00')->assertSee('Waktu buka')->assertSee('Lihat hari tutup')->assertDontSee('@else')->assertDontSee('Hantar kepada');
        $o->update(['status' => 'done']);
        $this->get($page)->assertDontSee('dibuka semula esok');
        Carbon::setTestNow('2027-03-11 10:00');
        $this->get($s->u)->assertSee('Sedang buka, sampai 18:00');
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 2]]);
        $this->get("$s->u/checkout")->assertDontSee('Anda masih boleh order');
        // Kedai boleh pilih untuk tak menunjukkannya.
        $d = ['slug' => 'kedai-a', 'cod' => 1, 'deliver' => 1, 'pickup' => 1];
        $this->actingAs($s->admin->fresh())->put('/shopfront', $d + ['hours' => 1])->assertSessionHasNoErrors();
        $this->get($s->u)->assertSee('p-waktu');
        $this->put('/shopfront', $d)->assertSessionHasNoErrors();
        $this->get($s->u)->assertOk()->assertDontSee('p-waktu');
        $h = Hours::of($s->team->fresh());
        $this->assertSame([true, false, 2], [$h->on, $h->shop, count($h->off)]);
    }

    public function test_kedai_tutup(): void
    {
        $s = $this->kedai();
        $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasNoErrors();
        $o = Order::sole();
        $s->f->update(['open' => false]);
        $this->get($s->u)->assertNotFound()->assertSee('ditutup buat masa ini')->assertDontSee('Sambal A');
        $this->post("$s->u/checkout", $this->isi($s))->assertNotFound();
        $this->postJson("$s->u/cart", ['add' => [$s->p->id => 1]])->assertNotFound();
        $this->postJson("$s->u/code", ['code' => 'X'])->assertNotFound();
        // Order lama masih boleh dilihat.
        $this->get("$s->u/orders/$o->number/".$o->slip())->assertOk();
        // Staf kedai boleh lihat dulu sebelum buka, orang kedai lain tak boleh.
        $this->actingAs($s->admin)->get($s->u)->assertOk()->assertSee('Hanya kau dan staf');
        $this->post("$s->u/checkout", $this->isi($s))->assertNotFound();
        $lain = $this->shop('B');
        $this->actingAs($lain->admin)->get($s->u)->assertNotFound();
    }

    public function test_pelanggan_yang_dah_ada_tak_diubah_oleh_pembeli(): void
    {
        $s = $this->kedai();
        $c = Customer::create(['name' => 'Nama Asal', 'phone' => '60198765432', 'address' => 'Alamat asal', 'email' => 'asal@contoh.test']);
        $this->post("$s->u/checkout", $this->isi($s, ['email' => 'lain@contoh.test']))->assertSessionHasNoErrors();
        $this->assertSame(['Nama Asal', 'Alamat asal', 'asal@contoh.test'], array_values($c->fresh()->only(['name', 'address', 'email'])));
        $this->assertSame([$c->id, 'Pembeli Baru'], [Order::sole()->customer_id, Order::sole()->name]);
    }

    public function test_ambil_sendiri_dan_tekan_dua_kali(): void
    {
        $s = $this->kedai();
        $d = $this->isi($s, ['courier' => 'self', 'address' => 'Tak perlu', 'postcode' => '', 'city' => '', 'state' => '', 'expected' => 3780]);
        $a = $this->post("$s->u/checkout", $d)->assertSessionHasNoErrors();
        $b = $this->post("$s->u/checkout", $d);
        $this->assertSame($a->headers->get('Location'), $b->headers->get('Location'));
        $o = Order::sole();
        $this->assertSame(['self', 0, 3780, null, null], [$o->courier, $o->shipping, $o->total, $o->address, $o->hold]);
        $this->get($a->headers->get('Location'))->assertSee('1, Jalan Kedai');
        $s->f->update(['pickup' => false]);
        $this->post("$s->u/checkout", ['token' => Str::random(40)] + $d)->assertSessionHasErrors('courier');
        // Penghantaran perlukan alamat penuh.
        $this->post("$s->u/checkout", $this->isi($s, ['address' => '', 'postcode' => '1', 'state' => 'Mana-mana']))->assertSessionHasErrors(['address', 'postcode', 'state']);
        // Bot yang mengisi medan tersembunyi.
        $this->post("$s->u/checkout", $this->isi($s, ['website' => 'http://spam.test']))->assertRedirect($s->u);
        $this->assertSame(1, Order::count());
    }

    public function test_courier_untuk_penghantaran_bukan_ambil_sendiri(): void
    {
        $s = $this->kedai();
        CourierRule::query()->delete();
        AutoDesk::save($s->team, 'courier', 'self');
        $this->postJson("$s->u/shipping", ['qty' => [$s->p->id => 1], 'state' => 'Johor', 'pay' => 'cod'])->assertJson(['fee' => 800]);
        $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasNoErrors();
        $this->assertSame('jt', Order::sole()->courier);
    }

    public function test_resit_pindahan_bank(): void
    {
        Storage::fake('local');
        $s = $this->kedai();
        $u = $this->post("$s->u/checkout", $this->isi($s, ['pay' => 'bank']))->headers->get('Location');
        $o = Order::sole();
        $this->assertSame('unpaid', $o->hold);
        $this->get($u)->assertSee('1234567890')->assertSee('sila bayar sekarang');
        $this->post($u, [])->assertSessionHasErrors('photo');
        $this->post($u, ['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->post($u, ['photo' => UploadedFile::fake()->image('a.jpg', 300, 500)])->assertSessionHasNoErrors()->assertRedirect($u);
        $lama = $o->fresh()->proof;
        Storage::disk('local')->assertExists("photos/$lama");
        $this->get($u)->assertSee('sedang semak bayaran');
        // Pembeli dah buat bahagiannya, jadi order tak dibatalkan sendiri walau kedai lambat sahkan.
        AutoDesk::save($s->team, 'cancel', ['on' => true, 'days' => 1]);
        $this->get($u)->assertDontSee('dibatalkan secara automatik');
        $this->travel(5)->days();
        $this->in($s->team);
        $this->assertSame([0, 'new'], [AutoDesk::expire($s->team->fresh()), $o->fresh()->status]);
        $o->fresh()->update(['proof' => null]);
        $this->get($u)->assertSee('dibatalkan secara automatik');
        $this->assertSame(1, AutoDesk::unpaid(1)->count());
        $o->fresh()->update(['proof' => $lama]);
        $this->travelBack();
        $this->post($u, ['photo' => UploadedFile::fake()->image('b.jpg', 300, 500)])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing("photos/$lama");
        $baru = $o->fresh()->proof;
        // Resit tak boleh dibuka melalui kedai, hanya oleh staf kedai tu.
        $this->get("$s->u/photos/".basename($baru))->assertNotFound();
        $this->get("/photos/$baru")->assertRedirect('/login');
        $this->actingAs($s->sales)->get("/orders/$o->id")->assertSee('Resit daripada pembeli');
        $this->get("/photos/$baru")->assertOk();
        $this->get('/orders?tab=hold')->assertOk()->assertSee('Resit dihantar');
        $this->post("/orders/$o->id/paid");
        $this->post($u, ['photo' => UploadedFile::fake()->image('c.jpg')])->assertSessionHasErrors('photo');
        $this->assertSame($baru, $o->fresh()->proof);
        $this->get($u)->assertDontSee('1234567890');
    }

    public function test_gambar_kedai_hanya_untuk_produk_yang_ditunjukkan(): void
    {
        Storage::fake('local');
        $s = $this->kedai();
        $this->in($s->team);
        $s->p->update(['photo' => Photos::store(UploadedFile::fake()->image('p.jpg', 50, 50))]);
        $muka = Photos::store(UploadedFile::fake()->image('s.jpg', 50, 50));
        $s->admin->update(['photo' => $muka]);
        $this->get("$s->u/photos/".basename($s->p->photo))->assertOk()->assertHeader('Cache-Control', 'max-age=604800, public');
        $this->get("$s->u/photos/".basename($muka))->assertNotFound();
        $s->p->update(['shop' => false]);
        $this->get("$s->u/photos/".basename($s->p->photo))->assertNotFound();
    }

    public function test_tetapan_kedai(): void
    {
        Storage::fake('local');
        $s = $this->shop();
        $lain = $this->kedai('B');
        $this->actingAs($s->sales)->get('/shopfront')->assertForbidden();
        $this->actingAs($s->admin)->get('/shopfront')->assertOk()->assertSee('value="kedai-a"', false);
        $this->post('/shopfront', ['open' => 1])->assertNotFound();
        $d = ['slug' => 'Kedai-Saya', 'cod' => 1, 'deliver' => 1, 'intro' => 'Selamat datang'];
        $this->put('/shopfront', ['slug' => 'kedai-b'] + $d)->assertSessionHasErrors('slug');
        $this->put('/shopfront', ['slug' => 'ada ruang'] + $d)->assertSessionHasErrors('slug');
        $this->put('/shopfront', ['bank' => 1] + $d)->assertSessionHasErrors(['bank_name', 'bank_account', 'bank_holder']);
        $this->put('/shopfront', ['banner' => UploadedFile::fake()->image('b.jpg', 900, 300)] + $d)->assertSessionHasNoErrors();
        $this->in($s->team);
        $f = Shopfront::sole();
        $this->assertSame(['kedai-saya', false, true, false], [$f->slug, $f->open, $f->cod, $f->pickup]);
        $this->post('/shopfront', ['open' => 1])->assertSessionHasNoErrors();
        $this->get('/s/kedai-saya')->assertOk()->assertSee('Selamat datang')->assertSee(basename($f->banner));
        $this->get('/s/kedai-saya/photos/'.basename($f->banner))->assertOk();
        // Tetapan yang tak boleh terima order menutup kedai.
        $this->put('/shopfront', ['cod' => 0] + $d)->assertSessionHasErrors('open');
        $this->assertFalse($f->fresh()->open);
        $this->post('/shopfront', ['open' => 1])->assertSessionHasErrors('open');
        $this->get('/shopfront/poster')->assertOk()->assertSee('kedai-saya');
    }

    public function test_pilih_produk_untuk_kedai(): void
    {
        $s = $this->kedai();
        $lain = $this->shop('B');
        $this->actingAs($s->admin)->get('/shopfront/products')->assertOk()->assertSee('Sambal A')->assertDontSee('Sambal B');
        $u = "/shopfront/products/{$s->p->id}";
        $this->put($u, ['flip' => 1]);
        $this->assertFalse($s->p->fresh()->shop);
        $this->put($u, ['category' => ' Sambal  pedas ', 'about' => 'Sedap']);
        $this->assertSame(['Sambal pedas', 'Sedap', false], [$s->p->fresh()->category, $s->p->fresh()->about, $s->p->fresh()->shop]);
        $this->put('/shopfront/products', ['shop' => 1]);
        $this->assertTrue($s->p->fresh()->shop);
        $this->put("/shopfront/products/{$lain->p->id}", ['flip' => 1])->assertNotFound();
        $this->in($lain->team);
        $this->assertTrue($lain->p->fresh()->shop);
        // Simpan produk dari halaman Produk tak mengubah apa yang tak dihantar.
        $this->actingAs($s->admin)->put("/products/{$s->p->id}", ['name' => 'Sambal A', 'sku' => 'SG-240', 'price' => '18.90', 'active' => 1])->assertSessionHasNoErrors();
        $this->assertSame([true, 'Sambal pedas'], [$s->p->fresh()->shop, $s->p->fresh()->category]);
        $this->put("/products/{$s->p->id}", ['name' => 'Sambal A', 'sku' => 'SG-240', 'price' => '18.90', 'active' => 1, 'shop' => 0, 'category' => ''])->assertSessionHasNoErrors();
        $this->assertSame([false, null], [$s->p->fresh()->shop, $s->p->fresh()->category]);
    }

    public function test_carian_dan_kategori(): void
    {
        $s = $this->kedai();
        $s->p->update(['category' => 'Sambal']);
        Product::create(['name' => 'Kuih Bangkit', 'sku' => 'KB', 'price' => 900, 'category' => 'Kuih']);
        $this->get("$s->u?category=Kuih")->assertSee('Kuih Bangkit')->assertDontSee('Sambal A');
        $this->get("$s->u?search=sambal")->assertSee('Sambal A')->assertDontSee('Kuih Bangkit');
        // SKU ialah kod dalaman kedai.
        $this->get("$s->u?search=SG-240")->assertDontSee('Sambal A')->assertSee('Tak ada produk yang sepadan.');
        $this->get("$s->u?search[]=x&category[]=y")->assertOk();
    }

    public function test_had_order_untuk_satu_nombor(): void
    {
        $s = $this->kedai(stok: 100);
        $n = 0;
        foreach (range(1, 14) as $i) {
            $n += $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])->post("$s->u/checkout", $this->isi($s))->getStatusCode() === 429 ? 1 : 0;
        }
        $this->assertSame([4, 10], [$n, Order::count()]);
    }

    public function test_email_order_ada_pautan_ke_halaman_order(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['mail.default' => 'array']);
        $s = $this->kedai();
        $s->team->update(['settings' => $s->team->fresh()->settings + ['messages' => ['lang' => 'ms', 'on' => ['received' => ['mail' => true]]]]]);
        $this->post("$s->u/checkout", $this->isi($s, ['email' => 'pembeli@contoh.test']))->assertSessionHasNoErrors();
        $this->in($s->team);
        $o = Order::sole();
        $m = app('mailer')->getSymfonyTransport()->messages();
        if ($m->isEmpty()) {
            BuyerDesk::flush(5);
            $m = app('mailer')->getSymfonyTransport()->messages();
        }
        $isi = $m->sole()->getOriginalMessage();
        $this->assertStringContainsString(ShopDesk::link($o), $isi->getHtmlBody());
        $this->assertStringContainsString(ShopDesk::link($o), $isi->getTextBody());
    }

    public function test_order_yang_menunggu_stok_tetap_menempah_unitnya(): void
    {
        $s = $this->kedai(stok: 1);
        $w = StockDesk::add(['name' => 'Kedua']);
        OrderDesk::adjust($s->p, 1, false, $s->admin, null, $w->id);
        $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasNoErrors();
        // Dua unit sahaja yang wujud, dan kedua-duanya dah dijanjikan.
        $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasErrors('qty');
        $this->assertSame(1, Order::count());
        $this->get($s->u)->assertSee('Habis');
        OrderDesk::cancel(Order::sole(), $s->admin, 'x');
        $this->post("$s->u/checkout", $this->isi($s))->assertSessionHasNoErrors();
    }

    public function test_order_yang_ditampung_diskaun_sepenuhnya_dikira_berbayar(): void
    {
        $s = $this->kedai();
        Coupon::create(['code' => 'PERCUMA', 'off_kind' => 'rm', 'off_value' => 3780, 'min_spend' => 0, 'starts_on' => today()]);
        $this->post("$s->u/checkout", $this->isi($s, ['courier' => 'self', 'pay' => 'bank', 'coupon' => 'PERCUMA', 'expected' => 0]))->assertSessionHasNoErrors();
        $o = Order::sole();
        $this->assertSame([0, 'paid', null], [$o->total, $o->pay, $o->hold]);
        $this->assertNotNull($o->paid_at);
    }

    public function test_tanda_order_import_tak_boleh_diteka(): void
    {
        $s = $this->kedai();
        $o = $this->order($s, 1, ['token' => $t = 'x:'.sha1('ra101|1')]);
        $r = $this->post("$s->u/checkout", $this->isi($s, ['token' => $t, 'expected' => 0]))->assertSessionHasErrors('token');
        $this->assertStringNotContainsString($o->slip(), (string) $r->headers->get('Location'));
    }
}
