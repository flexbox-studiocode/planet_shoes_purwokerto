{{--
    Rupiah money input.
    Renders a text input that shows "Rp150.000" (the Rp prefix via a span) while
    the submitted value stays a clean integer. Used by admin price/voucher forms.

    $name      input name (required)
    $value     raw numeric amount, e.g. "150000.00" or 150000 (optional)
    $id        optional id
    $label     optional label text
    $required  optional bool
    $prefix    prefix symbol, default "Rp"
    $suffix    suffix symbol (e.g. "%"), suppresses the Rp prefix when set
    $note      optional helper text
    $mode      "rupiah" (default) or "percent"
--}}
@php
    $__name = $name;
    $__id = $id ?? 'field-'.$__name;
    $__hasSuffix = isset($suffix) && $suffix !== null && $suffix !== '';
    $__mode = ($mode ?? 'rupiah') === 'percent' ? 'percent' : 'rupiah';
    $__raw = old($__name, $value ?? null);
    if ($__mode === 'percent') {
        $__display = $__raw === null || $__raw === '' ? '' : rtrim(rtrim(number_format((float) $__raw, 2, '.', ''), '0'), '.');
    } else {
        $__display = \App\Support\Money::rupiahInputValue($__raw);
    }
    $__required = $required ?? false;
@endphp
<div class="rupiah-field {{ $__hasSuffix || $__mode === 'percent' ? 'rupiah-field-suffix' : 'rupiah-field-prefix' }} {{ isset($class) ? $class : '' }}">
  @if(isset($label))<label for="{{ $__id }}">{{ $label }}</label>@endif
  <span class="rupiah-input-wrap">
    @unless($__hasSuffix)<span class="rupiah-prefix" aria-hidden="true">{{ $prefix ?? 'Rp' }}</span>@endunless
    <input id="{{ $__id }}" name="{{ $__name }}" type="text" inputmode="{{ $__mode === 'percent' ? 'decimal' : 'numeric' }}" data-rupiah="1" data-rupiah-mode="{{ $__mode }}"
      value="{{ $__display }}" @required($__required) autocomplete="off" @if($__mode === 'percent') maxlength="6" @endif>
    @if($__hasSuffix)<span class="rupiah-suffix" aria-hidden="true">{{ $suffix }}</span>@endif
  </span>
  @if(isset($note))<p class="muted">{{ $note }}</p>@endif
  @error($__name)<p class="form-error" role="alert">{{ $message }}</p>@enderror
</div>
