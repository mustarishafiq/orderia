<?php

namespace App\Support\Courier;

/** Mesejnya selamat ditunjuk kepada staf. */
class CourierError extends \RuntimeException
{
    /**
     * $unsure bermaksud permintaan mungkin dah sampai, cuma jawapannya tak diterima.
     * $blocked bermaksud permintaan ni sendiri tak dilayan, jadi ia tak kata apa-apa tentang permintaan yang sebelumnya.
     */
    public function __construct(string $message, public bool $unsure = false, public bool $blocked = false)
    {
        parent::__construct($message);
    }
}
