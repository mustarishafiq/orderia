<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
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
            ->orderByDesc('last')->orderByDesc('id')->paginate(30)->withQueryString()]);
    }

    public function show(Customer $customer)
    {
        return view('customers.show', ['c' => $customer, 'orders' => $customer->orders()->with('items.product')->orderByDesc('id')->paginate(20),
            'sum' => $customer->orders()->whereNotIn('status', Order::VOID)->toBase()->selectRaw('count(*) as n, coalesce(sum(total), 0) as rm')->first()]);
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

        return response()->json($c?->only(['name', 'email', 'address', 'postcode', 'city', 'state', 'note']) ?? (object) []);
    }
}
