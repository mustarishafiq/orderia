<x-panel id="p-sebab" :title="__('Why it was not sent')">
    <div class="borang2"><p><strong data-siapa></strong><br><span class="kelabu"><span data-apa></span>, <span data-alamat></span></span></p>
    <p class="nota-kos"><x-ico n="amaran" s="18" /><span data-teks></span></p></div>
    <form method="post">@csrf<div class="panel-bawah"><button type="button" class="bt" data-tutup><x-ico n="silang" />{{ __('Close') }}</button><button class="bt h" data-lagi><x-ico n="semula" />{{ __('Send again') }}</button></div></form>
</x-panel>
