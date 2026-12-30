<?php

namespace App\Http\Controllers;

use App\Models\Export;
use App\Support\ExportDesk;
use App\Support\Trail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Semua data kedai dalam satu fail, untuk admin sahaja. */
class ExportController extends Controller
{
    public function index()
    {
        $x = Export::with('user')->latest('id')->first();
        // Percubaan baru yang gagal tak menghalang fail sebelumnya daripada dimuat turun.
        $ok = $x?->here() ? $x : Export::with('user')->where('status', 'ok')->latest('id')->get()->first(fn ($e) => $e->here());

        return view('export', ['x' => $x, 'ok' => $ok, 'files' => ExportDesk::files(), 'n' => ExportDesk::counts()]);
    }

    public function store(Request $r)
    {
        $x = ExportDesk::start($r->user(), $r->boolean('photos'));
        // Dijalankan selepas halaman dihantar, supaya browser tak menunggu.
        $x && app()->terminating(fn () => ExportDesk::run($x));

        return redirect()->route('export');
    }

    public function download(Request $r, Export $export)
    {
        if (! Hash::check(is_string($r->input('current')) ? $r->input('current') : '', (string) $r->user()->password)) {
            throw ValidationException::withMessages(['current' => __('The current password is wrong.')]);
        }
        abort_unless($export->here(), 404);
        Trail::note('access', 'export', 'export', name: 'all');

        return response()->download($export->path(), 'orderia-'.(Str::slug($r->user()->team->name) ?: 'data').'-'.$export->done_at->format('Y-m-d').'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private']);
    }

    public function destroy(Export $export)
    {
        abort_if($export->status === 'running', 404);
        $export->drop();

        return redirect()->route('export')->with('ok', __('The file was deleted.'));
    }
}
