<?php

namespace App\Http\Middleware;

use App\Models\Seller;
use App\Support\Sub;
use App\Support\Tenant;
use App\Support\Trail;
use App\Support\TwoStep;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SetTenant
{
    /** Masih boleh dibuat walaupun langganan dah tamat. */
    private const ALWAYS = ['logout', 'account', 'account/*', 'alerts', 'alerts/*', 'billing', 'billing/*', 'owner', 'owner/*', 'export', 'export/*', 'settings/developer/keys/*', 'settings/developer/webhooks/*', 'orders/labels'];

    /** Halaman GET yang menyambung akaun baru. */
    private const MAKES = ['market.callback', 'courier.callback'];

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

        if ($user->team->blocked_at && ! $user->operator) {
            app(Tenant::class)->id = null;
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => __('This shop is paused. Contact :app support.', ['app' => config('app.name')])]);
        }
        // Kedai mewajibkan dua langkah: sediakan dulu, baru boleh buka halaman lain.
        if (! $user->two_at && TwoStep::must($user) && ! $request->is('logout', 'account', 'account/*', 'photos/*')) {
            return $request->expectsJson() ? response()->json(['message' => __('Set up two-step login first.')], 423) : redirect()->route('two');
        }
        $request->attributes->set('sub', $sub = Sub::of($user->team));
        // Data tak pernah ditahan: semua halaman dan muat turun masih boleh dibuka.
        if ($sub->locked() && (! $request->isMethodSafe() || $request->routeIs(...self::MAKES)) && ! $request->is(...self::ALWAYS) && ! $request->routeIs('market.off')) {
            $why = $user->isAdmin() ? __('Your plan has ended. Choose a plan to make changes again.') : __('The plan for this shop has ended. Ask your shop admin to renew it.');

            return $request->expectsJson() ? response()->json(['message' => $why], 423) : ($user->isAdmin() ? redirect()->route('billing') : back())->withErrors(['plan' => $why]);
        }

        app(Tenant::class)->by = $user;
        try {
            $out = $next($request);
            // Data kedai yang dibawa keluar turut direkod.
            $out->getStatusCode() === 200 && $request->routeIs('orders.csv', 'payments.csv', 'commission.csv', 'commission.orders', 'reports.csv') && Trail::note('access', 'export', 'export', name: $request->route()->getName());

            return $out;
        } finally {
            app(Tenant::class)->by = null;
        }
    }
}
