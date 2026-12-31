<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\PointMove;
use App\Support\PointDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Mata ganjaran pelanggan: kadar, baki setiap orang, dan tukar kepada kod diskaun. */
class PointController extends Controller
{
    public const MONTHS = [6, 12, 24];

    public function index(Request $r)
    {
        $q = is_string($r->input('search')) ? Str::limit(trim($r->input('search')), 80, '') : '';
        $sum = PointMove::toBase()->where('created_at', '>=', now()->startOfMonth())->selectRaw("coalesce(sum(case when kind in ('earn', 'take') then points else 0 end), 0) as given, coalesce(sum(case when kind in ('spend', 'back') then -points else 0 end), 0) as swapped")->first();

        // Pelanggan dah pun milik kedai ni. Tanpa tapisan kedua, pangkalan data terus guna indeks pelanggan.
        $mine = fn ($m) => $m->withoutGlobalScope('team');

        return view('points.index', ['p' => PointDesk::prefs($r->user()->team), 'q' => $q, 'sum' => $sum, 'held' => (int) Customer::where('points', '>', 0)->sum('points'),
            'rows' => Customer::search($q)->where(fn ($w) => $w->where('points', '!=', 0)->orWhereHas('pointMoves', $mine))->withMax(['pointMoves as last_point' => fn ($m) => $mine($m)->where('kind', 'earn')], 'created_at')->orderByDesc('points')->orderBy('id')->paginate(25)->withQueryString()]);
    }

    public function update(Request $r)
    {
        $d = $r->validate(['rate' => 'required|integer|between:1,1000', 'value' => 'required|integer|between:1,100000', 'min' => 'required|integer|between:1,1000000', 'months' => ['nullable', Rule::in(self::MONTHS)]]);
        if ($d['rate'] > $d['value']) {
            return back()->withInput()->withErrors(['value' => __('Buyers would get back more than they spend. Raise the points that make RM1.')]);
        }
        PointDesk::save($r->user()->team, ['on' => $r->boolean('on'), 'rate' => (int) $d['rate'], 'value' => (int) $d['value'], 'min' => (int) $d['min'], 'months' => isset($d['months']) ? (int) $d['months'] : null]);

        return redirect()->route('points')->with('ok', __('Saved.'));
    }

    /** Dari halaman pelanggan, atau dari borang order dan kaunter yang meminta JSON. */
    public function swap(Request $r, Customer $customer)
    {
        $d = $r->validate(['rm' => 'required|integer|between:1,1000000']);
        $k = PointDesk::swap($customer, (int) $d['rm'], $r->user(), $r->expectsJson());

        return $r->expectsJson() ? response()->json(['code' => $k->code]) : back()->with('ok', __('Code :c is ready.', ['c' => $k->code]));
    }

    public function undo(Request $r, Coupon $coupon)
    {
        abort_unless($coupon->customer_id !== null, 404);
        PointDesk::undo($coupon, $r->user());

        return back()->with('ok', __('The points are back.'));
    }

    public function adjust(Request $r, Customer $customer)
    {
        $d = $r->validate(['points' => 'required|integer|between:-1000000,1000000|not_in:0', 'note' => 'nullable|string|max:120'], ['points.not_in' => __('Enter how many points to add or take away.')]);
        PointDesk::adjust($customer, (int) $d['points'], $d['note'] ?? null, $r->user());

        return back()->with('ok', __('Saved.'));
    }
}
