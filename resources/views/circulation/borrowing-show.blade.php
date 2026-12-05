@extends('layouts.app')
@section('title', $txn->transaction_no)
@section('content')
<div class="page-head">
    <div><h1>Borrowing {{ $txn->transaction_no }}</h1><div class="sub">{{ $txn->borrowed_at->format('l, M d, Y H:i') }} · processed by {{ $txn->processedBy->name }} · <x-status :value="$txn->status"/></div></div>
    <div class="actions">
        <a class="btn primary" target="_blank" href="{{ route('borrowings.receipt', $txn) }}">🖨 Receipt</a>
        @can('circulation.cancel')@if($txn->status === 'open')
            <form class="inline" method="post" action="{{ route('borrowings.cancel', $txn) }}" data-reason="Why is this checkout being cancelled? (copies go back to inventory)">@csrf<input type="hidden" name="reason"><button class="btn danger" type="submit">Cancel transaction</button></form>
        @endif @endcan
    </div>
</div>
@if($txn->status === 'cancelled')<div class="flash warning">Cancelled {{ $txn->cancelled_at->format('M d, Y H:i') }} by {{ $txn->cancelledBy?->name }}: {{ $txn->cancel_reason }}</div>@endif
<div class="grid grid-3">
    <div class="card"><h2>Member</h2>
        <p><a href="{{ route('members.show', $txn->member) }}"><strong>{{ $txn->member->full_name }}</strong></a><br><span class="mono">{{ $txn->member->member_code }}</span> · {{ $txn->member->membershipType->name }}</p>
        @if($txn->notes)<p class="muted">Notes: {{ $txn->notes }}</p>@endif
    </div>
    <div class="card span-2 flush">
        <div class="card-head"><h2>Books</h2></div>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>Copy</th><th>Title</th><th>Due</th><th>Status</th><th>Returned</th></tr></thead>
            <tbody>
            @foreach($txn->details as $d)
                <tr><td class="mono"><a href="{{ route('copies.show', $d->book_copy_id) }}">{{ $d->copy->accession_number }}</a></td>
                    <td>{{ $d->copy->book->title }}</td><td>{{ $d->due_date->format('M d, Y') }} @if($d->isOverdue())<span class="badge overdue">overdue</span>@endif @if($d->renewal_count)<small>(renewed {{ $d->renewal_count }}×)</small>@endif</td>
                    <td><x-status :value="$d->status"/></td>
                    <td>@if($d->returnDetail)<a href="{{ route('returns.show', $d->returnDetail->return_transaction_id) }}">{{ $d->returnDetail->returnTransaction->return_no }}</a> · {{ $d->returned_at->format('M d, Y') }}<br><small>{{ \App\Models\ReturnDetail::CONDITIONS[$d->returnDetail->condition] }}</small>@endif</td></tr>
            @endforeach
            </tbody></table></div>
    </div>
</div>
@endsection
