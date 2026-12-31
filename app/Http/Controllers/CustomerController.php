<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PastOrder;
use App\Support\PointDesk;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $r)
    {
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';
        $real = fn ($w) => $w->whereNotIn('status', Order::VOID);

        return view('customers.index', ['search' => $q, 'customers' => Customer::search($q)->withCount(['orders as n' => $real])->withSum(['orders as spent' => $real], 'total')->withMax(['orders as last' => $real], 'created_at')
            ->orderByRaw("case when coalesce(last, '') >= coalesce(past_at, '') then last else past_at end desc")->orderByDesc('id')->paginate(30)->withQueryString(), 'lama' => PastOrder::exists()]);
    }

    public function show(Customer $customer)
    {
        return view('customers.show', ['c' => $customer, 'orders' => $customer->orders()->with('items.product')->orderByDesc('id')->paginate(20),
            'sum' => $customer->orders()->whereNotIn('status', Order::VOID)->toBase()->selectRaw('count(*) as n, coalesce(sum(total), 0) as rm')->first(),
            'lama' => $customer->past()->orderByDesc('placed_at')->limit(10)->get(), 'banyak' => $customer->past()->count(),
            'p' => $p = PointDesk::prefs(auth()->user()->team), 'moves' => $moves = $customer->pointMoves()->with(['order:id,number', 'coupon:id,code', 'user:id,name'])->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get(), 'codes' => PointDesk::codes($customer)->get(), 'mata' => $p->on || $moves->isNotEmpty()]);
    }

    /** Order daripada sistem lama. */
    public function past(Request $r)
    {
        $s = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';
        $c = $r->integer('customer') ? Customer::find($r->integer('customer')) : null;
        $years = PastOrder::toBase()->selectRaw('min(placed_at) as a, max(placed_at) as b')->first();
        $years = $years->a ? range((int) substr($years->b, 0, 4), (int) substr($years->a, 0, 4)) : [];
        $y = in_array($r->integer('year'), $years, true) ? $r->integer('year') : null;
        $q = PastOrder::search($s)->when($c, fn ($q) => $q->where('customer_id', $c->id))->when($y, fn ($q) => $q->where('placed_at', '>=', "$y-01-01")->where('placed_at', '<', ($y + 1).'-01-01'));
        $sum = (clone $q)->toBase()->where('status', 'done')->selectRaw('count(*) as n, coalesce(sum(total), 0) as rm')->first();

        return view('customers.past', ['search' => $s, 'c' => $c, 'years' => $years, 'year' => $y, 'sum' => $sum, 'orders' => $q->orderByDesc('placed_at')->orderByDesc('id')->paginate(30)->withQueryString()]);
    }

    public function update(Request $r, Customer $customer)
    {
        $r->merge(['phone' => telefon($r->input('phone'))]);
        $customer->update($r->validate([
            'name' => 'required|string|max:100', 'phone' => ['required', 'regex:/^\d{8,15}$/', Rule::unique('customers')->where('team_id', $r->user()->team_id)->ignore($customer->id)],
            'email' => 'nullable|email:rfc|max:190', 'address' => 'nullable|string|max:300', 'postcode' => ['nullable', 'regex:/^\d{5}$/'], 'city' => 'nullable|string|max:60', 'state' => ['nullable', Rule::in(config('orderia.states'))], 'note' => 'nullable|string|max:500',
        ], ['phone.unique' => __('Another customer already uses this phone number.')]));

        return back()->with('ok', __('Saved.'));
    }

    /** Isi borang order manual bila nombor telefon dikenali. */
    public function find(Request $r)
    {
        $n = telefon(is_string($r->input('phone')) ? $r->input('phone') : '');
        $c = strlen($n) >= 8 ? Customer::where('phone', $n)->first() : null;

        return response()->json($c ? $c->only(['name', 'email', 'address', 'postcode', 'city', 'state', 'note']) + ['points' => PointDesk::brief($c, $r->user()->team)] : (object) []);
    }
}
