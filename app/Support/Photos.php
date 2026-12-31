<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Photos
{
    public const RULES = ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:15360', 'dimensions:max_width=9000,max_height=9000'];

    /** Lukis semula gambar supaya data lokasi EXIF dan kandungan lain tidak ikut tersimpan. */
    public static function store(?UploadedFile $file, int $max = 1280): ?string
    {
        if (! $file) {
            return null;
        }

        return self::keep($file->getContent(), $max) ?? throw ValidationException::withMessages(['photo' => __('This photo cannot be read. Try another one.')]);
    }

    /** Null bermaksud ia bukan gambar yang boleh dibaca. */
    public static function keep(string $data, int $max = 1280): ?string
    {
        ini_set('memory_limit', '768M');
        $size = @getimagesizefromstring($data);
        $img = $size && max($size[0], $size[1]) <= 9000 ? @imagecreatefromstring($data) : false;
        if (! $img) {
            return null;
        }
        $turn = function_exists('exif_read_data') && $size['mime'] === 'image/jpeg'
            ? (@exif_read_data(self::stream($data))['Orientation'] ?? 1) : 1;
        $img = match ($turn) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => $img,
        };
        $w = imagesx($img);
        $h = imagesy($img);
        $r = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $r));
        $nh = max(1, (int) round($h * $r));
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagewebp($out, null, 82);
        $path = app(Tenant::class)->id.'/'.Str::random(32).'.webp';
        Storage::disk('local')->put('photos/'.$path, ob_get_clean());

        return $path;
    }

    private static function stream(string $data): mixed
    {
        $f = fopen('php://memory', 'r+b');
        fwrite($f, $data);
        rewind($f);

        return $f;
    }

    public static function drop(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete('photos/'.$path);
        }
    }

    /** $public untuk gambar kedai online, yang boleh disimpan oleh sesiapa. */
    public static function respond(string $path, bool $public = false)
    {
        abort_unless(preg_match('#^(\d+)/[A-Za-z0-9]+\.webp$#', $path, $m) && (int) $m[1] === app(Tenant::class)->id, 404);
        abort_unless(Storage::disk('local')->exists('photos/'.$path), 404);

        return Storage::disk('local')->response('photos/'.$path, null, [
            'Content-Type' => 'image/webp', 'Cache-Control' => ($public ? 'public' : 'private').', max-age=604800', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
