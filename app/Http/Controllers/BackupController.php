<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Support\BackupDesk;
use App\Support\Trail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Salinan sistem, untuk pemilik sistem sahaja sebab ia mengandungi data semua kedai. */
class BackupController extends Controller
{
    public function index()
    {
        return view('owner.backups', ['list' => Backup::with('user')->latest('id')->limit(60)->get(), 'last' => BackupDesk::last(), 'bad' => BackupDesk::trouble(), 'away' => (bool) BackupDesk::away(), 'c' => config('orderia.backup')]);
    }

    public function store(Request $r)
    {
        $b = BackupDesk::start($r->user());
        if (! $b) {
            return back()->withErrors(['backup' => __('A backup is already running.')]);
        }
        // Dijalankan selepas halaman dihantar, supaya browser tak menunggu.
        app()->terminating(fn () => BackupDesk::run($b));

        return redirect()->route('owner.backups');
    }

    public function download(Request $r, Backup $backup)
    {
        if (! Hash::check(is_string($r->input('current')) ? $r->input('current') : '', (string) $r->user()->password)) {
            throw ValidationException::withMessages(['current' => __('The current password is wrong.')]);
        }
        abort_unless($backup->status === 'ok' && $backup->here(), 404);
        Trail::note('access', 'export', 'export', name: 'backup');

        return response()->download($backup->path(), $backup->file, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private']);
    }
}
