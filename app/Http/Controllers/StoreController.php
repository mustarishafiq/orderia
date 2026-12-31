<?php

namespace App\Http\Controllers;

use App\Models\MarketShop;
use App\Models\Order;
use App\Support\Market\MarketError;
use App\Support\MarketDesk;
use App\Support\StoreDesk;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pilihan kedai Shopify, dan order yang tak sepadan dengan Shopify. */
class StoreController extends Controller
{
    public function update(Request $r, MarketShop $shop)
    {
        abort_unless($shop->own(), 404);
        $d = $r->validate(['place' => ['nullable', Rule::in(array_keys($shop->places ?? []))], 'tell' => 'required|boolean']);
        $new = ($d['place'] ?? null) && $d['place'] !== $shop->place;
        $shop->update(['tell' => (bool) $d['tell']] + ($new ? ['place' => $d['place'], 'listed_at' => null] : []));

        return back()->with('ok', __('Saved. New orders from :n follow this choice.', ['n' => $shop->name]));
    }

    /** Hantar semula ke Shopify. */
    public function send(Order $order)
    {
        $x = $order->store ?? abort(404);
        $m = $order->channelInfo()['name'];
        $why = $x->shop->works() ? StoreDesk::again($x) : __('This shop is no longer connected.');

        return $why ? back()->withErrors(['market' => $why]) : back()->with('ok', __(':m is up to date.', ['m' => $m]));
    }

    /** Staf dah semak bezanya. */
    public function done(Order $order)
    {
        StoreDesk::done($order->store ?? abort(404));

        return back()->with('ok', __('Marked as checked.'));
    }

    /** Baca order ni semula daripada Shopify. */
    public function refresh(Order $order)
    {
        $x = $order->store ?? abort(404);
        try {
            $x->shop->works() || throw new MarketError(__('This shop is no longer connected.'));
            MarketDesk::fetch($x->shop, [$x->ref]);
        } catch (MarketError $e) {
            return back()->withErrors(['market' => $e->getMessage()]);
        }

        return back()->with('ok', __('Up to date with :m.', ['m' => $order->channelInfo()['name']]));
    }
}
