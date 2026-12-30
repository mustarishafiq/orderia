<?php

namespace App\Http\Controllers;

use App\Support\Bell;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AlertController extends Controller
{
    /** Dibaca semula setiap minit selagi halaman terbuka. */
    public function show(Request $r)
    {
        $b = Bell::of($r);

        return response()->json(['n' => $b->unread(), 'html' => view('components.loceng-isi', ['b' => $b])->render()])->header('Cache-Control', 'no-store');
    }

    /** Loceng dah dibuka. Tanda datang dari halaman, jadi yang masuk selepas itu kekal belum dilihat. */
    public function seen(Request $r)
    {
        $d = $r->validate(['seen' => 'present|array|max:80', 'seen.*' => 'array|size:2', 'seen.*.*' => 'integer|min:0']);
        $keys = array_filter($d['seen'], fn ($k) => preg_match('/^[a-z.0-9]{2,40}$/', (string) $k), ARRAY_FILTER_USE_KEY);
        Bell::see($r->user(), array_map(fn ($x) => array_map('intval', array_values($x)), $keys));

        return response()->noContent();
    }

    public function choose(Request $r)
    {
        $d = $r->validate(['on' => 'array', 'on.*' => ['string', Rule::in(Bell::GROUPS)]]);
        Bell::choose($r->user(), $d['on'] ?? []);

        return redirect()->to(route('account').'#notis')->with('ok', __('Saved.'));
    }
}
