<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Order;
use App\Models\Team;
use App\Models\User;
use App\Support\BackupDesk;
use App\Support\Bell;
use App\Support\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    private string $dir;

    private object $s;

    /** Backup perlukan fail sebenar, jadi ujian ni guna database sementara dan bukan yang dalam memori. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/orderia-'.Str::random(10);
        File::makeDirectory("$this->dir/storage/framework", 0700, true);
        touch("$this->dir/live.sqlite");
        $this->app->useStoragePath("$this->dir/storage");
        Storage::fake('local');
        config(['database.connections.fail' => ['database' => "$this->dir/live.sqlite"] + config('database.connections.sqlite'), 'database.default' => 'fail',
            'orderia.backup.path' => "$this->dir/backups", 'orderia.backup.password' => null, 'app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
        Artisan::call('migrate', ['--force' => true]);
        $this->s = $this->shop();
        $this->s->admin->forceFill(['operator' => true])->save();
        $this->order($this->s);
        Storage::disk('local')->put('photos/'.$this->s->team->id.'/abc.webp', 'gambar');
    }

    protected function tearDown(): void
    {
        DB::purge('fail');
        config(['database.default' => 'sqlite']);
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function make(): Backup
    {
        return BackupDesk::run(BackupDesk::start())->refresh();
    }

    public function test_salinan_ada_database_dan_gambar_tanpa_sesi(): void
    {
        DB::table('sessions')->insert(['id' => 'x', 'payload' => 'y', 'last_activity' => 1]);
        Storage::disk('local')->put('imports/rahsia.xlsx', 'bukan gambar');
        $b = $this->make();
        $this->assertSame(['ok', 1, 1, false], [$b->status, $b->orders, $b->photos, $b->locked]);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($b->path())), -4));
        $this->assertSame(filesize($b->path()), $b->size);
        $z = new ZipArchive;
        $z->open($b->path());
        $this->assertSame(3, $z->numFiles);
        $this->assertSame('gambar', $z->getFromName('photos/'.$this->s->team->id.'/abc.webp'));
        $this->assertStringNotContainsString(config('app.key'), $z->getFromName('about.json'));
        file_put_contents("$this->dir/out.sqlite", $z->getFromName('database.sqlite'));
        $p = BackupDesk::open("$this->dir/out.sqlite");
        $this->assertSame([1, 0, 0], array_map(fn ($t) => (int) $p->query("select count(*) from $t")->fetchColumn(), ['orders', 'sessions', 'backups']));
        $this->assertSame([], glob("$this->dir/backups/.kerja*"));
        $this->assertSame(1, DB::table('sessions')->count());
    }

    public function test_pulihkan_kembalikan_data_dan_simpan_yang_lama(): void
    {
        $b = $this->make();
        $this->order($this->s);
        Storage::disk('local')->delete('photos/'.$this->s->team->id.'/abc.webp');
        $this->artisan('orderia:restore', ['file' => $b->file])->expectsConfirmation('Replace everything now in the system with this backup?', 'no')->assertSuccessful();
        $this->assertSame(2, DB::table('orders')->count());
        $this->artisan('orderia:restore', ['file' => $b->file, '--yes' => true])->expectsOutputToContain('Restored, with 1 missing photos')->assertSuccessful();
        $this->assertSame(1, DB::table('orders')->count());
        $this->assertFalse(app()->isDownForMaintenance());
        Storage::disk('local')->assertExists('photos/'.$this->s->team->id.'/abc.webp');
        $old = glob("$this->dir/live.sqlite.before-*");
        $this->assertCount(1, array_filter($old, fn ($f) => ! preg_match('/-(wal|shm)$/', $f)));
        $this->assertSame(2, (int) BackupDesk::open($old[0])->query('select count(*) from orders')->fetchColumn());
        $this->assertSame([], glob("$this->dir/live.sqlite.new-*"));
    }

    public function test_kata_laluan_pada_fail(): void
    {
        config(['orderia.backup.password' => 'kunci-backup']);
        $b = $this->make();
        $this->assertTrue($b->locked);
        $z = new ZipArchive;
        $z->open($b->path());
        $this->assertFalse(@$z->getFromName('database.sqlite'));
        config(['orderia.backup.password' => 'salah']);
        $this->artisan('orderia:restore', ['file' => $b->file, '--yes' => true])->expectsOutputToContain('Wrong password')->assertFailed();
        config(['orderia.backup.password' => null]);
        $this->artisan('orderia:restore', ['file' => $b->file, '--yes' => true])->expectsQuestion('Backup password', 'kunci-backup')->assertSuccessful();
    }

    public function test_fail_rosak_atau_nama_pelik_tak_diterima(): void
    {
        $z = new ZipArchive;
        $z->open("$this->dir/jahat.zip", ZipArchive::CREATE);
        $z->addFromString('about.json', json_encode(['app' => 'orderia', 'made' => 'x', 'orders' => 0, 'photos' => 0, 'key' => 'x']));
        $z->addFromString('database.sqlite', 'bukan database');
        $z->addFromString('photos/../../jahat.php', 'x');
        $z->close();
        $this->artisan('orderia:restore', ['file' => "$this->dir/jahat.zip", '--yes' => true])->expectsOutputToContain('Nothing was changed')->assertFailed();
        $this->assertSame(1, DB::table('orders')->count());
        $b = $this->make();
        $z->open($b->path());
        $z->addFromString('photos/../../jahat.php', 'x');
        $z->close();
        $this->artisan('orderia:restore', ['file' => $b->file, '--yes' => true])->assertSuccessful();
        $this->assertSame([], array_filter(File::allFiles($this->dir), fn ($f) => $f->getFilename() === 'jahat.php'));
        $this->artisan('orderia:restore', ['file' => 'tiada.zip'])->assertFailed();
    }

    public function test_salinan_dihantar_ke_tempat_lain_dan_boleh_diambil_semula(): void
    {
        config(['filesystems.disks.offsite.bucket' => 'kedai']);
        Storage::fake('offsite');
        config(['filesystems.disks.offsite.bucket' => 'kedai']);
        $b = $this->make();
        $this->assertNotNull($b->copied_at);
        Storage::disk('offsite')->assertExists($b->file);
        unlink($b->path());
        $this->order($this->s);
        $this->artisan('orderia:restore')->expectsOutputToContain($b->file)->assertSuccessful();
        $this->artisan('orderia:restore', ['file' => $b->file, '--yes' => true])->assertSuccessful();
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_gagal_dicatat_dan_pemilik_diberitahu(): void
    {
        $this->travelTo(now()->addDays(2));
        $this->assertSame('late', BackupDesk::trouble()[0]);
        $b = $this->make();
        $this->assertNull(BackupDesk::trouble());
        config(['orderia.backup.path' => "$this->dir/live.sqlite/x"]);
        $x = $this->make();
        $this->assertSame('failed', $x->status);
        $this->assertSame('failed', BackupDesk::trouble()[0]);
        $has = fn ($u) => Bell::away($u->fresh(), [])->rows()->contains('key', 'backup');
        app(Tenant::class)->id = $this->s->team->id;
        $this->assertTrue($has($this->s->admin));
        $this->s->admin->forceFill(['operator' => false])->save();
        $this->assertFalse($has($this->s->admin));
        $this->assertFileExists("$this->dir/backups/$b->file");
        $this->artisan('orderia:backup')->assertFailed();
    }

    public function test_dua_serentak_tak_bertindih_dan_yang_tergantung_ditutup(): void
    {
        $a = BackupDesk::start();
        $this->assertNull(BackupDesk::start());
        $this->travel(4)->hours();
        $this->assertNotNull(BackupDesk::start());
        $this->assertSame(['failed', 'stopped'], [$a->refresh()->status, $a->error]);
    }

    public function test_yang_lama_dibuang_ikut_hari_dan_minggu(): void
    {
        $this->travelTo('2026-03-01 03:00:00');
        for ($i = 0; $i < 60; $i++) {
            $f = 'orderia-'.now()->format('Ymd-His').'.zip';
            touch(BackupDesk::dir()."/$f");
            Backup::create(['status' => 'ok', 'file' => $f, 'done_at' => now()]);
            $this->travel(1)->days();
        }
        $this->travel(-1)->days();
        BackupDesk::prune();
        $n = Backup::count();
        $this->assertContains($n, [11, 12]);
        $this->assertCount($n, glob("$this->dir/backups/*.zip"));
        // Server yang mati lama tak patut kehilangan salinan terakhirnya.
        $this->travel(1)->years();
        BackupDesk::prune();
        $this->assertSame(1, Backup::count());
    }

    public function test_hanya_pemilik_sistem_boleh_buka_dan_muat_turun(): void
    {
        $b = $this->make();
        $lain = $this->shop('B');
        foreach ([$this->s->sales, $lain->admin] as $u) {
            $this->actingAs($u)->get('/owner/backups')->assertForbidden();
            $this->actingAs($u)->post('/owner/backups')->assertForbidden();
            $this->actingAs($u)->post("/owner/backups/$b->id", ['current' => 'rahsia123'])->assertForbidden();
        }
        $this->actingAs($this->s->admin)->get('/owner/backups')->assertOk()->assertSee(__('Everything is backed up'));
        $this->from('/owner/backups')->post("/owner/backups/$b->id", ['current' => 'salah'])->assertSessionHasErrors('current');
        $this->post("/owner/backups/$b->id", ['current' => ['x']])->assertSessionHasErrors('current');
        $this->post("/owner/backups/$b->id", ['current' => 'rahsia123'])->assertOk()->assertDownload($b->file);
        $this->assertDatabaseHas('activities', ['type' => 'export', 'name' => 'backup']);
    }

    public function test_butang_backup_sekarang(): void
    {
        $this->actingAs($this->s->admin)->post('/owner/backups')->assertRedirect('/owner/backups');
        $b = Backup::sole();
        $this->assertSame(['ok', $this->s->admin->id], [$b->status, $b->user_id]);
        $this->assertSame([Order::withoutGlobalScopes()->count(), 1], [$b->orders, Team::count()]);
        $this->assertSame(3, User::count());
    }
}
