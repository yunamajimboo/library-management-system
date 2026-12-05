@extends('layouts.app')
@section('title', $rtn->return_no)
@section('content')
<div class="page-head">
    <div><h1>Return {{ $rtn->return_no }}</h1><div class="sub">{{ $rtn->returned_at->format('l, M d, Y H:i') }} · processed by {{ $rtn->processedBy->name }}</div></div>
    <div class="actions"><a class="btn primary" target="_blank" href="{{ route('returns.receipt', $rtn) }}">🖨 Receipt</a>
        @can('fines.view')@if($rtn->total_charges > 0)<a class="btn" href="{{ route('fines.member', $rtn->member_id) }}">¤ Collect payment</a>@endif @endcan</div>
</div>
<div class="card"><strong>Member:</strong> <a href="{{ route('members.show', $rtn->member) }}">{{ $rtn->member->full_name }}</a> <span class="mono">{{ $rtn->member->member_code }}</span>
    @if($rtn->notes)<br><span class="muted">Notes: {{ $rtn->notes }}</span>@endif</div>
<div class="card flush"><div class="table-wrap"><table class="table">
    <thead><tr><th>Copy</th><th>Title</th><th>Borrowing</th><th>Due</th><th>Overdue days</th><th>Condition</th><th class="num">Overdue fine</th><th class="num">Condition charge</th><th>Remarks</th></tr></thead>
    <tbody>
    @foreach($rtn->details as $d)
        <tr><td class="mono">{{ $d->copy->accession_number }}</td><td>{{ $d->copy->book->title }}</td>
            <td><a class="mono" href="{{ route('borrowings.show', $d->borrowingDetail->borrowing_transaction_id) }}">{{ $d->borrowingDetail->transaction->transaction_no }}</a></td>
            <td>{{ $d->borrowingDetail->due_date->format('M d, Y') }}</td><td>{{ $d->overdue_days }} <small>({{ $d->chargeable_days }} charged)</small></td>
            <td><x-status :value="$d->condition" :label="\App\Models\ReturnDetail::CONDITIONS[$d->condition]"/></td>
            <td class="num">{{ money($d->overdue_fine) }}</td><td class="num">{{ money($d->condition_charge) }}</td><td>{{ $d->remarks }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="6">Total</td><td class="num">{{ money($rtn->details->sum('overdue_fine')) }}</td><td class="num">{{ money($rtn->details->sum('condition_charge')) }}</td><td>{{ money($rtn->total_charges) }}</td></tr></tfoot>
</table></div></div>
@endsection
