<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\CodDesk;
use App\Support\Dashboard;
use Illuminate\Support\Facades\Gate;

class HomeController extends Controller
{
    public function __invoke()
    {
        if (Gate::check('agent')) {
            return app(AgentController::class)->home();
        }

        return view('home', ['today' => Dashboard::today(), 'best' => Dashboard::best(), 'pickup' => Dashboard::pickup(), 'low' => Dashboard::low(), 'cod' => CodDesk::byCourier('due')->where('key', '!=', 'self'), 'hasProduct' => Product::exists()]);
    }
}
