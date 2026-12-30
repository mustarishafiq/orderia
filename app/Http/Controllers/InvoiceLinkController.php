<?php

namespace App\Http\Controllers;

use App\Models\InvoiceLink;
use App\Support\Invoice\InvoiceError;
use App\Support\Invoice\MyInvois;
use App\Support\InvoiceAsk;
use App\Support\InvoiceDesk;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceLinkController extends Controller
{
    public function show(Request $r)
    {
        $t = $r->user()->team;
        $l = InvoiceLink::mine() ?? new InvoiceLink(['name' => $t->name, 'phone' => $t->phone, 'since' => today()->startOfMonth()] + $this->place($t->address));

        return view('einvoices.settings', ['l' => $l, 'demo' => MyInvois::demoOn(), 'msic' => config('einvoice.msic'), 'url' => InvoiceAsk::url($l)]);
    }

    /** Pecahkan alamat kedai kalau bentuknya "jalan, 43000 Kajang, Selangor". */
    private function place(?string $a): array
    {
        return preg_match('/^(.+?),?\s+(\d{5})\s+([^,]+),\s*(.+?)\.?$/', (string) $a, $m) ? ['address' => $m[1], 'postcode' => $m[2], 'city' => $m[3], 'state' => in_array($m[4], config('orderia.states'), true) ? $m[4] : null] : ['address' => $a];
    }

    public function save(Request $r)
    {
        $clean = fn ($k) => strtoupper(preg_replace('/[\s\-]/', '', is_string($r->input($k)) ? $r->input($k) : ''));
        $r->merge(['phone' => telefon($r->input('phone')), 'tin' => $clean('tin'), 'id_no' => $clean('id_no')]);
        $all = json_decode(file_get_contents(database_path('msic.json')), true);
        $d = $r->validate([
            'name' => 'required|string|max:150', 'tin' => ['required', 'regex:/^(?!EI)[A-Z]{1,2}\d{8,12}$/'], 'id_type' => ['required', Rule::in(['BRN', 'NRIC'])], 'id_no' => ['required', 'regex:/^\d{12}$/'],
            'sst' => 'nullable|string|max:35', 'msic' => ['required', Rule::in(array_map('strval', array_keys($all)))],
            'address' => 'required|string|max:300', 'postcode' => ['required', 'regex:/^\d{5}$/'], 'city' => 'required|string|max:50', 'state' => ['required', Rule::in(config('orderia.states'))],
            'phone' => ['required', 'regex:/^\d{8,15}$/'], 'email' => 'nullable|email:rfc|max:190', 'since' => 'required|date_format:Y-m-d|after:2024-07-31', 'auto' => 'boolean',
        ], ['tin.regex' => __('This TIN does not look right. Example: IG12345678901 or C12345678900.'), 'id_no.regex' => $r->input('id_type') === 'NRIC' ? __('A MyKad number has 12 digits.') : __('The new registration number has 12 digits.'), 'msic.in' => __('There is no such MSIC code.')]);
        $l = InvoiceLink::mine() ?? new InvoiceLink;
        $l->fill(['activity' => $all[$d['msic']], 'auto' => $r->boolean('auto'), 'sst' => $d['sst'] ?? null, 'email' => $d['email'] ?? null] + $d)->save();
        InvoiceDesk::fresh($l->team_id);

        return back()->with('ok', __('Saved.').($l->mode ? '' : ' '.__('Now connect your MyInvois account.')));
    }

    public function connect(Request $r)
    {
        $l = InvoiceLink::mine();
        if (! $l?->ready()) {
            return back()->withErrors(['name' => __('Fill in and save the tax details first.')]);
        }
        if (MyInvois::demoOn()) {
            $l->update(['mode' => 'demo', 'broken_at' => null, 'checked_at' => now()]);

            return back()->with('ok', __('Trial mode is on. Nothing is sent to LHDN.'));
        }
        $d = $r->validate(['mode' => ['required', Rule::in(['sandbox', 'production'])], 'client_id' => 'required|string|max:200', 'client_secret' => 'required|string|max:200']);
        $l->fill(array_map('trim', $d));
        try {
            $api = MyInvois::for($l);
            $api->check();
            if (! $api->matches($l->tin, $l->id_type, $l->id_no)) {
                return back()->withErrors(['tin' => __('LHDN has no record of this TIN with this ID number.')])->withInput($r->except('client_secret'));
            }
        } catch (InvoiceError $e) {
            return back()->withErrors(['client_id' => $e->getMessage()])->withInput($r->except('client_secret'));
        }
        $l->fill(['broken_at' => null, 'checked_at' => now()])->save();
        InvoiceDesk::fresh($l->team_id);

        return back()->with('ok', __('Connected to MyInvois.'));
    }

    /** Hidupkan atau tutup halaman permintaan pembeli. */
    public function ask(Request $r)
    {
        $l = InvoiceLink::live() ?? abort(404);
        $l->update(['ask' => $r->boolean('ask'), 'ask_auto' => $r->boolean('ask_auto')]);
        $l->ask && InvoiceAsk::code($l);

        return back()->with('ok', __('Saved.'));
    }

    /** Poster untuk kaunter. */
    public function poster(Request $r)
    {
        $u = InvoiceAsk::url(InvoiceLink::live()) ?? abort(404);

        return view('einvoices.poster', ['url' => $u, 'team' => $r->user()->team]);
    }

    /** Dokumen lama dan butiran kedai disimpan. Hanya kunci yang dibuang. */
    public function disconnect()
    {
        InvoiceLink::mine()?->update(['mode' => null, 'client_id' => null, 'client_secret' => null, 'broken_at' => null]);

        return back()->with('ok', __('MyInvois disconnected.'));
    }
}
