@extends('layouts.app')
@section('title', 'Return history')
@section('content')
<div class="page-head"><div><h1>Return transactions</h1></div>@can('circulation.return')<a class="btn primary" href="{{ route('return') }}">⇠ New return</a>@endcan</div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Return no., member"></div>
        @include('circulation._date_filters')
        <div class="f"><button class="btn primary">Filter</button> <a class="btn ghost" href="{{ route('returns.index') }}">Reset</a></div>
    </form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>{!! sort_link('no', 'Return no.') !!}</th><th>{!! sort_link('date', 'Date') !!}</th><th>Member</th><th class="num">Books</th><th class="num">{!! sort_link('charges', 'Charges') !!}</th><th>Processed by</th><th></th></tr></thead>
        <tbody>
        @forelse($returns as $r)
            <tr><td class="mono"><a href="{{ route('returns.show', $r) }}">{{ $r->return_no }}</a></td><td>{{ $r->returned_at->format('M d, Y H:i') }}</td>
                <td><a href="{{ route('members.show', $r->member_id) }}">{{ $r->member->full_name }}</a></td><td class="num">{{ $r->details_count }}</td>
                <td class="num">{{ $r->total_charges > 0 ? money($r->total_charges) : '—' }}</td><td>{{ $r->processedBy->name }}</td>
                <td><a class="btn sm ghost" target="_blank" href="{{ route('returns.receipt', $r) }}">🖨</a></td></tr>
        @empty <tr><td colspan="7" class="empty">No returns.</td></tr> @endforelse
        </tbody></table></div>
    {{ $returns->links() }}
</div>
@endsection
