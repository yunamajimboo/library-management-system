<div class="table-wrap"><table class="table compact">
    <thead><tr><th>When</th><th>User</th><th>Event</th><th>Record</th><th>Description / changes</th></tr></thead>
    <tbody>
    @forelse($logs as $log)
        <tr>
            <td class="nowrap">{{ $log->created_at->format('M d, Y H:i:s') }}</td>
            <td>{{ $log->user?->name ?? 'System' }}</td>
            <td><span class="badge">{{ str_replace('_', ' ', $log->event) }}</span></td>
            <td class="nowrap">{{ $log->auditable_type }} #{{ $log->auditable_id }}</td>
            <td>{{ $log->description }}
                @if($log->event === 'updated' || $log->event === 'deactivated' || $log->event === 'inventory_adjusted')
                    @foreach(($log->new_values ?? []) as $k => $v)
                        <div><small><strong>{{ $k }}</strong>: <span class="muted">{{ \Illuminate\Support\Str::limit((string) ($log->old_values[$k] ?? '∅'), 60) }}</span> → {{ \Illuminate\Support\Str::limit((string) $v, 60) }}</small></div>
                    @endforeach
                @endif
                <a href="{{ route('audit.show', $log) }}"><small>details</small></a>
            </td>
        </tr>
    @empty <tr><td colspan="5" class="empty">No recorded activity.</td></tr> @endforelse
    </tbody>
</table></div>
