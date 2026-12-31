{{-- Buka atau tutup sekarang, untuk pembeli. Tekan untuk lihat waktu seminggu. Panelnya ada dalam x-awam. --}}
@props(['t'])
@if ($h = \App\Support\Hours::seen($t))<button type="button" @class(['wb', 'tutup' => ! $h->open()]) data-buka="p-waktu"><i></i><span>{{ $h->brief() }}</span><x-ico n="kanan" s="15" /></button>@endif
