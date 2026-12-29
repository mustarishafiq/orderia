<?php

namespace App\Support\Message;

/** $retry: selamat dicuba lagi, sebab mesej pasti belum diterima. $dead: sambungan kedai ditolak. */
class SendFailed extends \RuntimeException
{
    public function __construct(string $why, public readonly bool $retry = false, public readonly bool $dead = false)
    {
        parent::__construct($why);
    }
}
