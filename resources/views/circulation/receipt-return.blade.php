@component('circulation._receipt_layout', ['title' => 'RETURN RECEIPT'])
<table>
    <tr><td>Receipt no.</td><td class="r"><strong>{{ $rtn->return_no }}</strong></td></tr>
    <tr><td>Date</td><td class="r">{{ $rtn->returned_at->format('M d, Y H:i') }}</td></tr>
    <tr><td>Member</td><td class="r">{{ $rtn->member->full_name }}</td></tr>
    <tr><td>Member ID</td><td class="r">{{ $rtn->member->member_code }}</td></tr>
</table>
<hr>
<table>
    @foreach($rtn->details as $i => $d)
        <tr><td colspan="2"><strong>{{ $i + 1 }}. {{ $d->copy->book->title }}</strong></td></tr>
        <tr><td>{{ $d->copy->accession_number }}</td><td class="r">{{ \App\Models\ReturnDetail::CONDITIONS[$d->condition] }}</td></tr>
        <tr><td>Due {{ $d->borrowingDetail->due_date->format('M d, Y') }}</td><td class="r">{{ $d->overdue_days }} day(s) late</td></tr>
        @if($d->overdue_fine > 0)<tr><td>Overdue fine</td><td class="r">{{ money($d->overdue_fine) }}</td></tr>@endif
        @if($d->condition_charge > 0)<tr><td>Condition charge</td><td class="r">{{ money($d->condition_charge) }}</td></tr>@endif
    @endforeach
</table>
<hr>
<table>
    <tr><td>Books returned</td><td class="r">{{ $rtn->details->count() }}</td></tr>
    <tr><td><strong>Charges this return</strong></td><td class="r"><strong>{{ money($rtn->total_charges) }}</strong></td></tr>
    <tr><td>Account balance now</td><td class="r">{{ money($balance) }}</td></tr>
    <tr><td>Processed by</td><td class="r">{{ $rtn->processedBy->name }}</td></tr>
</table>
@endcomponent
