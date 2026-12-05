@props(['value', 'label' => null])
<span class="badge {{ $value }}">{{ $label ?? ucwords(str_replace('_', ' ', (string) $value)) }}</span>
