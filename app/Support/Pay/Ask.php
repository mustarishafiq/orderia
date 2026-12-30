<?php

namespace App\Support\Pay;

use Illuminate\Support\Carbon;

/** Apa yang diminta daripada penyedia bayaran: satu jumlah, daripada satu orang. */
final readonly class Ask
{
    /** @param string $demo alamat halaman bank contoh */
    public function __construct(public int $id, public int $amount, public string $title, public string $detail, public string $code, public string $name, public ?string $email, public ?string $phone,
        public string $back, public string $cancel, public string $demo, public ?string $hook = null, public ?Carbon $until = null) {}
}
