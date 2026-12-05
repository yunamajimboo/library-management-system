<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $title }}</title>
<style>
    @page { margin: 18px 22px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #1d2939; }
    h1 { font-size: 14px; margin: 4px 0; } h2 { font-size: 11px; margin: 0; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th { background: #e8edf5; text-align: left; padding: 4px; border-bottom: 1px solid #98a2b3; }
    td { padding: 3px 4px; border-bottom: 1px solid #e3e8ef; }
    td.n, th.n { text-align: right; }
    tr.g td { background: #eef2f8; font-weight: bold; } tr.s td, tfoot td { font-weight: bold; background: #f6f8fb; }
    .meta { color: #667085; }
</style></head>
<body>
<h2>{{ setting('library_name') }}</h2><div class="meta">{{ setting('library_address') }}</div>
<h1>{{ $title }}</h1>
@foreach($meta as $m)<div class="meta">{{ $m }}</div>@endforeach
@php $num = fn($c) => in_array($c['type'] ?? 'text', ['int','money','pct']); $fmt = function($c, $v) { $t = $c['type'] ?? 'text'; if ($v === null || $v === '') return ''; return match($t) { 'money' => money($v), 'int' => number_format((float)$v), 'pct' => number_format((float)$v,1).'%', default => (string) $v }; }; @endphp
<table>
    <thead><tr>@foreach($columns as $c)<th class="{{ $num($c) ? 'n' : '' }}">{{ $c['label'] }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($rows as $r)
        @if(isset($r['_group']))<tr class="g"><td colspan="{{ count($columns) }}">{{ $r['_group'] }}</td></tr>
        @else<tr class="{{ isset($r['_subtotal']) ? 's' : '' }}">@foreach($columns as $k => $c)<td class="{{ $num($c) ? 'n' : '' }}">{{ isset($r['_subtotal']) && !$loop->first && empty($c['sum']) ? '' : $fmt($c, $r[$k] ?? null) }}</td>@endforeach</tr>@endif
    @endforeach
    </tbody>
    @if($totals)<tfoot><tr>@foreach($columns as $k => $c)<td class="{{ $num($c) ? 'n' : '' }}">{{ $loop->first ? $totals['_subtotal'] : (!empty($c['sum']) ? $fmt($c, $totals[$k]) : '') }}</td>@endforeach</tr></tfoot>@endif
</table>
<p class="meta">{{ setting('report_footer') }}</p>
</body></html>
