<x-panel id="p-tarikh" :title="__('Choose dates')"><form action="{{ route('reports') }}">@if ($tab !== 'summary')<input type="hidden" name="tab" value="{{ $tab }}">@endif
    <div class="medan2"><label class="md">{{ __('From') }}<input type="date" name="from" required max="{{ today()->toDateString() }}" value="{{ $a->toDateString() }}"></label><label class="md">{{ __('Until') }}<input type="date" name="to" required max="{{ today()->toDateString() }}" value="{{ $b->toDateString() }}"></label></div>
    <p class="kelabu petua">{{ __('Up to one year in one report.') }}</p>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Show report') }}</button></div></form></x-panel>
