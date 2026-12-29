@php
    use App\Models\CourierRule;
    use App\Models\Order;
    $n = fn (?int $v, int $by) => $v === null ? '' : rtrim(rtrim(number_format($v / $by, 2, '.', ''), '0'), '.');
    $barat = array_values(array_diff(config('orderia.states'), CourierRule::EAST));
    $k0 = $x?->courier ?? array_key_first($couriers);
@endphp
<fieldset class="cps"><legend>{{ __('Use this courier') }}</legend><div class="kurier kc">@foreach ($couriers + ($x ? [$x->courier => config("orderia.couriers.$x->courier")] : []) as $k => $c)<label><input type="radio" name="courier" value="{{ $k }}" @checked($k0 === $k) @disabled(! isset($couriers[$k]))><x-tanda :c="$c" s="26" /><strong>{{ __($c['name']) }}</strong></label>@endforeach</div></fieldset>
<p class="kelabu cps-n">{{ __('Fill in only what matters. What is left empty fits every order.') }}</p>
<fieldset class="cps"><legend>{{ __('Buyer\'s state') }}</legend>
    <div class="cps-k"><button type="button" class="bt" data-negeri="{{ json_encode($barat) }}"><x-ico n="pin" />{{ __('Peninsular Malaysia') }}</button><button type="button" class="bt" data-negeri="{{ json_encode(CourierRule::EAST) }}"><x-ico n="pin" />{{ __('Sabah, Sarawak and Labuan') }}</button></div>
    <div>@foreach (config('orderia.states') as $s)<label class="cp"><input type="checkbox" name="states[]" value="{{ $s }}" @checked(in_array($s, $x?->states ?? []))><span>{{ $s }}</span></label>@endforeach</div></fieldset>
<div class="medan2">
    <fieldset class="cps jl"><legend>{{ __('Parcel weight (kg)') }}</legend><label><span>{{ __('From') }}</span><input name="kg_from" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ $n($x?->min_grams, 1000) }}"></label><label><span>{{ __('Up to') }}</span><input name="kg_to" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ $n($x?->max_grams, 1000) }}"></label></fieldset>
    <fieldset class="cps jl"><legend>{{ __('Products total (RM)') }}</legend><label><span>{{ __('From') }}</span><input name="rm_from" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ $n($x?->min_total, 100) }}"></label><label><span>{{ __('Up to') }}</span><input name="rm_to" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ $n($x?->max_total, 100) }}"></label></fieldset>
    <fieldset class="cps"><legend>{{ __('Payment') }}</legend><div>@foreach (Order::payNames() as $k => $t)<label class="cp"><input type="checkbox" name="pays[]" value="{{ $k }}" @checked(in_array($k, $x?->pays ?? []))><span>{{ $t }}</span></label>@endforeach</div></fieldset>
    <fieldset class="cps"><legend>{{ __('Channels') }}</legend><div>@foreach (array_filter(config('orderia.channels'), fn ($c) => $c['manual']) as $k => $c)<label class="cp"><input type="checkbox" name="channels[]" value="{{ $k }}" @checked(in_array($k, $x?->channels ?? []))><span>{{ $c['name'] }}</span></label>@endforeach</div></fieldset>
</div>
