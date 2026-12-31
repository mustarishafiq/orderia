<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Seller;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Tapisan senarai order, dan order yang dipilih daripada senarai tu. */
class OrderPick
{
    private const TABS = ['new', 'processing', 'ready', 'shipped', 'done', 'returned', 'hold', 'cancelled', 'all'];

    /** Satu order, order yang ditanda, atau semua yang sepadan dengan tapisan sekarang. */
    public static function ids(Request $r, int $max): Collection
    {
        if ($r->integer('one')) {
            return collect([$r->integer('one')]);
        }
        if ($r->boolean('all')) {
            [$tab, $hold, $f] = self::where($r);

            return self::find($tab, $hold, $f)->reorder('id')->limit($max)->pluck('id');
        }
        $r->validate(['ids' => 'required|array|max:'.$max, 'ids.*' => 'integer'], ['ids.required' => __('Tick at least one order.')]);

        return collect($r->input('ids'))->map(fn ($i) => (int) $i)->unique()->values();
    }

    /** @return array{string,?string,array<string,?string>} */
    public static function where(Request $r): array
    {
        $tab = in_array($r->input('tab'), self::TABS, true) ? $r->input('tab') : 'new';
        $hold = $tab === 'hold' && isset((Order::holdNames() + ['cancel' => 1, 'store' => 1])[$r->input('hold')]) ? $r->input('hold') : null;
        $f = ['search' => Str::limit(is_string($r->input('search')) ? $r->input('search') : '', 80, '')];
        foreach (['channel' => config('orderia.channels'), 'courier' => config('orderia.couriers'), 'pay' => Order::payNames(), 'ship' => Order::shipNames()] as $k => $ok) {
            $f[$k] = is_string($r->input($k)) && isset($ok[$r->input($k)]) ? $r->input($k) : null;
        }

        $f['warehouse'] = isset(Warehouse::choices()[$r->integer('warehouse')]) ? $r->integer('warehouse') : null;

        $f['seller'] = $r->integer('seller') && Gate::check('sales') ? Seller::whereKey($r->integer('seller'))->value('id') : null;

        return [$tab, $hold, $f];
    }

    public static function find(string $tab, ?string $hold, array $f)
    {
        return Order::tab($tab, $hold)->filter($f)->orderByDesc('id');
    }
}
