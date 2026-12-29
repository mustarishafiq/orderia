@php [$m, $demo] = [config("orderia.channels.$k"), $api::demo()]; @endphp
<div class="mk" style="--w: {{ $m['color'] }}"><x-tanda :c="$m" s="46" /><div><strong>{{ $m['name'] }}</strong><span class="kelabu">{{ $demo ? __('Sample shop with made-up orders') : ($api::configured() ? __('Log in, then come back here') : __('App keys are not set on this server yet')) }}</span></div>
    @if ($demo && $shops->where('market', $k)->contains('demo', true))<span class="st s-ok">{{ __('Added') }}</span>
    @elseif ($api::configured())<form method="post" action="{{ route('market.connect') }}">@csrf<input type="hidden" name="market" value="{{ $k }}"><button class="bt l"><x-ico n="{{ $demo ? 'main' : 'sambung' }}" />{{ $demo ? __('Try') : __('Connect') }}</button></form>@endif</div>
