<?php

namespace App\Support\Invoice;

use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Jawapan contoh. Tiada apa yang keluar dari server ni. */
class MyInvoisDemo extends MyInvois
{
    public function check(): void {}

    public function matches(string $tin, string $type, string $no): bool
    {
        return true;
    }

    public function submit(array $docs): array
    {
        return ['uid' => 'DEMO'.Str::upper(Str::random(20)), 'ok' => collect($docs)->mapWithKeys(fn ($d) => [$d['number'] => Str::upper(Str::random(26))])->all(), 'bad' => []];
    }

    public function status(string $uid): array
    {
        return Invoice::where('submission_uid', $uid)->get()->mapWithKeys(fn ($i) => [$i->uuid => ['status' => 'valid', 'long' => Str::random(40), 'at' => now()]])->all();
    }

    public function why(string $uuid): array
    {
        return ['en' => '', 'ms' => ''];
    }

    public function find(string $number, Carbon $since): ?array
    {
        return null;
    }

    public function cancel(string $uuid, string $why): void {}
}
