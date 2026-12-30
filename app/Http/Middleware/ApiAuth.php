<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\Team;
use App\Support\Sub;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;

/** Sistem luar masuk dengan kunci kedai. Tiada sesi, dan tiada orang yang dianggap log masuk. */
class ApiAuth
{
    public function handle(Request $r, Closure $next)
    {
        app()->setLocale($r->getPreferredLanguage(['en', 'ms']) ?? 'en');
        $k = ApiKey::match($r->bearerToken());
        if (! $k) {
            return self::no(401, __('The API key is missing or wrong. Send it as "Authorization: Bearer ord_...".'), ['WWW-Authenticate' => 'Bearer']);
        }
        $team = Team::findOrFail($k->team_id);
        if ($team->blocked_at) {
            return self::no(403, __('This shop is paused. Contact :app support.', ['app' => config('app.name')]));
        }
        if (! $r->isMethodSafe() && ! $k->write) {
            return self::no(403, __('This key can only read. Make a new key that can make changes.'));
        }
        // Sama macam dalam sistem: data masih boleh dibaca selepas langganan tamat.
        $r->attributes->set('sub', $sub = Sub::of($team));
        if (! $r->isMethodSafe() && $sub->locked()) {
            return self::no(402, __('The plan for this shop has ended. Ask your shop admin to renew it.'));
        }
        if (! $k->used_at || $k->used_at->lt(now()->subMinute())) {
            ApiKey::withoutGlobalScope('team')->whereKey($k->id)->toBase()->update(['used_at' => now()]);
        }
        $r->attributes->set('key', $k);
        $r->attributes->set('team', $team);
        app(Tenant::class)->id = $team->id;

        return $next($r);
    }

    private static function no(int $code, string $why, array $headers = [])
    {
        return response()->json(['message' => $why], $code, $headers);
    }
}
