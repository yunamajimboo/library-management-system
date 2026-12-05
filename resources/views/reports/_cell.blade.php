@php $type = $col['type'] ?? 'text'; @endphp
@if($v === null || $v === '')
@elseif($type === 'money'){{ money($v) }}
@elseif($type === 'int'){{ number_format((float) $v) }}
@elseif($type === 'pct'){{ number_format((float) $v, 1) }}%
@elseif($type === 'date'){{ preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $v) ? \Carbon\Carbon::parse($v)->format('M d, Y') : $v }}
@else{{ $v }}@endif
