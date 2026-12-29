@props(['id', 'title', 'wide' => false])
<dialog @class(['panel', 'lebar' => $wide]) id="{{ $id }}" aria-labelledby="{{ $id }}-t">
    <div class="panel-atas"><h2 id="{{ $id }}-t">{{ $title }}</h2><button type="button" class="bulat" data-tutup aria-label="{{ __('Close') }}"><x-ico n="silang" /></button></div>
    {{ $slot }}
</dialog>
