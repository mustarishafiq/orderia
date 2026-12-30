<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\CodDesk;
use App\Support\Dashboard;
use App\Support\Guide;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class HomeController extends Controller
{
    public function __invoke(Request $r)
    {
        if (Gate::check('agent')) {
            return app(AgentController::class)->home();
        }

        $g = Gate::check('admin') ? Guide::of($r->user()->team) : null;
        // ?guide=1 membuka semula panduan yang dah disembunyi.
        $all = $g && ! $g->finished() && ($r->boolean('guide') || ($g->on && ! $g->orders));
        if ($all && ! $g->orders) {
            return view('start', ['g' => $g]);
        }

        return view('home', ['panduan' => $g && ($g->on || $all) ? $g : null, 'all' => $all, 'today' => Dashboard::today(), 'best' => Dashboard::best(), 'pickup' => Dashboard::pickup(), 'low' => Dashboard::low(), 'cod' => CodDesk::byCourier('due')->where('key', '!=', 'self'), 'hasProduct' => Product::exists()]);
    }

    /** Sembunyi panduan mula, atau langkau marketplace. */
    public function guide(Request $r)
    {
        $d = $r->validate(['do' => ['required', Rule::in(['on', 'skip'])]]);
        Guide::set($r->user()->team, $d['do']);

        return $d['do'] === 'on' ? redirect()->route('home')->with('ok', __('Guide closed. You can open it again from Settings.')) : redirect()->route('home', ['guide' => 1]);
    }
}
