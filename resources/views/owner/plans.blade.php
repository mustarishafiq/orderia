<x-layout :title="__('Subscriptions')" at="owner">
<x-pemilik-tab t="owner.plans" />
<div class="la-p"><div class="la-k"><div><h2>{{ __('Plans') }}</h2><p class="kelabu">{{ __('A new price applies from the next payment. Time already paid for does not change.') }}</p></div><button type="button" class="bt h" data-buka="p-pelan"><x-ico n="tambah" />{{ __('Add plan') }}</button></div>
<div class="pl-g dua-harga">@foreach ($plans as $i => $p)<x-pelan-kad :p="$p" :i="$i" :tutup="! $p->open"><p class="pl-k"><x-ico n="kedai" s="17" />{{ trans_choice(':n shop on this plan|:n shops on this plan', $p->live, ['n' => $p->live]) }}</p><button type="button" class="bt" data-buka="p-pelan{{ $p->id }}"><x-ico n="ubah" />{{ __('Edit') }}</button></x-pelan-kad>@endforeach</div></div>
@foreach ([null, ...$plans] as $p)
<x-panel id="p-pelan{{ $p?->id }}" :title="$p ? __('Edit :n', ['n' => $p->name]) : __('Add plan')"><form method="post" action="{{ $p ? route('owner.plan', $p) : route('owner.plan.new') }}">@csrf
    <div class="medan2"><label class="md pj">{{ __('Name') }}<input name="name" required maxlength="40" value="{{ $p?->name }}"></label>
        <label class="md">{{ __('A month (RM)') }}<input name="month" required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ $p ? number_format($p->month / 100, 2, '.', '') : '' }}"></label>
        <label class="md">{{ __('A year (RM)') }}<input name="year" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ $p?->year ? number_format($p->year / 100, 2, '.', '') : '' }}"></label>
        <label class="md pj">{{ __('Orders a month') }}<input name="orders" type="number" min="1" inputmode="numeric" value="{{ $p?->orders }}" placeholder="{{ __('No limit') }}"></label>
        <label class="md">{{ __('Staff logins') }}<input name="staff" type="number" min="1" inputmode="numeric" value="{{ $p?->staff }}" placeholder="{{ __('No limit') }}"></label>
        <label class="md">{{ __('Marketplace shops') }}<input name="shops" type="number" min="0" inputmode="numeric" value="{{ $p?->shops }}" placeholder="{{ __('No limit') }}"></label></div>
    <label class="suis"><input type="checkbox" role="switch" name="open" value="1" @checked($p?->open ?? true)><span>{{ __('On offer to shops') }}</span></label>
    <div class="panel-bawah">@if ($p && ! $p->live)<button class="bt x" name="_method" value="delete" formnovalidate><x-ico n="silang" />{{ __('Delete') }}</button>@else<button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button>@endif<button class="bt h" @if ($p) name="_method" value="put" @endif><x-ico n="ok" />{{ __('Save') }}</button></div></form></x-panel>
@endforeach
</x-layout>
