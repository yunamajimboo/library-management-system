@extends('layouts.app')
@section('title', 'Reservations')
@section('content')
<div class="page-head"><div><h1>Reservations</h1><div class="sub">Queue is first-come, first-served by request date. Returned copies are held automatically for the next member.</div></div>
    @can('reservations.manage')<a class="btn primary" href="{{ route('reservations.create') }}">+ New reservation</a>@endcan</div>
<div class="tabs">
    @foreach(['active' => 'Active', 'pending' => 'Pending', 'ready' => 'Ready for pickup', 'fulfilled' => 'Fulfilled', 'cancelled' => 'Cancelled', 'expired' => 'Expired', 'all' => 'All'] as $k => $v)
        <a href="{{ route('reservations.index', ['status' => $k]) }}" class="{{ $status === $k ? 'active' : '' }}">{{ $v }}
            @if(!in_array($k, ['active','all']))<span class="badge">{{ $counts[$k] ?? 0 }}</span>@endif</a>
    @endforeach
</div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0"><input type="hidden" name="status" value="{{ $status }}">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Reservation no., member, title"></div>
        <div class="f"><button class="btn primary">Search</button></div></form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>{!! sort_link('no', 'No.') !!}</th><th>Book</th><th>Member</th><th>{!! sort_link('date', 'Reserved') !!}</th><th>Queue</th><th>Status</th><th>{!! sort_link('expires', 'Expires') !!}</th><th></th></tr></thead>
        <tbody>
        @forelse($reservations as $r)
            <tr><td class="mono">{{ $r->reservation_no }}</td>
                <td><a href="{{ route('books.show', $r->book_id) }}">{{ $r->book->title }}</a>@if($r->copy)<br><small class="mono">copy {{ $r->copy->accession_number }}</small>@endif</td>
                <td><a href="{{ route('members.show', $r->member_id) }}">{{ $r->member->full_name }}</a><br><small class="mono">{{ $r->member->member_code }}</small></td>
                <td>{{ $r->reserved_at->format('M d, Y H:i') }}</td>
                <td>{{ $r->status === 'pending' ? '#'.$r->queuePosition() : '' }}</td>
                <td><x-status :value="$r->status" :label="\App\Models\Reservation::STATUSES[$r->status]"/>
                    @if($r->status === 'ready')<br><small>notified {{ $r->notified_at?->format('M d') }}, hold until {{ $r->hold_until->format('M d, Y') }}</small>@endif
                    @if($r->cancel_reason)<br><small>{{ $r->cancel_reason }}</small>@endif</td>
                <td>{{ $r->status === 'ready' ? $r->hold_until->format('M d, Y') : $r->expires_at->format('M d, Y') }}</td>
                <td class="nowrap">
                    @if($r->status === 'ready') @can('circulation.checkout')<a class="btn sm primary" href="{{ route('checkout', ['member' => $r->member->member_code]) }}">Check out</a>@endcan @endif
                    @can('reservations.manage')@if(in_array($r->status, ['pending','ready']))
                        <form class="inline" method="post" action="{{ route('reservations.cancel', $r) }}" data-reason="Reason for cancelling this reservation">@csrf<input type="hidden" name="reason"><button class="btn sm ghost" type="submit">Cancel</button></form>
                    @endif @endcan</td></tr>
        @empty <tr><td colspan="8" class="empty">No reservations.</td></tr> @endforelse
        </tbody></table></div>
    {{ $reservations->links() }}
</div>
@endsection
