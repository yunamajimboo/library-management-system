@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'options' => null, 'required' => false, 'help' => null, 'class' => '', 'placeholder' => null, 'empty' => '— Select —', 'attrs' => []])
@php
    $dot = str_replace(['[', ']'], ['.', ''], $name);
    $val = old($dot, $value);
@endphp
<div class="field {{ $class }} {{ $errors->has($dot) ? 'has-error' : '' }}">
    @if ($label && $type !== 'checkbox')<label for="f_{{ $dot }}" class="{{ $required ? 'req' : '' }}">{{ $label }}</label>@endif
    @if ($options !== null)
        <select name="{{ $name }}" id="f_{{ $dot }}" @if($required) required @endif {{ $attributes }}>
            @if ($empty !== false)<option value="">{{ $empty }}</option>@endif
            @foreach ($options as $k => $v)
                <option value="{{ $k }}" @selected((string) $val === (string) $k)>{{ $v }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea name="{{ $name }}" id="f_{{ $dot }}" @if($required) required @endif placeholder="{{ $placeholder }}" {{ $attributes }}>{{ $val }}</textarea>
    @elseif ($type === 'checkbox')
        <input type="hidden" name="{{ $name }}" value="0">
        <label class="check"><input type="checkbox" name="{{ $name }}" value="1" id="f_{{ $dot }}" @checked($val) {{ $attributes }}> {{ $label }}</label>
    @else
        <input type="{{ $type }}" name="{{ $name }}" id="f_{{ $dot }}" value="{{ $type === 'file' || $type === 'password' ? '' : $val }}" placeholder="{{ $placeholder }}" @if($required) required @endif {{ $attributes }}>
    @endif
    @if ($help)<div class="help">{{ $help }}</div>@endif
    @error($dot)<div class="error">{{ $message }}</div>@enderror
</div>
