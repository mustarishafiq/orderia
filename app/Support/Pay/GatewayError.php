<?php

namespace App\Support\Pay;

/** Mesejnya selamat ditunjuk kepada staf, bukan kepada pembeli. $dead bermaksud kunci akaun ditolak. */
class GatewayError extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $dead = false, public readonly bool $gone = false)
    {
        parent::__construct($message);
    }
}
