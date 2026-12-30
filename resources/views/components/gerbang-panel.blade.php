{{-- Borang kunci Billplz dan CHIP. Dipakai oleh kedai, dan oleh pemilik sistem untuk yuran. --}}
@props(['l', 'action'])
@foreach (\App\Models\GatewayLink::KINDS as $k => $g)
@php($ini = old('kind') === $k)
<x-panel id="p-{{ $k }}" :title="__('Connect :g', ['g' => $g['name']])"><form method="post" action="{{ $action }}" autocomplete="off">@csrf<input type="hidden" name="kind" value="{{ $k }}">
    <p class="kelabu">{{ $k === 'billplz' ? __('In Billplz, open Settings and copy the secret key and X Signature key. The collection ID is in Billing.') : __('In CHIP Collect, open Developers. Copy the brand ID and create a key.') }}</p>
    <label class="md">{{ __('Mode') }}<select name="mode"><option value="live" @selected(! ($ini ? old('mode') === 'test' : $l?->kind === $k && $l->test && ! $l->demo))>{{ __('Real payments') }}</option><option value="test" @selected($ini ? old('mode') === 'test' : $l?->kind === $k && $l->test && ! $l->demo)>{{ $k === 'billplz' ? __('Test account (Billplz Sandbox)') : __('Test key') }}</option></select></label>
    <label class="md">{{ $k === 'billplz' ? __('Collection ID') : __('Brand ID') }}<input name="account" required maxlength="80" autocomplete="off" autocapitalize="none" spellcheck="false" value="{{ $ini ? old('account') : ($l?->kind === $k ? $l->account : '') }}"></label>
    <label class="md">{{ __('Secret key') }}<input name="secret" type="password" required maxlength="300" autocomplete="new-password"></label>
    @if ($k === 'billplz')<label class="md">{{ __('X Signature key') }}<input name="sign" type="password" required maxlength="300" autocomplete="new-password"></label>@endif
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="sambung" />{{ __('Connect') }}</button></div></form></x-panel>
@endforeach
