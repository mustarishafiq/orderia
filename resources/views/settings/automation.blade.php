@php
    use App\Models\Order;
    use App\Models\CourierRule;
    $pr = $p['process']; $ca = $p['cancel'];
    $pakai = array_diff_key($channels, array_flip($pr['skip']));
    $hari = [1, 2, 3, 5, 7, 14];
    in_array($ca['days'], $hari, true) || $hari = [...$hari, $ca['days']];
    $contoh = [['pin', __('Sabah, Sarawak and Labuan'), ['states' => CourierRule::EAST]], ['kotak', __('Heavy parcels'), ['kg_from' => 5]], ['duit', __('COD'), ['pays' => ['cod']]]];
@endphp
<x-layout :title="__('Automation')" at="settings" :back="route('settings')">
<div class="g2 sama au-2">
<section class="kd au">
    <div class="au-a"><i @class(['ikon-b', 'elok' => $pr['on']])><x-ico n="main" s="22" /></i><div><h2>{{ __('Process orders by themselves') }}</h2><p class="kelabu">{{ __('Once nothing holds an order back, it moves to processing without a click.') }}</p></div>
        <form method="post" action="{{ route('automation.process') }}" class="suis">@csrf @method('put')<input type="hidden" name="flip" value="1"><input type="checkbox" name="on" value="1" data-hantar @checked($pr['on']) aria-label="{{ __('Process orders by themselves') }}"></form></div>
    @if ($pr['on'])
    <ul class="au-s">
        <li><x-ico n="kedai" s="17" />{{ $pr['skip'] ? implode(', ', array_column($pakai, 'name')) : __('Every channel') }}</li>
        <li><x-ico n="bank" s="17" />{{ count($pr['pays']) === count(\App\Models\Order::PAY) ? __('Every kind of payment') : implode(', ', array_intersect_key(Order::payNames(), array_flip($pr['pays']))) }}</li>
        <li><x-ico n="duit" s="17" />{{ $pr['max'] ? __('Up to :b', ['b' => rm($pr['max'])]) : __('Any order total') }}</li>
    </ul>
    @if ($waiting)<div class="au-t"><span>{{ trans_choice(':n order was ready before this was on.|:n orders were ready before this was on.', $waiting, ['n' => number_format($waiting)]) }}</span><form method="post" action="{{ route('automation.catchup') }}">@csrf<button class="bt h"><x-ico n="main" />{{ __('Process now') }}</button></form></div>@endif
    <div class="au-b"><span class="kelabu">{{ __(':n moved today', ['n' => number_format($today['process'])]) }}</span><button type="button" class="bt" data-buka="p-proses"><x-ico n="tapis" />{{ __('Choose which orders') }}</button></div>
    @endif
</section>
<section class="kd au">
    <div class="au-a"><i @class(['ikon-b', 'elok' => $ca['on']])><x-ico n="jam" s="22" /></i><div><h2>{{ __('Cancel unpaid bank transfers') }}</h2><p class="kelabu">{{ __('The stock goes back to other buyers when the money never arrives.') }}</p></div>
        <form id="f-batal" method="post" action="{{ route('automation.cancel') }}" class="suis">@csrf @method('put')<input type="checkbox" name="on" value="1" data-hantar @checked($ca['on']) aria-label="{{ __('Cancel unpaid bank transfers') }}"></form></div>
    <label class="au-h"><span>{{ __('Cancel when not confirmed after') }}</span><select name="days" form="f-batal" data-hantar>@foreach ($hari as $h)<option value="{{ $h }}" @selected($ca['days'] === $h)>{{ trans_choice(':n day|:n days', $h, ['n' => $h]) }}</option>@endforeach</select></label>
    @if ($late)<p class="nota-kos"><x-ico n="amaran" s="18" /><span>{{ $ca['on'] ? trans_choice(':n order is past this and will be cancelled within the hour.|:n orders are past this and will be cancelled within the hour.', $late, ['n' => number_format($late)]) : trans_choice(':n order waiting now is already past this.|:n orders waiting now are already past this.', $late, ['n' => number_format($late)]) }} <a class="ln" href="{{ route('orders', ['tab' => 'hold', 'hold' => 'unpaid']) }}">{{ __('Check them') }}</a></span></p>@endif
    @if ($today['cancel'])<div class="au-b"><span class="kelabu">{{ __(':n cancelled today', ['n' => number_format($today['cancel'])]) }}</span></div>@endif
</section>
</div>
<section class="kd jadual-kd au-r"><div class="kh"><div><h2>{{ __('Choose the courier') }}</h2><p class="kelabu">{{ __('The first rule that fits is used. Marketplaces choose their own courier.') }}</p></div>@if ($rules->isNotEmpty())<button type="button" class="bt h" data-buka="p-baru" data-isi="{}"><x-ico n="tambah" />{{ __('Add rule') }}</button>@endif</div>
    @forelse ($rules as $x)
    @php($c = config("orderia.couriers.$x->courier")) @php($ada = isset($couriers[$x->courier]))
    <div @class(['rl', 'tutup' => ! $x->active || ! $ada])><b>{{ $loop->iteration }}</b><x-tanda :c="$c" s="40" />
        <div class="rl-n"><strong>{{ __($c['name']) }}</strong>@if (! $ada)<span class="st s-out">{{ __('Not used by this shop') }}</span>@endif
            <ul class="au-s">@forelse ($x->says() as [$i, $t])<li><x-ico :n="$i" s="16" />{{ $t }}</li>@empty<li><x-ico n="ok" s="16" />{{ __('Every order') }}</li>@endforelse</ul></div>
        <div class="rl-k"><form method="post" action="{{ route('automation.update', $x) }}" class="suis">@csrf @method('put')<input type="hidden" name="flip" value="1"><input type="checkbox" name="active" value="1" data-hantar @checked($x->active) aria-label="{{ __('Rule :n', ['n' => $loop->iteration]) }}"></form>
        <form method="post" action="{{ route('automation.raise', $x) }}">@csrf<button class="bt" @disabled($loop->first) aria-label="{{ __('Move rule :n up', ['n' => $loop->iteration]) }}" title="{{ __('Move up') }}"><x-ico n="atas" /></button></form>
        <button type="button" class="bt" data-buka="p-r{{ $x->id }}" aria-label="{{ __('Edit rule :n', ['n' => $loop->iteration]) }}"><x-ico n="ubah" /></button></div></div>
    @empty
    <div class="kosong"><x-ico n="lori" s="38" /><strong>{{ __('No rules yet') }}</strong><p>{{ __('Start with one of these, then choose the courier.') }}</p><div class="au-c">@foreach ($contoh as [$i, $n, $isi])<button type="button" class="bt l" data-buka="p-baru" data-isi="{{ json_encode($isi) }}"><x-ico :n="$i" />{{ $n }}</button>@endforeach<button type="button" class="bt" data-buka="p-baru" data-isi="{}"><x-ico n="tambah" />{{ __('Other rule') }}</button></div></div>
    @endforelse
    @if ($rules->isNotEmpty())
    <form method="post" action="{{ route('automation.usual') }}" class="rl lain">@csrf @method('put')<b><x-ico n="kanan" s="16" /></b><x-tanda :c="$couriers[$usual]" s="40" /><label class="rl-n" for="usual"><strong>{{ __('All other orders') }}</strong><span class="kelabu">{{ __('Used when no rule fits') }}</span></label><select id="usual" name="courier" data-hantar>@foreach ($couriers as $k => $c)<option value="{{ $k }}" @selected($usual === $k)>{{ __($c['name']) }}</option>@endforeach</select></form>
    <p class="gd-k kelabu">{{ __('Used for manual orders and Excel imports when the courier is left to Orderia. Booking still waits for you, so no money is spent by itself.') }} {{ __(':n chosen today.', ['n' => number_format($today['courier'])]) }}</p>
    @endif
</section>
<x-panel id="p-proses" :title="__('Choose which orders')" wide><form method="post" action="{{ route('automation.process') }}">@csrf @method('put')
    <fieldset class="cps"><legend>{{ __('Channels') }}</legend><div>@foreach ($channels as $k => $c)<label class="cp"><input type="checkbox" name="channels[]" value="{{ $k }}" @checked(! in_array($k, $pr['skip']))><span>{{ $c['name'] }}</span></label>@endforeach</div></fieldset>
    <fieldset class="cps"><legend>{{ __('Payment') }}</legend><div>@foreach (['cod' => __('COD'), 'bank' => __('Bank transfer, once confirmed'), 'paid' => __('Paid')] as $k => $n)<label class="cp"><input type="checkbox" name="pays[]" value="{{ $k }}" @checked(in_array($k, $pr['pays']))><span>{{ $n }}</span></label>@endforeach</div></fieldset>
    <label class="md"><span>{{ __('Big orders wait for a check, above (RM)') }} <small>{{ __('(optional)') }}</small></span><input name="max" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" placeholder="{{ __('No limit') }}" value="{{ old('max', $pr['max'] ? number_format($pr['max'] / 100, 2, '.', '') : '') }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
<x-panel id="p-baru" :title="__('Add rule')" wide><form method="post" action="{{ route('automation.store') }}" data-peraturan>@csrf @include('settings.rule', ['x' => null])
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@foreach ($rules as $x)
<x-panel :id="'p-r'.$x->id" :title="__('Edit rule :n', ['n' => $loop->iteration])" wide><form method="post" action="{{ route('automation.update', $x) }}" data-peraturan>@csrf @method('put') @include('settings.rule')
    <div class="panel-bawah"><button class="bt x kiri-b" formaction="{{ route('automation.destroy', $x) }}" name="_method" value="delete" formnovalidate><x-ico n="silang" />{{ __('Remove rule') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endforeach
</x-layout>
