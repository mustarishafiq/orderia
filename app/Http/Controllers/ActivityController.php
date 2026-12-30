<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Support\Trail;
use App\Support\TrailList;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ActivityController extends Controller
{
    public function index(Request $r)
    {
        $f = $this->filters($r);
        $list = new TrailList($f);

        return view('activity.index', ['f' => $f, 'people' => $list->people, 'rows' => $list->page(max(1, $r->integer('page'))), 'any' => $f['on'] ? Activity::where('type', $f['on'][0])->where('subject_id', $f['on'][1])->latest('id')->value('name') : null]);
    }

    /** Satu kumpulan yang dibuka penuh. */
    public function show(Request $r, string $src)
    {
        $f = $this->filters($r);
        $list = new TrailList(['days' => '3650', 'area' => null, 'on' => $f['on'], 'user' => null] + $f);
        $k = $r->validate(['by' => 'required|integer', 'type' => 'nullable|string|max:20', 'kind' => 'required|string|max:20', 'hour' => 'required|date_format:Y-m-d H']);
        $u = $list->people[$k['by']] ?? abort(404);
        $rows = $list->group($src, $u->id, $k['type'] ?? '', $k['kind'], $k['hour'])->paginate(50)->withQueryString();
        abort_if($rows->isEmpty(), 404);
        [$area, $title] = TrailList::head($src, $k['type'] ?? '', $k['kind'], $rows->first());

        return view('activity.show', ['src' => $src, 'u' => $u, 'rows' => $rows, 'area' => $area, 'title' => $title, 'hour' => Carbon::createFromFormat('!Y-m-d H', $k['hour']), 'back' => route('activity', array_filter(['days' => $f['days'], 'user' => $f['user'], 'area' => $f['area'], 'search' => $f['search']]))]);
    }

    private function filters(Request $r): array
    {
        $on = is_string($r->input('on')) && preg_match('/^(product)\.(\d{1,12})$/', $r->input('on'), $m) ? [$m[1], (int) $m[2]] : null;

        return [
            'days' => in_array($r->input('days'), TrailList::DAYS, true) ? $r->input('days') : '7',
            'user' => $r->integer('user') ?: null,
            'area' => is_string($r->input('area')) && isset(Trail::areas()[$r->input('area')]) ? $r->input('area') : null,
            'search' => is_string($r->input('search')) ? Str::limit(trim($r->input('search')), 80, '') : '',
            'on' => $on,
        ];
    }
}
