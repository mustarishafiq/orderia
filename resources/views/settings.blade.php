@php($mine = $team->couriers())
<x-layout :title="__('Settings')" at="settings">
<div class="g2 sama">
<form method="post" class="gl">@csrf @method('put')
    <section class="kd"><h2>{{ __('Shop profile') }}</h2><p class="kelabu">{{ __('Printed on every label as the sender.') }}</p><div class="medan2">
        <label class="md pj-f">{{ __('Shop name') }}<input name="name" required maxlength="80" value="{{ old('name', $team->name) }}"></label>
        <label class="md pj-f">{{ __('Phone') }}<input name="phone" type="tel" maxlength="20" value="{{ nomborTelefon(old('phone', $team->phone)) }}"></label>
        <label class="md pj">{{ __('Address') }}<input name="address" maxlength="300" value="{{ old('address', $team->address) }}"></label>
        <label class="md pj"><span>{{ __('Message at the bottom of receipts') }} <small>{{ __('(optional)') }}</small></span><textarea name="receipt" rows="2" maxlength="200" placeholder="{{ __('Thank you for shopping with us!') }}">{{ old('receipt', $team->settings['receipt'] ?? '') }}</textarea></label></div></section>
    <section class="kd"><h2>{{ __('Couriers and shipping charge') }}</h2><p class="kelabu">{{ __('The charge is filled in for you in every manual order.') }}</p>
        <div class="baris">@foreach (array_filter(config('orderia.couriers'), fn ($c) => empty($c['hidden'])) as $k => $c)<div class="kur"><label><input type="checkbox" name="couriers[]" value="{{ $k }}" @checked(isset($mine[$k]))><x-tanda :c="$c" s="38" /><strong>{{ __($c['name']) }}</strong></label><label class="caj"><span>RM</span><input name="fee[{{ $k }}]" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ number_format(($mine[$k] ?? $c)['fee'] / 100, 2, '.', '') }}" aria-label="{{ __('Shipping charge for :c', ['c' => __($c['name'])]) }}"></label></div>@endforeach</div>
        <button class="bt h"><x-ico n="ok" />{{ __('Save settings') }}</button></section>
</form>
<div class="gl">
@php($baris = [
    ['automation', 'main', __('Automation'), $auto ? 1 : 0, $auto ? Str::ucfirst(implode(', ', array_map(Str::lcfirst(...), $auto))) : __('Process orders and choose couriers')],
    ['courier', 'lori', __('Courier booking'), $link ? ($link->broken_at ? 2 : 1) : 0, ! $link ? __('EasyParcel is not connected') : 'EasyParcel, '.Str::lcfirst($link->broken_at ? __('Connection expired') : ($link->demo ? __('Trial mode') : __('Connected')))],
    ['warehouses', 'gudang', __('Warehouses'), $gudang->count() > 1 ? 1 : 0, Str::limit($gudang->pluck('name')->implode(', '), 60), trans_choice(':n warehouse|:n warehouses', $gudang->count(), ['n' => $gudang->count()])],
    ['notices', 'hantar', __('Messages to buyers'), $wa?->broken_at ? 2 : ($plan ? 1 : 0), $wa ? ($wa->broken_at ? __('WhatsApp needs to be connected again') : ($wa->demo ? __('WhatsApp in trial mode') : __('WhatsApp connected'))) : __('WhatsApp not connected')],
    ['gateway', 'kad', __('Online payment'), $gerbang ? ($gerbang->broken_at ? 2 : 1) : 0, $gerbang ? ($gerbang->demo ? __('Trial mode') : $gerbang->name().', '.Str::lcfirst($gerbang->broken_at ? __('Connection expired') : $gerbang->modeName())) : __('Billplz or CHIP is not connected')],
    ['einvoice.link', 'invois', __('e-Invoice'), $ei?->mode ? ($ei->broken_at ? 2 : 1) : 0, 'MyInvois, '.Str::lcfirst($ei?->broken_at ? __('Connection expired') : ($ei?->modeName() ?? __('Not connected')))],
])
<section class="kd"><h2>{{ __('Features and connections') }}</h2>
    <div class="st-b">@foreach ($baris as $b)@php([$ke, $i, $t, $h, $d] = $b)<a href="{{ route($ke) }}"><i class="ikon-g {{ ['w-kl', 'w-hi', 'w-me'][$h] }}"><x-ico :n="$h === 2 ? 'amaran' : $i" s="21" /></i><span><strong>{{ $t }}</strong><small>{{ $d }}</small></span><span class="st {{ ['s-off', 'b-ok', 's-out'][$h] }}">{{ $b[5] ?? [__('Off'), __('On'), __('Problem')][$h] }}</span><x-ico n="kanan" s="16" /></a>@endforeach</div></section>
<section class="kd" id="staff"><div class="kh"><h2>{{ __('Staff and access') }}</h2><button class="bt l" data-buka="p-staf"><x-ico n="tambah" />{{ __('Add staff') }}</button></div>
    @if ($i = session('invite'))<x-jemputan :i="$i" />@endif
    <div class="baris">@foreach ($staff as $u)<div class="pr"><x-muka :u="$u" s="44" /><div><strong>{{ $u->name }}</strong><span class="kelabu">{{ $u->email ?? __('Has not joined yet') }}</span></div><span class="st {{ $u->active ? ['admin' => 'o-ready', 'sales' => 'o-new', 'store' => 'o-processing'][$u->role] : 's-off' }}">{{ $u->active ? $u->roleName() : __('Closed') }}</span><button class="bt" data-buka="p-s{{ $u->id }}" aria-label="{{ __('Edit :n', ['n' => $u->name]) }}"><x-ico n="ubah" /></button></div>@endforeach</div>
    <dl class="peranan"><dt>{{ __('Admin') }}</dt><dd>{{ __('Everything, including products, prices and staff.') }}</dd><dt>{{ __('Sales') }}</dt><dd>{{ __('Creates orders, confirms payments and handles customers.') }}</dd><dt>{{ __('Store') }}</dt><dd>{{ __('Processes, packs and hands over parcels, and updates stock.') }}</dd></dl>
</section></div></div>
<x-panel id="p-staf" :title="__('Add staff')"><form method="post" action="{{ route('staff.store') }}">@csrf<label class="md">{{ __('Name') }}<input name="name" required maxlength="80"></label><label class="md">{{ __('Role') }}<select name="role"><option value="sales">{{ __('Sales') }}</option><option value="store">{{ __('Store') }}</option><option value="admin">{{ __('Admin') }}</option></select></label><div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Add and get link') }}</button></div></form></x-panel>
@foreach ($staff as $u)
<x-panel id="p-s{{ $u->id }}" :title="$u->name"><form method="post" action="{{ route('staff.update', $u) }}">@csrf<label class="md">{{ __('Name') }}<input name="name" required maxlength="80" value="{{ $u->name }}"></label><label class="md">{{ __('Role') }}<select name="role">@foreach (['sales' => __('Sales'), 'store' => __('Store'), 'admin' => __('Admin')] as $k => $n)<option value="{{ $k }}" @selected($u->role === $k)>{{ $n }}</option>@endforeach</select></label><label class="tik"><input type="checkbox" name="active" value="1" @checked($u->active)><span>{{ __('Can log in') }}</span></label><div class="panel-bawah">@if ($u->active && ! $u->is(auth()->user()))<button class="bt" formaction="{{ route('staff.invite', $u) }}" name="_method" value="post" formnovalidate><x-ico n="salin" />{{ __('New login link') }}</button>@endif<button class="bt h" name="_method" value="put"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endforeach
</x-layout>
