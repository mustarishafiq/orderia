<label class="md">{{ __('Warehouse name') }}<input name="label" required maxlength="60" placeholder="{{ __('Example: Johor warehouse') }}" value="{{ $w?->name }}"></label>
<div class="medan2"><div class="pj"><h3>{{ __('Address') }}</h3><p class="kelabu">{{ __('Where the courier collects parcels. Leave it empty if no courier comes here.') }}</p></div>
    <label class="md">{{ __('Person in charge') }}<input name="name" maxlength="80" autocomplete="off" value="{{ $w?->contact }}"></label>
    <label class="md">{{ __('Phone') }}<input name="phone" type="tel" maxlength="20" inputmode="tel" autocomplete="off" value="{{ nomborTelefon($w?->phone) }}"></label>
    <label class="md pj">{{ __('Address') }}<input name="address" maxlength="200" autocomplete="off" value="{{ $w?->address }}"></label>
    <label class="md">{{ __('Postcode') }}<input name="postcode" inputmode="numeric" pattern="[0-9]{5}" maxlength="5" autocomplete="off" value="{{ $w?->postcode }}"></label>
    <label class="md">{{ __('City') }}<input name="city" maxlength="60" autocomplete="off" value="{{ $w?->city }}"></label>
    <label class="md pj">{{ __('State') }}<select name="state"><option value="">{{ __('Choose a state') }}</option>@foreach (config('orderia.states') as $s)<option @selected($w?->state === $s)>{{ $s }}</option>@endforeach</select></label></div>
