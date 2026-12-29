@props(['s' => null, 'staff', 'usual', 'login' => false])
<div class="borang2" data-penjual>
    @if ($staff->isNotEmpty())<label class="md">{{ __('Who is this?') }}<select name="user"><option value="">{{ __('An agent outside the shop') }}</option>@foreach ($staff as $u)<option value="{{ $u->id }}" @selected($s?->user_id === $u->id)>{{ $u->name }}, {{ $u->roleName() }}</option>@endforeach</select></label>@endif
    <div class="medan2"><label class="md" data-nama>{{ __('Name') }}<input name="name" maxlength="80" autocomplete="off" value="{{ $s?->name }}"></label>
    <label class="md"><span>{{ __('Phone') }} <small>{{ __('(optional)') }}</small></span><input name="phone" inputmode="tel" maxlength="20" autocomplete="off" value="{{ $s?->phone ? nomborTelefon($s->phone) : '' }}"></label></div>
    <x-kadar :r="$s" :usual="$usual" />
    <div class="medan2"><label class="md"><span>{{ __('Bank') }} <small>{{ __('(optional)') }}</small></span><input name="bank" maxlength="60" autocomplete="off" value="{{ $s?->bank }}"></label>
    <label class="md"><span>{{ __('Account number') }} <small>{{ __('(optional)') }}</small></span><input name="account" inputmode="numeric" maxlength="30" autocomplete="off" value="{{ $s?->account }}"></label></div>
    @if ($login)<label class="tik beri" data-login><input type="checkbox" name="login" value="1"><span>{{ __('Give this agent a login') }}<small>{{ __('They can enter orders and see only their own orders and commission.') }}</small></span></label>@endif
</div>
