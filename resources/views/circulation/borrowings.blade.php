@extends('layouts.app')
@section('title', 'Borrowing history')
@section('content')
<div class="page-head"><div><h1>Borrowing transactions</h1><div class="sub">Complete history. Transactions are never deleted; mistakes are cancelled.</div></div>
    @can('circulation.checkout')<a class="btn primary" href="{{ route('checkout') }}">⇢ New check-out</a>@endcan</div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Transaction no., member, barcode"></div>
        @include('circulation._date_filters')
        <div class="f"><label>Status</label><select name="status"><option value="">All</option>@foreach(['open'=>'Open','partial'=>'Partially returned','closed'=>'Closed','cancelled'=>'Cancelled'] as $k=>$v)<option value="{{ $k }}" @selected(request('status')==$k)>{{ $v }}</option>@endforeach</select></div>
        <div class="f"><button class="btn primary">Filter</button> <a class="btn ghost" href="{{ route('borrowings.index') }}">Reset</a></div>
    </form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>{!! sort_link('no', 'Transaction') !!}</th><th>{!! sort_link('date', 'Date') !!}</th><th>Member</th><th class="num">{!! sort_link('items', 'Books') !!}</th><th>Status</th><th>Processed by</th><th></th></tr></thead>
        <tbody>
        @forelse($txns as $t)
            <tr><td class="mono"><a href="{{ route('borrowings.show', $t) }}">{{ $t->transaction_no }}</a></td><td>{{ $t->borrowed_at->format('M d, Y H:i') }}</td>
                <td><a href="{{ route('members.show', $t->member_id) }}">{{ $t->member->full_name }}</a> <small class="mono">{{ $t->member->member_code }}</small></td>
                <td class="num">{{ $t->details_count }}</td><td><x-status :value="$t->status"/></td><td>{{ $t->processedBy->name }}</td>
                <td><a class="btn sm ghost" target="_blank" href="{{ route('borrowings.receipt', $t) }}">🖨</a></td></tr>
        @empty <tr><td colspan="7" class="empty">No transactions.</td></tr> @endforelse
        </tbody></table></div>
    {{ $txns->links() }}
</div>
@endsection
