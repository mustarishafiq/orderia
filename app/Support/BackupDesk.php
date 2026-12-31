<?php

namespace App\Support;

use App\Models\Backup;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Salinan penuh sistem: database dan semua gambar dalam satu zip.
 *
 * Setiap zip dibaca semula sebelum dikira siap, sebab salinan yang rosak lebih teruk daripada
 * tiada salinan. APP_KEY tak dimasukkan: tanpanya rahsia dalam database kekal tak boleh dibaca.
 */
class BackupDesk
{
    public const FILE = '/^orderia-\d{8}-\d{6}\.zip$/';

    public const PHOTO = '#^(photos/\d+/[A-Za-z0-9]+\.webp|chats/\d+/[A-Za-z0-9]+\.[a-z0-9]{2,4})$#';

    /** Jam tanpa salinan baru sebelum dikira lewat. */
    private const LATE = 36;

    /** Data sementara yang tak patut hidup semula, terutamanya sesi orang yang sedang masuk. */
    private const SKIP = ['sessions', 'cache', 'cache_locks', 'password_reset_tokens'];

    public static function dir(): string
    {
        $d = rtrim(config('orderia.backup.path') ?: storage_path('app/backups'), '/');
        is_dir($d) || File::makeDirectory($d, 0700, true);

        return $d;
    }

    /** Tempat di luar server ni, kalau ditetapkan. */
    public static function away(): ?Filesystem
    {
        return config('filesystems.disks.offsite.bucket') ? Storage::disk('offsite') : null;
    }

    /** Rekod dibuat dulu, supaya halaman boleh tunjuk ia sedang berjalan. */
    public static function start(?User $by = null): ?Backup
    {
        return Cache::lock('backup:start', 10)->get(function () use ($by) {
            // Proses yang mati di tengah jalan tak akan menutup rekodnya sendiri.
            Backup::where('status', 'running')->where('created_at', '<', now()->subHours(3))->get()->each(fn ($b) => $b->update(['status' => 'failed', 'error' => 'stopped', 'done_at' => now()]));

            return Backup::where('status', 'running')->exists() ? null : Backup::create(['user_id' => $by?->id, 'status' => 'running']);
        }) ?: null;
    }

    public static function run(Backup $b): Backup
    {
        if ($b->status !== 'running') {
            return $b;
        }
        set_time_limit(0);
        ignore_user_abort(true);
        $tmp = null;
        try {
            $dir = self::dir();
            $tmp = $dir.'/.kerja-'.Str::random(12);
            $file = 'orderia-'.now()->format('Ymd-His').'.zip';
            is_file("$dir/$file") && throw new RuntimeException('exists');
            $facts = self::make($tmp, "$dir/$file");
            $b->update(['status' => 'ok', 'file' => $file, 'size' => filesize("$dir/$file"), 'done_at' => now()] + $facts);
        } catch (\Throwable $e) {
            report($e);
            $b->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 280), 'done_at' => now()]);
        } finally {
            foreach ($tmp ? glob("$tmp*") : [] as $f) {
                @unlink($f);
            }
        }
        if ($b->status === 'ok') {
            self::copy($b);
            self::prune();
        }

        return $b;
    }

    private static function make(string $tmp, string $to): array
    {
        $db = self::database();
        $photos = self::photos();
        $need = filesize($db) * 2 + array_sum(array_map('filesize', $photos)) + 20 * 1048576;
        $free = @disk_free_space(dirname($to));
        $free !== false && $free < $need && throw new RuntimeException('space');

        // Salinan yang konsisten walaupun order sedang masuk. Sambungan sendiri, sebab VACUUM tak boleh dalam transaksi.
        $pdo = self::open($db);
        $pdo->exec('vacuum into '.$pdo->quote("$tmp.sqlite"));
        $pdo = null;
        @chmod("$tmp.sqlite", 0600);
        $pdo = self::open("$tmp.sqlite");
        $pdo->exec('pragma journal_mode = delete');
        $has = $pdo->query("select name from sqlite_master where type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (array_intersect(self::SKIP, $has) as $t) {
            $pdo->exec("delete from $t");
        }
        $pdo->exec("delete from backups where status = 'running'");
        self::sound($pdo) || throw new RuntimeException('damaged');
        $orders = (int) $pdo->query('select count(*) from orders')->fetchColumn();
        $last = $pdo->query('select migration from migrations order by id desc limit 1')->fetchColumn();
        $pdo = null;

        $lock = (string) config('orderia.backup.password');
        for ($try = 1; ; $try++) {
            $zip = new ZipArchive;
            $zip->open("$tmp.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || throw new RuntimeException('zip');
            $lock !== '' && $zip->setPassword($lock);
            $zip->addFile("$tmp.sqlite", 'database.sqlite');
            $zip->setCompressionName('database.sqlite', ZipArchive::CM_DEFLATE, 6);
            foreach ($photos as $name => $path) {
                $zip->addFile($path, $name);
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            }
            $zip->addFromString('about.json', json_encode(['app' => 'orderia', 'made' => now()->toIso8601String(), 'orders' => $orders, 'photos' => count($photos), 'migration' => $last, 'key' => self::key()], JSON_PRETTY_PRINT));
            for ($i = 0; $lock !== '' && $i < $zip->numFiles; $i++) {
                $zip->setEncryptionIndex($i, ZipArchive::EM_AES_256);
            }
            if (@$zip->close()) {
                break;
            }
            // Gambar mungkin baru dipadam oleh kedai semasa zip ditulis.
            $try < 3 || throw new RuntimeException('zip');
            $photos = self::photos();
        }
        @chmod("$tmp.zip", 0600);
        self::check("$tmp.zip", "$tmp.sqlite", count($photos) + 2, $lock);
        rename("$tmp.zip", $to) || throw new RuntimeException('zip');

        return ['orders' => $orders, 'photos' => count($photos), 'locked' => $lock !== ''];
    }

    /** Baca semula zip dan banding database di dalamnya, bait demi bait. */
    private static function check(string $zip, string $db, int $files, string $lock): void
    {
        $z = new ZipArchive;
        $z->open($zip, ZipArchive::RDONLY | ZipArchive::CHECKCONS) === true && $z->numFiles === $files || throw new RuntimeException('damaged');
        $lock !== '' && $z->setPassword($lock);
        $in = $z->getStream('database.sqlite') ?: throw new RuntimeException('damaged');
        $h = hash_init('sha256');
        hash_update_stream($h, $in);
        fclose($in);
        $z->close();
        hash_equals(hash_file('sha256', $db), hash_final($h)) || throw new RuntimeException('damaged');
    }

    public static function database(): string
    {
        $c = config('database.connections.'.config('database.default'));
        ($c['driver'] ?? '') === 'sqlite' && is_file($c['database']) || throw new RuntimeException('driver');

        return $c['database'];
    }

    public static function open(string $file): PDO
    {
        $p = new PDO("sqlite:$file", options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $p->exec('pragma busy_timeout = 60000');

        return $p;
    }

    public static function sound(PDO $p): bool
    {
        return $p->query('pragma integrity_check')->fetchColumn() === 'ok';
    }

    /** Untuk mengesan APP_KEY yang berlainan semasa memulihkan, tanpa mendedahkannya. */
    public static function key(): string
    {
        return hash_hmac('sha256', 'orderia-backup', (string) config('app.key'));
    }

    /** @return array<string,string> nama dalam zip => fail */
    private static function photos(): array
    {
        clearstatcache();
        $out = [];
        // Gambar, dan fail yang pembeli hantar melalui WhatsApp.
        foreach ([...Storage::disk('local')->allFiles('photos'), ...Storage::disk('local')->allFiles('chats')] as $f) {
            preg_match(self::PHOTO, $f) && $out[$f] = Storage::disk('local')->path($f);
        }

        return $out;
    }

    public static function copy(Backup $b): void
    {
        if (! ($to = self::away()) || $b->copied_at || ! $b->here()) {
            return;
        }
        $in = fopen($b->path(), 'rb');
        try {
            $to->writeStream($b->file, $in) || throw new RuntimeException('Upload failed');
            $to->size($b->file) === (int) $b->size || throw new RuntimeException('The uploaded file has a different size');
            $b->update(['copied_at' => now(), 'copy_error' => null]);
        } catch (\Throwable $e) {
            report($e);
            $b->update(['copy_error' => Str::limit($e->getMessage(), 280)]);
        } finally {
            is_resource($in) && fclose($in);
        }
    }

    /** Simpan semua dari beberapa hari lepas, kemudian satu untuk setiap minggu. */
    public static function prune(): void
    {
        $c = config('orderia.backup');
        $day = today()->subDays(max(1, $c['days']) - 1);
        $week = $day->copy()->subWeeks(max(0, $c['weeks']));
        $seen = [];
        foreach (Backup::where('status', 'ok')->orderByDesc('id')->get() as $i => $b) {
            $w = $b->created_at->format('o-W');
            if ($i === 0 || $b->created_at >= $day || ($b->created_at >= $week && ! isset($seen[$w]))) {
                $b->created_at < $day && $seen[$w] = true;

                continue;
            }
            try {
                $b->copied_at && self::away()?->delete($b->file);
                $b->here() && unlink($b->path());
                $b->delete();
            } catch (\Throwable $e) {
                // Dicuba lagi esok.
                report($e);
            }
        }
        Backup::where('status', 'failed')->where('created_at', '<', now()->subDays(14))->delete();
    }

    public static function last(): ?Backup
    {
        return Backup::where('status', 'ok')->latest('id')->first();
    }

    /** Apa yang tak kena sekarang: failed, late atau copy. @return array{string,Backup|null}|null */
    public static function trouble(): ?array
    {
        $ok = self::last();
        $x = Backup::where('status', 'failed')->latest('id')->first();
        if ($x && $x->id > (int) $ok?->id) {
            return ['failed', $x];
        }
        $since = $ok?->done_at ?? User::min('created_at');
        if ($since && now()->subHours(self::LATE)->gt($since)) {
            return ['late', $ok];
        }

        return $ok?->copy_error ? ['copy', $ok] : null;
    }

    public static function why(?string $e): string
    {
        return ['space' => __('The disk is almost full. Free some space, then try again.'), 'damaged' => __('The copy did not match the original, so it was thrown away. Try again.'), 'driver' => __('Automatic backup only works with SQLite. Use the backup tool of your database.'),
            'stopped' => __('It stopped halfway. The server may have restarted.')][$e] ?? __('Something went wrong. The details are in the server log.');
    }
}
