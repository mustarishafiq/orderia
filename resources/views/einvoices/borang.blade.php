{{-- Butiran cukai pembeli, untuk staf dan untuk halaman awam. --}}
@php($t = old('type', $b['type']))
@php($v = fn ($k) => old($k, $b[$k] ?? ''))
    <section class="kd"><h2>{{ $awam ? __('Who is the e-Invoice for?') : __('Who is the buyer?') }}</h2>
        <div class="tiga">@foreach (['person' => ['orang', __('Individual')], 'company' => ['bank', __('Company')], 'foreign' => ['nota', __('Foreigner')]] as $k => [$i, $n])<label><input type="radio" name="type" value="{{ $k }}" @checked($t === $k)><x-ico :n="$i" s="24" /><span>{{ $n }}</span></label>@endforeach</div>
        <div class="medan2 ei-m2">
            <label class="md pj"><span class="bk-c">{{ __('Name') }}</span><input name="name" required maxlength="200" autocomplete="off" value="{{ $v('name') }}"></label>
            <label class="md"><span class="j-person">{{ __('MyKad number') }}</span><span class="j-company">{{ __('Company registration number') }}</span><span class="j-foreign">{{ __('Passport number') }}</span><input name="id_no" maxlength="20" autocomplete="off" autocapitalize="characters" value="{{ $v('id_no') }}"></label>
            <label class="md"><span>TIN <small class="j-person">{{ $awam ? __('(if you have one)') : __('(if the buyer has it)') }}</small><small class="j-foreign">{{ __('(optional)') }}</small></span><input name="tin" maxlength="16" autocomplete="off" autocapitalize="characters" value="{{ $v('tin') }}"></label>
            <label class="md pj j-company"><span>{{ __('SST number') }} <small>{{ __('(optional)') }}</small></span><input name="sst" maxlength="35" autocomplete="off" value="{{ $v('sst') }}"></label>
        </div></section>
    <section class="kd"><h2>{{ $awam ? __('Email and address') : __('Contact and address') }}</h2><div class="medan2">
        @unless ($awam && $o->phone)<label class="md">{{ __('Phone') }}<input name="phone" type="tel" required maxlength="20" inputmode="tel" autocomplete="off" value="{{ nomborTelefon($v('phone')) }}"></label>@endunless
        <label class="md {{ $awam && $o->phone ? 'pj' : '' }}"><span>{{ __('Email') }} <small>{{ __('(optional)') }}</small></span><input name="email" type="email" maxlength="190" autocomplete="off" value="{{ $v('email') }}"></label>
        <label class="md pj">{{ __('Address') }}<input name="address" required maxlength="300" autocomplete="off" value="{{ $v('address') }}"></label>
        <label class="md">{{ __('Postcode') }}<input name="postcode" required inputmode="numeric" pattern="[0-9]{5}" maxlength="5" autocomplete="off" value="{{ $v('postcode') }}"></label>
        <label class="md">{{ __('City') }}<input name="city" required maxlength="50" autocomplete="off" value="{{ $v('city') }}"></label>
        <label class="md pj">{{ __('State') }}<select name="state" required><option value="">{{ __('Choose a state') }}</option>@foreach (config('orderia.states') as $s)<option @selected($v('state') === $s)>{{ $s }}</option>@endforeach</select></label></div></section>
