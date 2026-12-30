<?php

namespace App\Support\Invoice;

/** $retry: pasti belum diterima LHDN, jadi selamat dicuba lagi. $dead: akaun ditolak. $unsure: tak pasti sampai atau tidak. */
class InvoiceError extends \RuntimeException
{
    /** @var array{en:string,ms:string} Disimpan dalam dua bahasa, sebab orang yang membacanya mungkin guna bahasa lain. */
    public readonly array $say;

    /** @param \Closure():string $why */
    public function __construct(\Closure $why, public readonly bool $retry = false, public readonly bool $dead = false, public readonly bool $unsure = false, public readonly ?int $wait = null)
    {
        $now = app()->getLocale();
        $say = [];
        foreach (['en', 'ms'] as $l) {
            app()->setLocale($l);
            $say[$l] = $why();
        }
        app()->setLocale($now);
        $this->say = $say;
        parent::__construct($say[$now] ?? $say['en']);
    }
}
