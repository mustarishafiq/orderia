<?php

namespace App\Support\Courier;

/** Mesejnya selamat ditunjuk kepada staf. */
class CourierError extends \RuntimeException
{
    /** $unsure bermaksud permintaan mungkin dah sampai, cuma jawapannya tak diterima. */
    public function __construct(string $message, public bool $unsure = false)
    {
        parent::__construct($message);
    }
}
