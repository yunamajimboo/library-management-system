@extends('layouts.app')
@section('title', 'Current loans')
@section('content')
<div class="page-head"><div><h1>Books currently on loan</h1><div class="sub">Every borrowed physical copy and its due date.</div></div></div>
<div class="tabs">
    @foreach(['' => 'All', 'overdue' => 'Overdue', 'today' => 'Due today', 'soon' => 'Due soon'] as $k => $v)
        <a href="{{ route('loans.index', ['due' => $k ?: null, 'q' => request('q')]) }}" class="{{ request('due', '') === $k ? 'active' : '' }}">{{ $v }}</a>
    @endforeach
</div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0"><input type="hidden" name="due" value="{{ request('due') }}">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Member, title, accession no."></div>
        <div class="f"><button class="btn primary">Search</button></div></form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Copy</th><th>Title</th><th>Member</th><th>{!! sort_link('borrowed', 'Borrowed') !!}</th><th>{!! sort_link('due', 'Due') !!}</th><th>Overdue</th><th></th></tr></thead>
        <tbody>
        @forelse($loans as $l)
            <tr><td class="mono">{{ $l->copy->accession_number }}</td><td><a href="{{ route('books.show', $l->copy->book_id) }}">{{ $l->copy->book->title }}</a></td>
                <td><a href="{{ route('members.show', $l->member_id) }}">{{ $l->member->full_name }}</a><br><small>{{ $l->member->membershipType->name }} · {{ $l->member->phone }}</small></td>
                <td>{{ $l->borrowed_at->format('M d, Y') }}</td><td>{{ $l->due_date->format('M d, Y') }}</td>
                <td>@if($l->isOverdue())<span class="badge overdue">{{ $l->daysOverdue() }} days</span>@endif</td>
                <td class="nowrap">@can('circulation.return')<a class="btn sm" href="{{ route('return', ['barcode' => $l->copy->barcode]) }}">Return</a>@endcan
                    @can('circulation.renew')<form class="inline" method="post" action="{{ route('loans.renew', $l) }}">@csrf<button class="btn sm ghost" type="submit">Renew</button></form>@endcan</td></tr>
        @empty <tr><td colspan="7" class="empty">No loans in this view.</td></tr> @endforelse
        </tbody></table></div>
    {{ $loans->links() }}
</div>
@endsection
