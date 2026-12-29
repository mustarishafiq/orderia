<?php

namespace App\Http\Middleware;

use App\Models\Seller;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SetTenant
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        app(Tenant::class)->id = $user->team_id;
        // Ejen yang dah ditutup dalam Komisen tak boleh masuk lagi.
        if (! $user->active || ($user->isAgent() && ! Seller::mine($user))) {
            app(Tenant::class)->id = null;
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => __('This account is closed. Ask your shop admin.')]);
        }

        return $next($request);
    }
}
