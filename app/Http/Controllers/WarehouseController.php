<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Stock;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Support\StockDesk;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Gudang: tempat stok disimpan, susunan pilihannya, dan stok yang bergerak antara satu sama lain. */
class WarehouseController extends Controller
{
    public function index()
    {
        $all = Warehouse::orderByDesc('active')->orderBy('rank')->orderBy('id')->get();

        return view('warehouses.index', [
            'all' => $all, 'many' => $all->where('active', true)->count() > 1,
            'units' => Stock::where('on_hand', '>', 0)->toBase()->selectRaw('warehouse_id, sum(on_hand) as n, count(*) as kinds')->groupBy('warehouse_id')->get()->keyBy('warehouse_id'),
            'todo' => Order::whereIn('status', ['new', 'processing'])->whereNull('hold')->whereNotNull('warehouse_id')->toBase()->selectRaw('warehouse_id, count(*) as n')->groupBy('warehouse_id')->pluck('n', 'warehouse_id'),
            'moves' => Transfer::with(['from', 'to', 'user', 'items.product'])->orderByRaw("status = 'sent' desc")->orderByDesc('id')->paginate(20),
        ]);
    }

    public function store(Request $r)
    {
        $w = StockDesk::add(self::fields($r));

        return redirect()->route('warehouses')->with('ok', __(':w added. Move or count stock into it to start using it.', ['w' => $w->name]));
    }

    public function update(Request $r, Warehouse $warehouse)
    {
        $warehouse->update(self::fields($r, $warehouse));

        return redirect()->route('warehouses')->with('ok', __('Saved.'));
    }

    public function raise(Warehouse $warehouse)
    {
        StockDesk::raise($warehouse);

        return redirect()->route('warehouses');
    }

    /** Tutup gudang yang dah kosong, atau buka semula. */
    public function toggle(Warehouse $warehouse)
    {
        if ($warehouse->active) {
            StockDesk::close($warehouse);

            return redirect()->route('warehouses')->with('ok', __(':w is closed. Its history stays.', ['w' => $warehouse->name]));
        }
        $warehouse->update(['active' => true, 'rank' => 1 + (int) Warehouse::max('rank')]);

        return redirect()->route('warehouses')->with('ok', __(':w is open again.', ['w' => $warehouse->name]));
    }

    /** Alamat boleh dibiarkan kosong, tapi kalau diisi mesti lengkap untuk courier. */
    private static function fields(Request $r, ?Warehouse $w = null): array
    {
        $r->merge(['phone' => telefon($r->input('phone')) ?: null]);
        $rest = fn (string ...$k) => 'required_with:'.implode(',', $k);
        $d = $r->validate([
            'label' => ['required', 'string', 'max:60', Rule::unique('warehouses', 'name')->where('team_id', $r->user()->team_id)->ignore($w?->id)],
            'name' => ['nullable', $rest('address'), 'string', 'max:80'], 'phone' => ['nullable', $rest('address'), 'regex:/^60\d{8,10}$/'], 'address' => ['nullable', $rest('postcode', 'city'), 'string', 'max:200'],
            'postcode' => ['nullable', $rest('address'), 'regex:/^\d{5}$/'], 'city' => ['nullable', $rest('address'), 'string', 'max:60'], 'state' => ['nullable', $rest('address'), Rule::in(config('orderia.states'))],
        ], ['label.unique' => __('You already have a warehouse with that name.')]);

        return ['name' => $d['label'], 'contact' => $d['name'] ?? null] + array_replace(array_fill_keys(['phone', 'address', 'postcode', 'city', 'state'], null), array_intersect_key($d, array_flip(['phone', 'address', 'postcode', 'city', 'state'])));
    }
}
