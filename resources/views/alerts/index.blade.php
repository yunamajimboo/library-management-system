@extends('layouts.app')
@section('title', 'Alerts')
@section('content')
<div class="page-head"><div><h1>Notifications and alerts</h1><div class="sub">Generated automatically every day{{ $lastRun ? ' (last check '.$lastRun.')' : '' }}. Members are e-mailed when e-mail alerts are enabled in Settings.</div></div>
    <div class="actions">
        <form method="post" action="{{ route('alerts.run') }}" class="inline">@csrf<button class="btn">↻ Check now</button></form>
        <form method="post" action="{{ route('alerts.readAll', ['type' => request('type')]) }}" class="inline">@csrf<button class="btn">Mark all read</button></form>
    </div></div>
<div class="tabs">
    <a href="{{ route('alerts.index', ['show' => request('show')]) }}" class="{{ !request('type') ? 'active' : '' }}">All <span class="badge">{{ $counts->sum() }}</span></a>
    @foreach(\App\Services\AlertService::TYPES as $k => $v)
        <a href="{{ route('alerts.index', ['type' => $k, 'show' => request('show')]) }}" class="{{ request('type') === $k ? 'active' : '' }}">{{ $v }} <span class="badge">{{ $counts[$k] ?? 0 }}</span></a>
    @endforeach
</div>
<div class="card flush">
    <div style="padding:.8rem 1.2rem"><a href="{{ request()->fullUrlWithQuery(['show' => request('show', 'unread') === 'unread' ? 'all' : 'unread']) }}">{{ request('show', 'unread') === 'unread' ? 'Show read alerts too' : 'Show unread only' }}</a></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>When</th><th>Type</th><th>Alert</th><th>Member</th><th>E-mailed</th><th></th></tr></thead>
        <tbody>
        @forelse($alerts as $a)
            <tr style="{{ $a->read_at ? 'opacity:.6' : '' }}"><td class="nowrap">{{ $a->created_at->format('M d, H:i') }}</td>
                <td><span class="badge {{ $a->severity }}">{{ \App\Services\AlertService::TYPES[$a->type] ?? $a->type }}</span></td>
                <td><strong>{{ $a->title }}</strong><br><small>{{ $a->message }}</small></td>
                <td>@if($a->member)<a href="{{ route('members.show', $a->member) }}">{{ $a->member->full_name }}</a>@endif</td>
                <td>{{ $a->emailed_at?->format('M d H:i') ?? '—' }}</td>
                <td>@if(!$a->read_at)<form method="post" action="{{ route('alerts.read', $a) }}" class="inline">@csrf<button class="btn sm">Open</button></form>@elseif($a->url)<a class="btn sm ghost" href="{{ $a->url }}">Open</a>@endif</td></tr>
        @empty <tr><td colspan="6" class="empty">No alerts. Everything is on track.</td></tr> @endforelse
        </tbody></table></div>
    {{ $alerts->links() }}
</div>
@endsection
