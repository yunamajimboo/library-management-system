@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="page-head">
    <div><h1>Dashboard</h1><div class="sub">{{ now()->format('l, F d, Y') }} · live overview of library operations</div></div>
    <div class="actions">
        @can('circulation.checkout')<a class="btn primary" href="{{ route('checkout') }}">⇢ Check-out</a>@endcan
        @can('circulation.return')<a class="btn" href="{{ route('return') }}">⇠ Return</a>@endcan
        @can('members.create')<a class="btn" href="{{ route('members.create') }}">+ Member</a>@endcan
    </div>
</div>

<div class="kpis">
    <a class="kpi" href="{{ route('books.index') }}"><div class="label">Book titles</div><div class="value">{{ number_format($kpis['titles']) }}</div></a>
    <a class="kpi" href="{{ route('copies.index') }}"><div class="label">Book copies</div><div class="value">{{ number_format($kpis['copies']) }}</div><div class="hint">{{ $kpis['damaged_lost'] }} damaged / lost / repair</div></a>
    <a class="kpi success" href="{{ route('copies.index', ['status' => 'available']) }}"><div class="label">Available</div><div class="value">{{ number_format($kpis['available']) }}</div><div class="hint">{{ $kpis['on_hold'] }} on hold for reservations</div></a>
    <a class="kpi" href="{{ route('loans.index') }}"><div class="label">Borrowed</div><div class="value">{{ number_format($kpis['borrowed']) }}</div><div class="hint">{{ $kpis['due_today'] }} due today</div></a>
    <a class="kpi {{ $kpis['overdue'] ? 'danger' : '' }}" href="{{ route('loans.index', ['due' => 'overdue']) }}"><div class="label">Overdue</div><div class="value">{{ number_format($kpis['overdue']) }}</div></a>
    <a class="kpi" href="{{ route('members.index') }}"><div class="label">Registered members</div><div class="value">{{ number_format($kpis['members']) }}</div></a>
    <a class="kpi" href="{{ route('borrowings.index', ['from' => today()->toDateString()]) }}"><div class="label">Borrowed today</div><div class="value">{{ $kpis['borrowed_today'] }}</div></a>
    <a class="kpi" href="{{ route('returns.index', ['from' => today()->toDateString()]) }}"><div class="label">Returned today</div><div class="value">{{ $kpis['returned_today'] }}</div></a>
    <a class="kpi warning" href="{{ route('reservations.index') }}"><div class="label">Reserved</div><div class="value">{{ $kpis['reserved'] }}</div><div class="hint">{{ $kpis['ready'] }} ready for pickup</div></a>
    @can('fines.view')<a class="kpi" href="{{ route('fines.index') }}"><div class="label">Unpaid fines</div><div class="value" style="font-size:1.3rem">{{ money($kpis['outstanding']) }}</div><div class="hint">{{ money($kpis['collected_today']) }} collected today</div></a>@endcan
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h2 class="mb-0">Monthly borrowing and returning</h2><small class="muted">Last 12 months</small></div>
        <div class="chart-box"><canvas id="c-trend" role="img" aria-label="Books borrowed and returned per month"></canvas></div>
        @include('partials.chart-table', ['labels' => $charts['months'], 'series' => ['Borrowed' => $charts['borrowed'], 'Returned' => $charts['returned']]])
    </div>
    <div class="card">
        <div class="card-head"><h2 class="mb-0">Overdue books</h2><small class="muted">Loans overdue at each month end</small></div>
        <div class="chart-box"><canvas id="c-overdue" role="img" aria-label="Overdue loans at month end"></canvas></div>
        @include('partials.chart-table', ['labels' => $charts['months'], 'series' => ['Overdue loans' => $charts['overdue']]])
    </div>
    <div class="card">
        <div class="card-head"><h2 class="mb-0">Most borrowed books</h2><small class="muted">Last 12 months</small></div>
        <div class="chart-box"><canvas id="c-books" role="img" aria-label="Most borrowed books"></canvas></div>
        @include('partials.chart-table', ['labels' => $topBooks->pluck('title'), 'series' => ['Times borrowed' => $topBooks->pluck('c')]])
    </div>
    <div class="card">
        <div class="card-head"><h2 class="mb-0">Most active members</h2><small class="muted">Last 12 months</small></div>
        <div class="chart-box"><canvas id="c-members" role="img" aria-label="Most active members"></canvas></div>
        @include('partials.chart-table', ['labels' => $topMembers->pluck('name'), 'series' => ['Books borrowed' => $topMembers->pluck('c')]])
    </div>
    <div class="card">
        <div class="card-head"><h2 class="mb-0">Inventory by category</h2><small class="muted">Active copies</small></div>
        <div class="chart-box" style="height:{{ max(220, $byCategory->count() * 26 + 40) }}px"><canvas id="c-cat" role="img" aria-label="Copies per category"></canvas></div>
        @include('partials.chart-table', ['labels' => $byCategory->pluck('name'), 'series' => ['Copies' => $byCategory->pluck('c')]])
    </div>
    <div class="card flush">
        <div class="card-head"><h2>Overdue now</h2><a href="{{ route('loans.index', ['due' => 'overdue']) }}">All overdue →</a></div>
        <table class="table compact"><thead><tr><th>Member</th><th>Book</th><th>Due</th></tr></thead><tbody>
            @forelse($overdueList as $l)
                <tr><td><a href="{{ route('members.show', $l->member_id) }}">{{ $l->member->full_name }}</a></td><td>{{ \Illuminate\Support\Str::limit($l->copy->book->title, 34) }}</td>
                    <td class="nowrap">{{ $l->due_date->format('M d') }} <span class="badge overdue">{{ $l->daysOverdue() }}d</span></td></tr>
            @empty <tr><td colspan="3" class="empty">Nothing overdue.</td></tr> @endforelse
        </tbody></table>
        <div class="card-head" style="padding-top:.6rem"><h2>Latest check-outs</h2></div>
        <table class="table compact"><tbody>
            @foreach($recent as $l)
                <tr><td>{{ $l->borrowed_at->format('M d H:i') }}</td><td><a href="{{ route('members.show', $l->member_id) }}">{{ $l->member->full_name }}</a></td><td>{{ \Illuminate\Support\Str::limit($l->copy->book->title, 34) }}</td></tr>
            @endforeach
        </tbody></table>
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/chart.umd.min.js') }}"></script>
<script src="{{ asset('js/charts.js') }}?v=1"></script>
<script>
(() => {
    const d = @json($charts);
    lmsCharts.line('c-trend', d.months, [{ label: 'Borrowed', data: d.borrowed, slot: 0 }, { label: 'Returned', data: d.returned, slot: 1 }]);
    lmsCharts.line('c-overdue', d.months, [{ label: 'Overdue loans', data: d.overdue, slot: 0 }]);
    lmsCharts.hbar('c-books', @json($topBooks->pluck('title')), 'Times borrowed', @json($topBooks->pluck('c')));
    lmsCharts.hbar('c-members', @json($topMembers->pluck('name')), 'Books borrowed', @json($topMembers->pluck('c')));
    lmsCharts.hbar('c-cat', @json($byCategory->pluck('name')), 'Copies', @json($byCategory->pluck('c')));
})();
</script>
@endpush
