@props(['c' => null, 'email' => true])
<label class="md">{{ __('Name') }}<input name="name" required maxlength="100" autocomplete="off" value="{{ old('name', $c?->name) }}"></label>
<label class="md">{{ __('Phone') }}<input name="phone" type="tel" required maxlength="20" autocomplete="off" inputmode="tel" value="{{ old('phone') ? nomborTelefon(old('phone')) : nomborTelefon($c?->phone) }}"></label>
@if ($email)<label class="md pj"><span>{{ __('Email') }} <small>{{ __('(optional)') }}</small></span><input name="email" type="email" maxlength="190" autocomplete="off" value="{{ old('email', $c?->email) }}"></label>@endif
<label class="md pj">{{ __('Address') }}<input name="address" maxlength="300" autocomplete="off" value="{{ old('address', $c?->address) }}"></label>
<label class="md">{{ __('Postcode') }}<input name="postcode" inputmode="numeric" pattern="[0-9]{5}" maxlength="5" autocomplete="off" value="{{ old('postcode', $c?->postcode) }}"></label>
<label class="md">{{ __('City') }}<input name="city" maxlength="60" autocomplete="off" value="{{ old('city', $c?->city) }}"></label>
<label class="md pj">{{ __('State') }}<select name="state"><option value="">{{ __('Choose a state') }}</option>@foreach (config('orderia.states') as $s)<option @selected(old('state', $c?->state) === $s)>{{ $s }}</option>@endforeach</select></label>
