@extends('layouts.app')
@section('title', 'Payments')
@section('content')
<div class="page-head"><div><h1>Fine payments</h1><div class="sub">Valid payments in this view total <strong>{{ money($total) }}</strong>.</div></div></div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Receipt no., reference, member"></div>
        <div class="f"><label>Method</label><select name="method"><option value="">All</option>@foreach(\App\Models\FinePayment::METHODS as $k => $v)<option value="{{ $k }}" @selected(request('method')==$k)>{{ $v }}</option>@endforeach</select></div>
        <div class="f"><label>Status</label><select name="status"><option value="">All</option><option value="valid" @selected(request('status')=='valid')>Valid</option><option value="reversed" @selected(request('status')=='reversed')>Reversed</option></select></div>
        @include('circulation._date_filters')
        <div class="f"><button class="btn primary">Filter</button></div></form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>{!! sort_link('no', 'Receipt') !!}</th><th>{!! sort_link('date', 'Date') !!}</th><th>Member</th><th>Method</th><th>Reference</th><th class="num">{!! sort_link('amount', 'Amount') !!}</th><th>Status</th><th>Received by</th><th></th></tr></thead>
        <tbody>
        @forelse($payments as $p)
            <tr><td class="mono">{{ $p->receipt_no }}</td><td>{{ $p->paid_at->format('M d, Y H:i') }}</td><td><a href="{{ route('fines.member', $p->member_id) }}">{{ $p->member->full_name }}</a></td>
                <td>{{ \App\Models\FinePayment::METHODS[$p->method] }}</td><td>{{ $p->reference }}</td><td class="num">{{ money($p->amount) }}</td>
                <td><x-status :value="$p->status"/>@if($p->reversal_reason)<br><small>{{ $p->reversal_reason }}</small>@endif</td><td>{{ $p->receivedBy->name }}</td>
                <td><a class="btn sm ghost" target="_blank" href="{{ route('payments.receipt', $p) }}">🖨</a></td></tr>
        @empty <tr><td colspan="9" class="empty">No payments.</td></tr> @endforelse
        </tbody></table></div>
    {{ $payments->links() }}
</div>
@endsection
