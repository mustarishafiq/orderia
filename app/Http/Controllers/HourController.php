<?php

namespace App\Http\Controllers;

use App\Models\MarketShop;
use App\Models\Shopfront;
use App\Models\WhatsAppLink;
use App\Support\Away;
use App\Support\BuyerDesk;
use App\Support\Hours;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Waktu kedai dibuka, hari tutup, dan balasan automatik bila tutup. */
class HourController extends Controller
{
    /** Hari tutup yang disimpan. Yang lama dikekalkan supaya laporan lama tetap betul. */
    private const MAX = 200;

    public function index(Request $r)
    {
        $t = $r->user()->team;
        $h = Hours::of($t);
        [$next, $past] = collect($h->off)->map(fn ($x, $i) => $x + ['i' => $i])->partition(fn ($x) => $x['to'] >= today()->toDateString());

        return view('settings.hours', ['team' => $t, 'h' => $h, 'next' => $next, 'past' => $past->reverse(), 'away' => Away::prefs($t), 'lang' => BuyerDesk::prefs($t)['lang'], 'kedai' => Shopfront::mine()?->open && $h->on && $h->shop, 'wa' => WhatsAppLink::exists(), 'market' => MarketShop::open()->exists()]);
    }

    public function save(Request $r)
    {
        $t = $r->user()->team;
        if ($r->boolean('flip')) {
            Hours::save($t, ['on' => $r->boolean('on')]);

            return back()->with('ok', $r->boolean('on') ? __('On. Only opening hours count as waiting time.') : __('Off. Your shop counts as always open.'));
        }
        $d = $r->validate(['days' => 'required|array', 'days.*.a' => 'nullable|date_format:H:i', 'days.*.b' => 'nullable|date_format:H:i']);
        $days = [];
        foreach (range(1, 7) as $n) {
            $x = $d['days'][$n] ?? [];
            $on = $r->boolean("days.$n.on");
            $on && (empty($x['a']) || empty($x['b'])) && throw ValidationException::withMessages(["days.$n" => __('Fill in both times for :d.', ['d' => Hours::name($n)])]);
            $days[$n] = $on ? [$x['a'], $x['b']] : null;
        }
        array_filter($days) || throw ValidationException::withMessages(['days' => __('Open at least one day, or turn opening hours off.')]);
        Hours::save($t, ['on' => true, 'days' => $days]);

        return back()->with('ok', __('Opening hours saved.'));
    }

    public function addOff(Request $r)
    {
        $d = $r->validate(['name' => 'nullable|string|max:60', 'from' => 'required|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from'], ['to.after_or_equal' => __('The last day cannot be before the first.')]);
        $t = $r->user()->team;
        $off = [...Hours::of($t)->off, ['from' => $d['from'], 'to' => $d['to'] ?? $d['from'], 'name' => $d['name'] ?? null]];
        count($off) > self::MAX && throw ValidationException::withMessages(['from' => __('That is too many closed days. Remove old ones first.')]);
        usort($off, fn ($a, $b) => [$a['from'], $a['to']] <=> [$b['from'], $b['to']]);
        Hours::save($t, ['off' => $off]);

        return back()->with('ok', __('Closed days added.'));
    }

    public function dropOff(Request $r)
    {
        $d = $r->validate(['i' => 'required|integer|min:0', 'from' => 'required|string']);
        $t = $r->user()->team;
        $off = Hours::of($t)->off;
        // Tarikhnya disemak juga, supaya halaman lama tak buang hari yang lain.
        if (($off[$d['i']]['from'] ?? null) === $d['from']) {
            unset($off[$d['i']]);
            Hours::save($t, ['off' => array_values($off)]);
        }

        return back()->with('ok', __('Closed days removed.'));
    }

    public function away(Request $r)
    {
        $d = $r->validate(['text' => 'nullable|string|max:500']);
        $t = $r->user()->team;
        $text = trim((string) ($d['text'] ?? ''));
        $same = Str::squish($text) === Str::squish(Away::usual(BuyerDesk::prefs($t)['lang']));
        Hours::save($t, ['away' => ['wa' => $r->boolean('wa'), 'market' => $r->boolean('market'), 'text' => $text === '' || $same ? null : $text]]);

        return back()->with('ok', __('Automatic answer saved.'));
    }
}
