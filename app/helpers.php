<?php

use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/** Sen kepada RM. rm(1250) jadi RM12.50. */
function rm(int $sen): string
{
    return ($sen < 0 ? '-' : '').'RM'.number_format(abs($sen) / 100, 2);
}

/** Duit yang ditaip orang kepada sen, tanpa ralat titik perpuluhan. */
function sen(string|int|float|null $rm): int
{
    return (int) round((float) str_replace([',', ' ', 'RM'], '', (string) $rm) * 100);
}

/** Puncak paksi graf. Sentiasa boleh dibahagi empat, supaya tak keluar 2.5 order. */
function paksi(float $v): float
{
    if ($v <= 12) {
        return $v <= 4 ? 4 : ($v <= 8 ? 8 : 12);
    }
    $e = 10 ** floor(log10($v));
    foreach ([1.2, 1.6, 2, 4, 6, 8, 12] as $m) {
        if ($v <= $m * $e) {
            break;
        }
    }

    return $m * $e;
}

function tarikh(CarbonInterface $d): string
{
    $f = $d->year === today()->year || abs(today()->diffInDays($d)) < 60 ? 'j M' : 'j M Y';

    return $d->copy()->locale(app()->getLocale())->translatedFormat($f);
}

function bila(CarbonInterface $t): string
{
    return tarikh($t).', '.$t->format('H:i');
}

/** Simpan satu bentuk sahaja: 60123456789. */
function telefon(?string $p): string
{
    $n = preg_replace('/\D/', '', (string) $p);

    return str_starts_with($n, '0') ? '6'.$n : $n;
}

/** Untuk dibaca: 012-345 6789. */
function nomborTelefon(?string $n): string
{
    return preg_match('/^60(1\d)(\d{3,4})(\d{4})$/', (string) $n, $m) ? "0$m[1]-$m[2] $m[3]" : (str_starts_with((string) $n, '60') ? substr($n, 1) : (string) $n);
}

function inisial(string $name): string
{
    return Str::of($name)->squish()->explode(' ')->take(2)->map(fn ($w) => Str::upper(Str::substr($w, 0, 1)))->implode('');
}

/** Gambar muat naik hanya boleh dibuka oleh syarikat yang memilikinya. */
function gambar(?string $path): ?string
{
    return $path ? route('photo', $path) : null;
}
