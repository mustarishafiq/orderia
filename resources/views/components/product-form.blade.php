@props(['p' => null, 'bundle' => false, 'gudang' => collect(), 'rak' => null])
<div class="medan2">
    <label class="foto pj"><x-pic :p="$p" name="+" s="72" data-lihat /><span><strong>{{ $p?->photo ? __('Change photo') : __('Add photo') }}</strong><small>{{ __('JPG, PNG or WebP') }}</small></span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-foto class="sr"></label>
    <label class="md pj">{{ $bundle ? __('Bundle name') : __('Product name') }}<input name="name" required maxlength="120" @if ($bundle) placeholder="{{ __('Example: Raya gift set') }}" @endif value="{{ old('name', $p?->name) }}"></label>
    <label class="md">{{ __('Variant') }}<input name="variant" maxlength="60" placeholder="{{ $bundle ? __('Example: Box of 3') : __('Example: 240 g') }}" value="{{ old('variant', $p?->variant) }}"></label>
    <label class="md">SKU<input name="sku" required maxlength="60" autocapitalize="characters" value="{{ old('sku', $p?->sku) }}"></label>
    <label class="md"><span>{{ __('Barcode') }} <small>{{ __('(optional)') }}</small></span><input name="barcode" maxlength="60" autocapitalize="characters" autocomplete="off" placeholder="{{ __('Scan or type it') }}" value="{{ old('barcode', $p?->barcode) }}" data-tahan-enter></label>
    @unless ($bundle || ($p && $gudang->isNotEmpty()))<label class="md"><span>{{ __('Shelf') }} <small>{{ __('(optional)') }}</small></span><input name="shelf" maxlength="30" placeholder="{{ __('Example: A-03') }}" value="{{ old('shelf', $rak) }}"></label>@endunless
    <label class="md">{{ __('Price (RM)') }}<input name="price" required inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ old('price', $p ? number_format($p->price / 100, 2, '.', '') : '') }}"></label>
    @unless ($bundle)<label class="md">{{ __('Cost (RM)') }}<input name="cost" inputmode="decimal" pattern="[0-9]+(\.[0-9]{1,2})?" value="{{ old('cost', $p ? number_format($p->cost / 100, 2, '.', '') : '') }}"></label>@endunless
    @unless ($p || $bundle)<label class="md">{{ __('Stock on the shelf') }}<input name="on_hand" type="number" min="0" inputmode="numeric" value="{{ old('on_hand') }}"></label>@endunless
    @unless ($p || $bundle)<x-gudang :all="$gudang" :label="__('Warehouse')" />@endunless
    <label class="md">{{ __('Warn me when stock reaches') }}<input name="low_at" type="number" min="0" inputmode="numeric" value="{{ old('low_at', $p?->low_at) }}"></label>
    <label class="md">{{ __('Weight (g)') }}<input name="grams" type="number" min="0" max="30000" inputmode="numeric" @if ($bundle) placeholder="{{ __('Added up from the contents') }}" @endif value="{{ old('grams', $p?->grams ?: '') }}"></label>
    <label class="md"><span>{{ __('Category') }} <small>{{ __('(optional)') }}</small></span><input name="category" maxlength="40" autocomplete="off" placeholder="{{ __('Example: Sambal') }}" value="{{ old('category', $p?->category) }}"></label>
    <label class="md pj"><span>{{ __('Description for the online shop') }} <small>{{ __('(optional)') }}</small></span><textarea name="about" rows="3" maxlength="1000" placeholder="{{ __('Ingredients, how long it keeps, size and so on.') }}">{{ old('about', $p?->about) }}</textarea></label>
    <input type="hidden" name="shop" value="0"><label class="tik pj"><input type="checkbox" name="shop" value="1" @checked(old('shop', $p?->shop ?? true))><span>{{ __('Show in the online shop') }}</span></label>
    @if ($p)<label class="tik pj"><input type="checkbox" name="active" value="1" @checked($p->active)><span>{{ __('Still sold') }}<small>{{ __('Untick to hide it from new orders. Old orders keep it.') }}</small></span></label>@endif
</div>
