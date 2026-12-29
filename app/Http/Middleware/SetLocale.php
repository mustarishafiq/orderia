<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Pilihan dalam akaun, kemudian pilihan dalam browser ni, kemudian bahasa asal sistem. */
class SetLocale
{
    public const COOKIE = 'bahasa';

    public function handle(Request $r, Closure $next)
    {
        app()->setLocale($r->user()?->locale ?? self::chosen($r) ?? config('app.locale'));

        return $next($r);
    }

    public static function chosen(Request $r): ?string
    {
        $c = $r->cookie(self::COOKIE);

        return is_string($c) && isset(config('app.locales')[$c]) ? $c : null;
    }
}
