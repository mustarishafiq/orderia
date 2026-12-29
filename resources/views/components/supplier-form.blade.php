@props(['s' => null])
<div class="medan2">
    <label class="md pj">{{ __('Supplier name') }}<input name="name" required maxlength="100" value="{{ old('name', $s?->name) }}"></label>
    <label class="md"><span>{{ __('Contact person') }} <small>{{ __('(optional)') }}</small></span><input name="contact" maxlength="100" value="{{ old('contact', $s?->contact) }}"></label>
    <label class="md"><span>{{ __('WhatsApp number') }} <small>{{ __('(optional)') }}</small></span><input name="phone" type="tel" inputmode="tel" value="{{ old('phone', $s?->phone ? nomborTelefon($s->phone) : '') }}"></label>
    <label class="md"><span>{{ __('Email') }} <small>{{ __('(optional)') }}</small></span><input name="email" type="email" maxlength="190" value="{{ old('email', $s?->email) }}"></label>
    <label class="md">{{ __('Days until goods arrive') }}<input name="lead_days" type="number" required min="0" max="365" inputmode="numeric" value="{{ old('lead_days', $s->lead_days ?? 7) }}"></label>
    <label class="md pj"><span>{{ __('Address') }} <small>{{ __('(optional)') }}</small></span><input name="address" maxlength="300" value="{{ old('address', $s?->address) }}"></label>
    <label class="md pj"><span>{{ __('Note') }} <small>{{ __('(optional)') }}</small></span><input name="note" maxlength="500" placeholder="{{ __('Example: bank account, minimum order') }}" value="{{ old('note', $s?->note) }}"></label>
    @if ($s)<label class="tik pj"><input type="checkbox" name="active" value="1" @checked($s->active)><span>{{ __('Still used') }}<small>{{ __('Untick to hide it from new purchases.') }}</small></span></label>@endif
</div>
