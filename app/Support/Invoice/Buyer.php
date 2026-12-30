<?php

namespace App\Support\Invoice;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Butiran cukai pembeli daripada borang, sama untuk borang staf dan borang awam. */
class Buyer
{
    /**
     * @param  ?string  $phone  Telefon yang dah disahkan. Kalau diberi, borang tak perlu bertanya.
     * @return array<string,string>
     */
    public static function from(Request $r, ?string $phone = null): array
    {
        $clean = fn ($k) => strtoupper(preg_replace('/[\s\-]/', '', is_string($r->input($k)) ? $r->input($k) : ''));
        $r->merge(['phone' => $phone ?? telefon(is_string($r->input('phone')) ? $r->input('phone') : ''), 'tin' => $clean('tin') ?: null, 'id_no' => $clean('id_no') ?: null]);
        $t = $r->input('type');
        $d = $r->validate([
            'type' => ['required', Rule::in(['person', 'company', 'foreign'])], 'name' => 'required|string|max:200',
            'tin' => [$t === 'company' ? 'required' : 'nullable', 'regex:/^(?!EI)[A-Z]{1,2}\d{8,12}$/'],
            'id_no' => [$t === 'person' ? 'required_without:tin' : 'required', 'nullable', $t === 'foreign' ? 'regex:/^[A-Z0-9]{5,12}$/' : 'regex:/^\d{12}$/'],
            'sst' => 'nullable|string|max:35', 'phone' => ['required', 'regex:/^\d{8,15}$/'], 'email' => 'nullable|email:rfc|max:190',
            'address' => 'required|string|max:300', 'postcode' => ['required', 'regex:/^\d{5}$/'], 'city' => 'required|string|max:50', 'state' => ['required', Rule::in(config('orderia.states'))],
        ], [
            'tin.required' => __('A company needs its TIN.'), 'tin.regex' => __('This TIN does not look right. Example: IG12345678901 or C12345678900.'),
            'id_no.required_without' => __('Enter the MyKad number or the TIN.'), 'id_no.required' => $t === 'company' ? __('Enter the registration number.') : __('Enter the passport number.'),
            'id_no.regex' => $t === 'person' ? __('A MyKad number has 12 digits.') : ($t === 'company' ? __('The new registration number has 12 digits.') : __('This passport number does not look right.')),
        ]);

        return [
            'type' => $t, 'tin' => $d['tin'] ?? ['person' => 'EI00000000010', 'foreign' => 'EI00000000020'][$t],
            'id_type' => ['person' => 'NRIC', 'company' => 'BRN', 'foreign' => 'PASSPORT'][$t], 'id_no' => $d['id_no'] ?? str_repeat('0', 12),
            'sst' => $t === 'company' && ! empty($d['sst']) ? $d['sst'] : 'NA', 'email' => $d['email'] ?? '',
        ] + array_intersect_key($d, array_flip(['name', 'phone', 'address', 'postcode', 'city', 'state']));
    }

    /** Nilai ganti LHDN tak ditunjuk semula dalam borang. */
    public static function plain(array $b): array
    {
        str_starts_with($b['tin'] ?? '', 'EI') && $b['tin'] = '';
        ($b['id_no'] ?? '') === str_repeat('0', 12) && $b['id_no'] = '';
        ($b['sst'] ?? '') === 'NA' && $b['sst'] = '';

        return $b;
    }
}
