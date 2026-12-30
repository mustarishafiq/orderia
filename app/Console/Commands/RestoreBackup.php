<?php

namespace App\Console\Commands;

use App\Support\BackupDesk;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/** Pulihkan daripada salinan. Database sekarang dialih ke tepi, tak pernah dipadam. */
class RestoreBackup extends Command
{
    protected $signature = 'orderia:restore {file? : Name or path of the zip. Leave empty to see what there is} {--yes : Do not ask first}';

    protected $description = 'Put back the database and photos from a backup';

    public function handle(): int
    {
        if (! $this->argument('file')) {
            return $this->list();
        }
        $db = config('database.connections.'.config('database.default').'.database');
        if (config('database.connections.'.config('database.default').'.driver') !== 'sqlite') {
            return $this->no(BackupDesk::why('driver'));
        }
        $got = null;
        $new = $db.'.new-'.Str::random(8);
        try {
            $file = $this->find($this->argument('file'), $got);
            $z = new ZipArchive;
            if (! $file || $z->open($file, ZipArchive::RDONLY) !== true) {
                return $this->no('This backup cannot be found or opened.');
            }
            if (($z->statName('about.json')['encryption_method'] ?? 0) !== ZipArchive::EM_NONE) {
                $z->setPassword((string) (config('orderia.backup.password') ?: $this->secret('Backup password')));
            }
            $about = json_decode((string) @$z->getFromName('about.json'), true);
            if (($about['app'] ?? null) !== 'orderia') {
                return $this->no('Wrong password, or this is not an Orderia backup.');
            }
            $in = $z->getStream('database.sqlite');
            $out = fopen($new, 'wb');
            $ok = $in && $out && stream_copy_to_stream($in, $out) !== false;
            $out && fclose($out);
            if (! $ok || ! $this->sound($new)) {
                return $this->no('The database in this backup is damaged. Nothing was changed.');
            }
            $this->line("Made {$about['made']}, {$about['orders']} orders, {$about['photos']} photos.");
            hash_equals($about['key'], BackupDesk::key()) || $this->warn('APP_KEY is different from when this was made. Marketplace, WhatsApp, courier and payment connections and two-step login will not work until the old APP_KEY is back in .env.');
            if (! $this->option('yes') && ! $this->confirm('Replace everything now in the system with this backup?')) {
                $this->line('Nothing was changed.');

                return self::SUCCESS;
            }

            return $this->swap($z, $new, $db);
        } finally {
            foreach (array_filter([$got, ...glob($new.'*')]) as $f) {
                @unlink($f);
            }
        }
    }

    private function swap(ZipArchive $z, string $new, string $db): int
    {
        $down = app()->isDownForMaintenance();
        $down || Artisan::call('down', ['--retry' => 30]);
        DB::purge();
        $old = null;
        if (is_file($db)) {
            $old = $db.'.before-'.now()->format('Ymd-His');
            // Pemilik fail dikekalkan, supaya web server masih boleh menulis walaupun arahan ni dijalankan oleh root.
            @chmod($new, fileperms($db) & 0777);
            @chown($new, fileowner($db));
            @chgrp($new, filegroup($db));
            foreach (['', '-wal', '-shm'] as $x) {
                is_file($db.$x) && rename($db.$x, $old.$x);
            }
        }
        rename($new, $db);
        $n = 0;
        $disk = Storage::disk('local');
        for ($i = 0; $i < $z->numFiles; $i++) {
            $name = $z->getNameIndex($i);
            // Hanya nama gambar yang sah, jadi zip yang diubah tak boleh menulis di tempat lain.
            if (preg_match(BackupDesk::PHOTO, $name) && ! $disk->exists($name) && ($s = $z->getStream($name))) {
                $disk->writeStream($name, $s);
                $n++;
            }
        }
        $z->close();
        try {
            Artisan::call('migrate', ['--force' => true]);
        } catch (\Throwable $e) {
            $this->error('The backup is in place but could not be updated to this version: '.$e->getMessage());
            $this->line("The system stays in maintenance mode. The database from before is $old");

            return self::FAILURE;
        }
        $down || Artisan::call('up');
        $this->info("Restored, with $n missing photos put back. Everyone has to log in again.");
        $old && $this->line("The database from before is kept at $old");

        return self::SUCCESS;
    }

    private function sound(string $f): bool
    {
        try {
            return BackupDesk::sound(BackupDesk::open($f));
        } catch (\PDOException) {
            return false;
        }
    }

    /** Dibaca daripada folder, bukan database, sebab database mungkin dah tiada. */
    private function list(): int
    {
        $here = array_map('basename', glob(BackupDesk::dir().'/orderia-*.zip'));
        $away = BackupDesk::away() ? array_filter(BackupDesk::away()->files(), fn ($f) => preg_match(BackupDesk::FILE, $f)) : [];
        $all = array_unique([...$here, ...$away]);
        rsort($all);
        $all ? $this->table(['Backup', 'This server', 'Other storage'], array_map(fn ($f) => [$f, in_array($f, $here, true) ? 'yes' : '', in_array($f, $away, true) ? 'yes' : ''], $all)) : $this->line('No backups yet. Run php artisan orderia:backup');

        return self::SUCCESS;
    }

    private function find(string $f, ?string &$got): ?string
    {
        foreach ([$f, BackupDesk::dir().'/'.basename($f)] as $p) {
            if (is_file($p)) {
                return $p;
            }
        }
        if (! ($d = BackupDesk::away()) || ! preg_match(BackupDesk::FILE, $f) || ! $d->exists($f)) {
            return null;
        }
        $this->line('Fetching it from the other storage.');
        $got = BackupDesk::dir().'/.ambil-'.Str::random(8);
        $out = fopen($got, 'wb');
        stream_copy_to_stream($d->readStream($f), $out);
        fclose($out);

        return $got;
    }

    private function no(string $why): int
    {
        $this->error($why);

        return self::FAILURE;
    }
}
