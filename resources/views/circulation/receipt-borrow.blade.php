@component('circulation._receipt_layout', ['title' => 'BORROWING RECEIPT'])
<table>
    <tr><td>Receipt no.</td><td class="r"><strong>{{ $txn->transaction_no }}</strong></td></tr>
    <tr><td>Date</td><td class="r">{{ $txn->borrowed_at->format('M d, Y H:i') }}</td></tr>
    <tr><td>Member</td><td class="r">{{ $txn->member->full_name }}</td></tr>
    <tr><td>Member ID</td><td class="r">{{ $txn->member->member_code }}</td></tr>
    <tr><td>Type</td><td class="r">{{ $txn->member->membershipType->name }}</td></tr>
</table>
<hr>
<table>
    @foreach($txn->details as $i => $d)
        <tr><td colspan="2"><strong>{{ $i + 1 }}. {{ $d->copy->book->title }}</strong></td></tr>
        <tr><td>{{ $d->copy->accession_number }}</td><td class="r">Due: <strong>{{ $d->due_date->format('M d, Y') }}</strong></td></tr>
        @if($d->status === 'cancelled')<tr><td colspan="2">** CANCELLED **</td></tr>@endif
    @endforeach
</table>
<hr>
<table><tr><td>Total books</td><td class="r">{{ $txn->details->count() }}</td></tr>
    <tr><td>Processed by</td><td class="r">{{ $txn->processedBy->name }}</td></tr></table>
@if($txn->status === 'cancelled')<p class="center"><strong>TRANSACTION CANCELLED</strong><br>{{ $txn->cancel_reason }}</p>@endif
<p class="center"><img src="{{ route('codes.barcode', $txn->transaction_no) }}" style="height:34px;max-width:100%" alt=""></p>
@endcomponent
