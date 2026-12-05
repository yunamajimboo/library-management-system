@component('circulation._receipt_layout', ['title' => 'OFFICIAL RECEIPT – FINE PAYMENT'])
<table>
    <tr><td>Receipt no.</td><td class="r"><strong>{{ $payment->receipt_no }}</strong></td></tr>
    <tr><td>Date</td><td class="r">{{ $payment->paid_at->format('M d, Y H:i') }}</td></tr>
    <tr><td>Member</td><td class="r">{{ $payment->member->full_name }}</td></tr>
    <tr><td>Member ID</td><td class="r">{{ $payment->member->member_code }}</td></tr>
    <tr><td>Method</td><td class="r">{{ \App\Models\FinePayment::METHODS[$payment->method] }} {{ $payment->reference }}</td></tr>
</table>
<hr>
<table>
    @foreach($payment->allocations as $a)
        <tr><td>{{ $a->fine->fine_no }}<br><small>{{ \Illuminate\Support\Str::limit($a->fine->description, 48) }}</small></td><td class="r">{{ money($a->amount) }}</td></tr>
    @endforeach
</table>
<hr>
<table>
    <tr><td><strong>Amount paid</strong></td><td class="r"><strong>{{ money($payment->amount) }}</strong></td></tr>
    <tr><td>Remaining balance</td><td class="r">{{ money($balance) }}</td></tr>
    <tr><td>Received by</td><td class="r">{{ $payment->receivedBy->name }}</td></tr>
</table>
@if($payment->status === 'reversed')<p class="center"><strong>** PAYMENT REVERSED **</strong><br>{{ $payment->reversal_reason }}</p>@endif
@endcomponent
