<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Transfer;
use App\Models\Warehouse;
use App\Support\StockDesk;
use Illuminate\Http\Request;

/** Pindah stok dari satu gudang ke gudang lain. */
class TransferController extends Controller
{
    public function create(Request $r)
    {
        $all = Warehouse::choices();
        if ($all->isEmpty()) {
            return redirect()->route('warehouses');
        }
        $from = $all[$r->integer('from')] ?? $all->first();
        $to = $all->first(fn ($w) => $w->id === $r->integer('to') && $w->id !== $from->id) ?? $all->first(fn ($w) => $w->id !== $from->id);

        return view('warehouses.move', ['all' => $all, 'from' => $from->id, 'to' => $to->id, 'pick' => $r->integer('product'),
            // Hanya barang yang ada stok boleh dipindahkan.
            'products' => Product::physical()->whereHas('stocks', fn ($q) => $q->whereColumn('on_hand', '>', 'reserved'))->with('stocks')->orderBy('name')->orderBy('variant')->limit(2000)->get()]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['from' => 'required|integer', 'to' => 'required|integer', 'token' => 'required|string|max:64', 'note' => 'nullable|string|max:200', 'now' => 'sometimes|boolean',
            'items' => 'required|array|max:'.StockDesk::MAX, 'items.*' => 'required|integer|min:1|max:9999999'], ['items.required' => __('Choose at least one product.')]);
        $t = StockDesk::send((int) $d['from'], (int) $d['to'], array_map('intval', $d['items']), ['now' => $r->boolean('now')] + $d, $r->user());

        return redirect()->route('transfers.show', $t)->with('ok', $t->status === 'done' ? __('The stock is now in :w.', ['w' => $t->to->name]) : __(':c is on the way. Check it in when it arrives.', ['c' => $t->code()]));
    }

    public function show(Transfer $transfer)
    {
        return view('warehouses.transfer', ['t' => $transfer->load(['from', 'to', 'user', 'receiver', 'items.product'])]);
    }

    public function receive(Request $r, Transfer $transfer)
    {
        $d = $r->validate(['good' => 'required|array', 'good.*' => 'nullable|integer|min:0|max:9999999']);
        $freed = StockDesk::arrive($transfer, array_map('intval', $d['good']), $r->user());
        $say = __('The stock is now in :w.', ['w' => $transfer->to->name]);

        return back()->with('ok', $freed ? $say.' '.__(':n waiting orders now have enough stock.', ['n' => number_format($freed)]) : $say);
    }

    public function cancel(Request $r, Transfer $transfer)
    {
        StockDesk::undo($transfer, $r->user());

        return back()->with('ok', __('Cancelled. The stock is back in :w.', ['w' => $transfer->from->name]));
    }
}
