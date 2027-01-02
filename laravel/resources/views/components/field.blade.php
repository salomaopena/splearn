{{-- Form field with label, hint and error. Password fields get a show/hide button and are never filled in again. --}}
@props(['name', 'label', 'type' => 'text', 'value' => '', 'hint' => null])
@php($id = 'f_'.$name)
@php($bad = $errors->has($name))
@php($described = trim(($bad ? $id.'_err ' : '').($hint ? $id.'_hint' : '')))
<div @class(['field', 'has-error' => $bad])>
  <label class="field__label" for="{{ $id }}">{{ $label }}</label>
  <div class="field__control">
    <input {{ $attributes->class('field__input') }} id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
      @if ($type !== 'password') value="{{ is_string($old = old($name, $value)) ? $old : '' }}" @endif
      @if ($bad) aria-invalid="true" @endif @if ($described) aria-describedby="{{ $described }}" @endif>
    @if ($type === 'password')
    <button class="field__toggle" type="button" data-toggle-password="{{ $id }}" aria-label="{{ __('auth.show_password') }}" data-hide-label="{{ __('auth.hide_password') }}" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
    @endif
  </div>
  @if ($hint)
  <small class="field__hint" id="{{ $id }}_hint">{{ $hint }}</small>
  @endif
  @error($name)
  <small class="field__error" id="{{ $id }}_err"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> {{ $message }}</small>
  @enderror
</div>
