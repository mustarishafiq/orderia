@php($admin = Gate::check('admin'))
@php($bakti = rtrim(rtrim(number_format($p->rate * 100 / $p->value, 2), '0'), '.'))
<x-layout :title="__('Reward points')" at="points">
@if (! $p->on && ! $rows->total() && $q === '')
<section class="kd mg-m">
    <div class="mg-u" aria-hidden="true"><span><x-ico n="troli" s="26" /><b>{{ __('Buys for RM100') }}</b></span><x-ico n="kanan" /><span class="k2"><x-ico n="ganjar" s="26" /><b>{{ __('Gets :n points', ['n' => number_format($p->rate * 100)]) }}</b></span><x-ico n="kanan" /><span class="k3"><x-ico n="tag" s="26" /><b>{{ __(':rm off', ['rm' => rm(intdiv($p->rate * 10000, $p->value))]) }}</b></span></div>
    <h2>{{ __('Give buyers a reason to come back') }}</h2><p>{{ __('Buyers collect points each time an order is completed, then exchange them for a discount code. The code works in the online shop, in manual orders and at the counter.') }}</p>
    @if ($admin)<button type="button" class="bt h besar" data-buka="p-kadar"><x-ico n="ganjar" />{{ __('Set up points') }}</button>@else<p class="kelabu">{{ __('Only an admin can turn this on.') }}</p>@endif
</section>
@else
<section class="kd mg-h"><div class="mg-a"><i><x-ico n="ganjar" s="26" /></i><div><h2>{{ trans_choice(':n point for every RM1|:n points for every RM1', $p->rate, ['n' => number_format($p->rate)]) }}</h2><p class="kelabu">{{ __(':n points are worth RM1, so buyers get :p% back.', ['n' => number_format($p->value), 'p' => $bakti]) }} {{ $p->months ? __('Expire after :n months without buying.', ['n' => $p->months]) : __('Points do not expire.') }}</p>@unless ($p->on)<span class="st s-low">{{ __('Off, buyers are not collecting points') }}</span>@endunless</div>
    @if ($admin)<div class="mg-b"><button type="button" class="bt" data-buka="p-kadar"><x-ico n="tetapan" />{{ __('Settings') }}</button></div>@endif</div>
    <dl class="mg-f"><div><dt>{{ __('Held by customers') }}</dt><dd>{{ number_format($held) }}<small>{{ __('worth :rm', ['rm' => rm(\App\Support\PointDesk::worth($held, $p))]) }}</small></dd></div><div><dt>{{ __('Given this month') }}</dt><dd>{{ number_format($sum->given) }}</dd></div><div><dt>{{ __('Exchanged this month') }}</dt><dd>{{ number_format($sum->swapped) }}<small>{{ __('worth :rm', ['rm' => rm(\App\Support\PointDesk::worth((int) $sum->swapped, $p))]) }}</small></dd></div></dl></section>
<section class="kd jadual-kd mg-j">
    @if ($rows->total() > 5 || $q !== '')<form class="cari-baris" role="search"><label class="cari"><x-ico n="cari" /><span class="sr">{{ __('Search customers') }}</span><input type="search" name="search" value="{{ $q }}" placeholder="{{ __('Name, phone or city') }}"></label></form>@endif
    @foreach ($rows as $c)<a class="mg-o" href="{{ route('customers.show', $c) }}"><x-muka :u="$c" s="44" /><span><strong>{{ $c->name }}</strong><small>{{ nomborTelefon($c->phone) }}</small></span><span class="mg-w">@if ($c->last_point)<small>{{ __('Last points :d', ['d' => tarikh(\Illuminate\Support\Carbon::parse($c->last_point))]) }}</small>@endif</span><span class="mg-q"><b>{{ trans_choice(':n point|:n points', $c->points, ['n' => number_format($c->points)]) }}</b><small>{{ __('worth :rm', ['rm' => rm(\App\Support\PointDesk::worth($c->points, $p))]) }}</small></span><x-ico n="kanan" s="18" /></a>@endforeach
    @if ($rows->isEmpty())<div class="kosong besar"><x-ico :n="$q !== '' ? 'cari' : 'ganjar'" s="40" /><strong>{{ $q !== '' ? __('No customers match.') : __('Nobody has points yet.') }}</strong>@if ($q === '')<p>{{ __('Points appear here when the next order is completed.') }}</p>@endif</div>@endif
    {{ $rows->links('pager') }}
</section>
@endif
@if ($admin)
<x-panel id="p-kadar" :title="__('Reward points')" wide><form method="post" action="{{ route('points.update') }}" data-kadar-mata>@csrf @method('put')
    <label class="suis mg-x"><input type="checkbox" name="on" value="1" @checked(old('_token') ? old('on') : ($p->on || ! $rows->total()))><span>{{ __('Buyers collect points') }}</span></label>
    <div class="medan2"><label class="md">{{ __('Points for every RM1 spent') }}<input type="number" name="rate" required min="1" max="1000" inputmode="numeric" value="{{ old('rate', $p->rate) }}"></label>
        <label class="md">{{ __('Points that make RM1') }}<input type="number" name="value" required min="1" max="100000" inputmode="numeric" value="{{ old('value', $p->value) }}">@error('value')<em class="silap">{{ $message }}</em>@enderror</label>
        <label class="md">{{ __('Fewest points to exchange') }}<input type="number" name="min" required min="1" max="1000000" inputmode="numeric" value="{{ old('min', $p->min) }}"></label>
        <label class="md">{{ __('Points expire') }}<select name="months"><option value="">{{ __('Never') }}</option>@foreach (\App\Http\Controllers\PointController::MONTHS as $m)<option value="{{ $m }}" @selected((string) old('months', $p->months) === (string) $m)>{{ __('After :n months without buying', ['n' => $m]) }}</option>@endforeach</select></label></div>
    <p class="nota-kos mg-km"><x-ico n="ganjar" s="20" /><span data-km></span></p>
    <p class="kelabu">{{ __('Points count on the price of products after discounts, not on shipping. Marketplace orders do not get points. A new rate applies to orders completed after you save.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endif
</x-layout>
