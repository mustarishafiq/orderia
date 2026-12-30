<?php

namespace App\Support\Pay;

use Illuminate\Support\Carbon;

/**
 * Keadaan satu bil, seperti yang Billplz atau CHIP sendiri kata.
 *
 * paid: duit dah masuk. busy: bank masih memproses. shut: tak boleh dibayar lagi. failed: cubaan terakhir tak berjaya.
 * amount dan test kosong bermaksud berita ni tak menyebutnya.
 */
final readonly class Fact
{
    public function __construct(public string $ref, public bool $paid = false, public bool $busy = false, public bool $shut = false, public bool $failed = false,
        public ?int $amount = null, public ?bool $test = null, public ?string $method = null, public ?Carbon $at = null) {}

    public static function time(mixed $t): ?Carbon
    {
        try {
            return match (true) {
                is_int($t) && $t > 0 => Carbon::createFromTimestamp($t, config('app.timezone')),
                is_string($t) && $t !== '' => Carbon::parse($t)->setTimezone(config('app.timezone')),
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }
    }
}
