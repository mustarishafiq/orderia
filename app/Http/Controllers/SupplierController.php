<?php

namespace App\Http\Controllers;

use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    public function index(Request $r)
    {
        $q = is_string($r->input('search')) ? Str::limit($r->input('search'), 80, '') : '';

        return view('purchases.suppliers', ['search' => $q, 'list' => Supplier::search($q)->orderByDesc('active')->orderBy('name')
            ->withCount(['purchases as coming' => fn ($w) => $w->whereIn('status', Purchase::COMING), 'purchases as n' => fn ($w) => $w->whereNotIn('status', ['draft', 'cancelled'])])
            ->withSum(['purchases as unpaid' => fn ($w) => $w->whereNotIn('status', ['draft', 'cancelled'])->whereNull('paid_at')], 'total')->paginate(30)->withQueryString()]);
    }

    public function store(Request $r)
    {
        $s = Supplier::create($this->fields($r));

        return back()->with('ok', __(':p added.', ['p' => $s->name]));
    }

    public function update(Request $r, Supplier $supplier)
    {
        $supplier->update($this->fields($r, $supplier) + ['active' => $r->boolean('active')]);

        return back()->with('ok', __('Saved.'));
    }

    private function fields(Request $r, ?Supplier $s = null): array
    {
        $r->merge(['phone' => telefon($r->input('phone')) ?: null, 'name' => Str::squish((string) $r->input('name'))]);

        return $r->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('suppliers')->where('team_id', $r->user()->team_id)->ignore($s?->id)], 'contact' => 'nullable|string|max:100',
            'phone' => ['nullable', 'regex:/^\d{8,15}$/'], 'email' => 'nullable|email:rfc|max:190', 'address' => 'nullable|string|max:300', 'note' => 'nullable|string|max:500', 'lead_days' => 'required|integer|min:0|max:365',
        ], ['name.unique' => __('This supplier is already in the list.')]);
    }
}
