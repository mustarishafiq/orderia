<?php

namespace App\Http\Controllers;

use App\Models\Chat;
use App\Models\MarketShop;
use App\Models\PastOrder;
use App\Models\Product;
use App\Models\User;
use App\Support\ChatDesk;
use App\Support\ChatReport;
use App\Support\ChatShare;
use App\Support\Hours;
use App\Support\Report;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    public function index(Request $r)
    {
        [$rep, $data] = $this->read($r);
        $tab = $data['tab'];
        if ($tab === 'products') {
            $all = $rep->products($data['sort']);
            $page = LengthAwarePaginator::resolveCurrentPage();
            $rows = $all->forPage($page, 50);
            $data += ['rows' => new LengthAwarePaginator($rows, $all->count(), 50, $page, ['path' => route('reports'), 'query' => $r->except('page')]),
                'photos' => Product::whereIn('id', $rows->pluck('id'))->get()->keyBy('id')];
        } elseif ($tab === 'chats') {
            [$c, $o] = ChatReport::both($rep, Hours::of($r->user()->team));
            // Angka rakan sekerja hanya untuk admin. Yang lain nampak kedai seluruhnya dan diri sendiri.
            $mine = $data['admin'] ? $c : $c->of($r->user()->id);
            $wait = Chat::waiting();
            $data += ['kerja' => Hours::of($r->user()->team), 'c' => $c, 't' => $c->total(), 'o' => $o->total(), 'old' => $o->rep, 'dates' => $c->dates(), 'staff' => $mine->staff(), 'people' => User::ours()->get()->keyBy('id'), 'places' => $c->places(), 'shops' => MarketShop::get()->keyBy('id'),
                'orders' => $mine->orders->take(5), 'load' => ChatShare::load(), 'wait' => $wait->count(), 'longest' => $wait->oldest('waiting_at')->first()];
        } elseif ($tab === 'dates') {
            $data += ['rows' => $rep->dates()->reverse()->values(), 't' => $rep->total()];
        } else {
            $old = $rep->before();
            $top = $rep->products()->take(5);
            $data += ['t' => $rep->total(), 'o' => $old->total(), 'old' => $old, 'channels' => $rep->channels(), 'dates' => $rep->dates(), 'best' => $top,
                'photos' => Product::whereIn('id', $top->pluck('id'))->get()->keyBy('id'), 'lama' => PastOrder::toBase()->where('status', 'done')->where('placed_at', '>=', $rep->from)->where('placed_at', '<', $rep->to)->selectRaw('count(*) as n, coalesce(sum(total), 0) as rm')->first(), 'nocost' => $data['admin'] ? $rep->withoutCost() : 0];
        }

        return view("reports.$tab", $data);
    }

    public function csv(Request $r)
    {
        [$rep, $d] = $this->read($r);
        $m = fn ($sen) => number_format($sen / 100, 2, '.', '');
        $money = [__('Products total (RM)'), __('Shipping (RM)'), __('Discount (RM)'), __('Refunded (RM)'), __('Sales (RM)')];
        $sum = fn ($x) => array_merge([$x->n, $m($x->goods), $m($x->postage), $m($x->discount), $m($x->refund), $m($x->sales)], $d['admin'] ? [$m($x->courier), $m($x->cost), $m($x->fee), $m($x->commission), $m($x->profit)] : []);
        $gain = $d['admin'] ? [__('Paid to couriers (RM)'), __('Product cost (RM)'), __('COD and marketplace fees (RM)'), __('Commission (RM)'), __('Profit (RM)')] : [];
        if ($d['tab'] === 'products') {
            $head = [__('Product'), __('Variant'), __('SKU'), __('Units sold'), __('Units returned'), __('Sales (RM)'), ...($d['admin'] ? [__('Product cost (RM)'), __('Profit (RM)')] : [])];
            $rows = $rep->products($d['sort']);
            $p = Product::whereIn('id', $rows->pluck('id'))->get()->keyBy('id');
            $rows = $rows->map(fn ($x) => array_merge([$p[$x->id]->name, (string) $p[$x->id]->variant, $p[$x->id]->sku, $x->units, $x->back, $m($x->sales)], $d['admin'] ? [$m($x->cost), $m($x->profit)] : []));
        } elseif ($d['tab'] === 'chats') {
            [$c] = ChatReport::both($rep, Hours::of($r->user()->team));
            $c = $d['admin'] ? $c : $c->of($r->user()->id);
            $names = User::ours()->pluck('name', 'id');
            $head = [__('Staff'), __('Chats answered'), __('Questions answered'), __('Usual wait (minutes)'), __('Within 1 hour (%)'), __('Over 8 hours'), __('Chat orders'), __('Sales (RM)')];
            $rows = $c->staff()->map(fn ($x, $u) => [$names[$u] ?? __('Outside Orderia'), $x->chats, $x->asked, round($x->speed / 60, 1), $x->quick, $x->late, $x->orders, $m($x->sales)]);
        } elseif ($d['tab'] === 'dates') {
            $head = [$rep->byMonth() ? __('Month') : __('Date'), __('Orders'), ...$money, ...$gain];
            $rows = $rep->dates()->map(fn ($x) => [$x->date->format($rep->byMonth() ? 'Y-m' : 'Y-m-d'), ...$sum($x)]);
        } else {
            $head = [__('Channel'), __('Orders'), ...$money, ...$gain];
            $rows = $rep->channels()->map(fn ($x) => [$x->name, ...$sum($x)]);
        }

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ([$head, ...$rows] as $row) {
                // Excel jalankan sel yang bermula dengan = + - @ sebagai formula. Nombor negatif dibiarkan.
                fputcsv($out, array_map(fn ($v) => is_string($v) && ! is_numeric($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row), ',', '"', '');
            }
        }, "orderia-{$d['tab']}-{$d['a']->toDateString()}-{$d['b']->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function read(Request $r): array
    {
        [$range, $a, $b] = Report::range($r->only('range', 'from', 'to'));
        $admin = Gate::check('admin');
        $sort = in_array($r->input('sort'), ['units', 'back', ...($admin ? ['profit'] : [])], true) ? $r->input('sort') : 'sales';

        $chats = ChatDesk::any();

        return [$rep = Report::between($a, $b), ['rep' => $rep, 'range' => $range, 'a' => $a, 'b' => $b, 'admin' => $admin, 'chats' => $chats, 'sort' => $sort,
            'tab' => in_array($r->input('tab'), ['products', 'dates', ...($chats ? ['chats'] : [])], true) ? $r->input('tab') : 'summary',
            'period' => $range === 'custom' ? ['from' => $a->toDateString(), 'to' => $b->toDateString()] : ['range' => $range]]];
    }
}
