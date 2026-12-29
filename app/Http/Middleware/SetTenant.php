<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SetTenant
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user->active) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => __('This account is closed. Ask your shop admin.')]);
        }
        app(Tenant::class)->id = $user->team_id;

        return $next($request);
    }
}
