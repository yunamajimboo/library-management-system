@extends('layouts.app')
@section('title', 'Fines & penalties')
@section('content')
<div class="page-head"><div><h1>Fines and penalties</h1><div class="sub">Overdue fines and damaged / lost charges are assessed automatically at check-in.</div></div></div>
<div class="kpis">
    <div class="kpi"><div class="label">Assessed (filtered)</div><div class="value">{{ money($totals->amount) }}</div></div>
    <div class="kpi success"><div class="label">Paid</div><div class="value">{{ money($totals->paid) }}</div></div>
    <div class="kpi"><div class="label">Waived</div><div class="value">{{ money($totals->waived) }}</div></div>
    <div class="kpi warning"><div class="label">Outstanding</div><div class="value">{{ money($totals->amount - $totals->paid - $totals->waived) }}</div></div>
</div>
<div class="tabs">
    @foreach(['open' => 'Outstanding', 'paid' => 'Paid', 'waived' => 'Waived', 'cancelled' => 'Cancelled', 'all' => 'All'] as $k => $v)
        <a href="{{ route('fines.index', ['status' => $k]) }}" class="{{ $status === $k ? 'active' : '' }}">{{ $v }}</a>
    @endforeach
</div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0"><input type="hidden" name="status" value="{{ $status }}">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Fine no., member"></div>
        <div class="f"><label>Type</label><select name="type"><option value="">All</option>@foreach(\App\Models\Fine::TYPES as $k => $v)<option value="{{ $k }}" @selected(request('type')==$k)>{{ $v }}</option>@endforeach</select></div>
        @include('circulation._date_filters')
        <div class="f"><button class="btn primary">Filter</button></div></form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>{!! sort_link('no', 'Fine no.') !!}</th><th>{!! sort_link('date', 'Assessed') !!}</th><th>Member</th><th>Type</th><th>Description</th><th class="num">{!! sort_link('amount', 'Amount') !!}</th><th class="num">Paid</th><th class="num">{!! sort_link('balance', 'Balance') !!}</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($fines as $f)
            <tr><td class="mono">{{ $f->fine_no }}</td><td>{{ $f->assessed_on->format('M d, Y') }}</td>
                <td><a href="{{ route('fines.member', $f->member_id) }}">{{ $f->member->full_name }}</a></td>
                <td>{{ \App\Models\Fine::TYPES[$f->type] }}</td><td><small>{{ $f->description }}</small></td>
                <td class="num">{{ money($f->amount) }}</td><td class="num">{{ money($f->amount_paid) }}</td><td class="num"><strong>{{ money($f->balance()) }}</strong></td><td><x-status :value="$f->status"/></td></tr>
        @empty <tr><td colspan="9" class="empty">No fines.</td></tr> @endforelse
        </tbody></table></div>
    {{ $fines->links() }}
</div>
@endsection
