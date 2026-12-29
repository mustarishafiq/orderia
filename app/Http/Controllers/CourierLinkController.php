<?php

namespace App\Http\Controllers;

use App\Models\CourierLink;
use App\Models\Warehouse;
use App\Support\Courier\CourierError;
use App\Support\Courier\EasyParcel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Sambungan EasyParcel kedai: akaun, alamat ambil dan saiz parcel. */
class CourierLinkController extends Controller
{
    public function show(Request $r)
    {
        $link = CourierLink::first();
        $balance = $why = null;
        if ($link && ! $link->broken_at) {
            try {
                $balance = EasyParcel::mine()->balance();
            } catch (CourierError $e) {
                $why = $e->getMessage();
            }
        }

        return view('settings.courier', ['link' => $link?->refresh(), 'balance' => $balance, 'why' => $why, 'team' => $r->user()->team, 'w' => Warehouse::main(), 'gudang' => Warehouse::choices()->isNotEmpty(), 'p' => $r->user()->team->settings['pickup'] ?? []]);
    }

    public function connect(Request $r)
    {
        abort_unless(EasyParcel::configured(), 404);
        if (EasyParcel::demo()) {
            $this->keep($r, ['access_token' => 'demo', 'refresh_token' => null, 'expires_at' => null, 'demo' => true]);

            return redirect()->route('courier')->with('ok', __('Trial mode is on. No real bookings are made.'));
        }
        $r->session()->put('easyparcel', $state = Str::random(40));

        return redirect()->away(EasyParcel::loginUrl($state));
    }

    /** EasyParcel hantar admin balik ke sini. $state pastikan admin ni sendiri yang mula. */
    public function callback(Request $r)
    {
        $state = $r->session()->pull('easyparcel');
        $code = $r->query('code');
        if (! $state || ! is_string($r->query('state')) || ! hash_equals($state, $r->query('state')) || ! is_string($code) || strlen($code) > 2000) {
            return redirect()->route('courier')->withErrors(['ship' => $r->query('error') ? __('EasyParcel refused the connection. Try connecting again.') : __('The connection was not finished. Try connecting again.')]);
        }
        try {
            $this->keep($r, EasyParcel::exchange($code) + ['demo' => false]);
        } catch (CourierError $e) {
            return redirect()->route('courier')->withErrors(['ship' => $e->getMessage()]);
        }

        return redirect()->route('courier')->with('ok', __('EasyParcel is connected.'));
    }

    public function save(Request $r)
    {
        $r->merge(['phone' => telefon($r->input('phone'))]);
        $d = $r->validate(['name' => 'required|string|max:80', 'phone' => ['required', 'regex:/^60\d{8,10}$/'], 'address' => 'required|string|max:200', 'postcode' => ['required', 'regex:/^\d{5}$/'], 'city' => 'required|string|max:60', 'state' => ['required', Rule::in(config('orderia.states'))],
            'grams' => 'required|integer|min:10|max:30000', 'length' => 'required|integer|min:1|max:150', 'width' => 'required|integer|min:1|max:150', 'height' => 'required|integer|min:1|max:150']);
        $t = $r->user()->team;
        Warehouse::main()->update(['contact' => $d['name']] + array_intersect_key($d, array_flip(['phone', 'address', 'postcode', 'city', 'state'])));
        $t->update(['settings' => ['pickup' => array_map('intval', array_intersect_key($d, array_flip(['grams', 'length', 'width', 'height'])))] + ($t->settings ?? [])]);

        return back()->with('ok', __('Saved.'));
    }

    public function disconnect()
    {
        CourierLink::first()?->delete();

        return redirect()->route('courier')->with('ok', __('EasyParcel is disconnected. Parcels already booked stay booked.'));
    }

    private function keep(Request $r, array $d): void
    {
        CourierLink::updateOrCreate([], $d + ['user_id' => $r->user()->id, 'broken_at' => null]);
    }
}
