{{-- Panel ubah stok. Dibuka oleh butang data-laras. --}}
@can('stock')
<x-panel id="p-laras" :title="__('Change stock')"><form method="post" data-url="{{ route('stock.adjust', '__') }}">@csrf<input type="hidden" name="warehouse">
    <p><strong data-nama></strong><br><span class="kelabu"><span data-gudang></span>{{ __('On the shelf') }}: <span data-ada></span></span></p>
    <div class="tiga">@foreach (['in' => ['tambah', __('Add')], 'out' => ['tolak', __('Take out')], 'count' => ['semula', __('Recount')]] as $k => [$i, $n])<label><input type="radio" name="kind" value="{{ $k }}" @checked($k === 'in')><x-ico :n="$i" /><span>{{ $n }}</span></label>@endforeach</div>
    <label class="md">{{ __('Quantity') }}<input type="number" name="qty" required min="0" max="9999999" inputmode="numeric"></label>
    <label class="md"><span>{{ __('Note') }} <small>{{ __('(optional)') }}</small></span><input name="note" maxlength="200" placeholder="{{ __('Example: from supplier, damaged') }}"></label>
    <div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h"><x-ico n="ok" />{{ __('Save stock') }}</button></div></form></x-panel>
@endcan
