@extends('layouts.app')
@section('title', 'Audit entry')
@section('content')
<div class="page-head"><h1>Audit entry #{{ $log->id }}</h1><a class="btn" href="{{ url()->previous() }}">Back</a></div>
<div class="card"><dl class="details">
    <dt>When</dt><dd>{{ $log->created_at->format('M d, Y H:i:s') }}</dd><dt>User</dt><dd>{{ $log->user?->name ?? 'System' }}</dd>
    <dt>Event</dt><dd>{{ $log->event }}</dd><dt>Record</dt><dd>{{ $log->auditable_type }} #{{ $log->auditable_id }}</dd>
    <dt>Description</dt><dd>{{ $log->description }}</dd><dt>IP address</dt><dd>{{ $log->ip_address }}</dd><dt>Browser</dt><dd><small>{{ $log->user_agent }}</small></dd>
</dl></div>
<div class="card flush"><table class="table"><thead><tr><th>Field</th><th>Previous value</th><th>New value</th></tr></thead><tbody>
    @foreach(collect(array_keys(($log->old_values ?? []) + ($log->new_values ?? []))) as $k)
        <tr><td class="mono">{{ $k }}</td><td>{{ is_array($log->old_values[$k] ?? null) ? json_encode($log->old_values[$k]) : ($log->old_values[$k] ?? '') }}</td>
            <td>{{ is_array($log->new_values[$k] ?? null) ? json_encode($log->new_values[$k]) : ($log->new_values[$k] ?? '') }}</td></tr>
    @endforeach
</tbody></table></div>
@endsection
