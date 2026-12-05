@extends('layouts.app')
@section('title', 'Fines · '.$member->full_name)
@section('content')
<div class="page-head"><div><h1>Fines & payments</h1><div class="sub"><a href="{{ route('members.show', $member) }}">{{ $member->full_name }}</a> · <span class="mono">{{ $member->member_code }}</span></div></div></div>
<div class="kpis"><div class="kpi {{ $balance > 0 ? 'warning' : 'success' }}"><div class="label">Outstanding balance</div><div class="value">{{ money($balance) }}</div></div>
    <div class="kpi"><div class="label">Open fines</div><div class="value">{{ $open->count() }}</div></div></div>
<div class="grid grid-3">
    <div class="card span-2 flush">
        <div class="card-head"><h2>Outstanding fines</h2></div>
        <form method="post" action="{{ route('fines.pay', $member) }}" id="payform">@csrf</form>
        <div class="table-wrap"><table class="table">
            <thead><tr><th>@can('fines.collect')<input type="checkbox" id="all" checked>@endcan</th><th>Fine</th><th>Description</th><th class="num">Amount</th><th class="num">Paid / waived</th><th class="num">Balance</th><th></th></tr></thead>
            <tbody>
            @forelse($open as $f)
                <tr><td>@can('fines.collect')<input type="checkbox" form="payform" name="fine_ids[]" value="{{ $f->id }}" data-bal="{{ $f->balance() }}" checked>@endcan</td>
                    <td class="mono">{{ $f->fine_no }}<br><small>{{ $f->assessed_on->format('M d, Y') }}</small></td>
                    <td>{{ \App\Models\Fine::TYPES[$f->type] }}<br><small>{{ $f->description }}</small></td>
                    <td class="num">{{ money($f->amount) }}</td><td class="num">{{ money($f->amount_paid) }} / {{ money($f->amount_waived) }}</td><td class="num"><strong>{{ money($f->balance()) }}</strong></td>
                    <td class="nowrap">@can('fines.adjust')
                        <details><summary class="btn sm ghost">Adjust</summary><div class="card" style="position:absolute;z-index:5;min-width:260px">
                            <form method="post" action="{{ route('fines.waive', $f) }}">@csrf<label>Waive amount</label><input type="number" step="0.01" name="amount" max="{{ $f->balance() }}" value="{{ $f->balance() }}"><input type="text" name="reason" placeholder="Reason" required class="mt-1"><button class="btn sm mt-1" type="submit">Waive</button></form>
                            @if($f->amount_paid == 0)<form method="post" action="{{ route('fines.cancel', $f) }}" class="mt-2" data-reason="Reason for cancelling this fine">@csrf<input type="hidden" name="reason"><button class="btn sm danger" type="submit">Cancel fine</button></form>@endif
                        </div></details>@endcan</td></tr>
            @empty <tr><td colspan="7" class="empty">No outstanding fines. 🎉</td></tr> @endforelse
            </tbody></table></div>
    </div>
    <div>
        @can('fines.collect')@if($balance > 0)
        <div class="card">
            <h2>Record payment</h2>
            <p class="muted">Applied to the selected fines, oldest first. Partial payments are allowed.</p>
            <x-field name="amount" type="number" step="0.01" min="0.01" label="Amount" :value="number_format($balance, 2, '.', '')" required form="payform" />
            <div class="mt-1"><x-field name="method" label="Method" :options="\App\Models\FinePayment::METHODS" value="cash" :empty="false" form="payform" /></div>
            <div class="mt-1"><x-field name="reference" label="Reference no." form="payform" /></div>
            <div class="mt-1"><x-field name="notes" label="Notes" form="payform" /></div>
            <button class="btn success lg mt-2" type="submit" form="payform">Record payment</button>
        </div>
        @endif @endcan
        @can('fines.adjust')
        <div class="card">
            <h2>Add manual charge</h2>
            <form method="post" action="{{ route('fines.charge', $member) }}">@csrf
                <x-field name="type" label="Type" :options="\App\Models\Fine::TYPES" value="other" :empty="false" />
                <div class="mt-1"><x-field name="amount" type="number" step="0.01" min="0.01" label="Amount" required /></div>
                <div class="mt-1"><x-field name="description" label="Description" required /></div>
                <button class="btn mt-1" type="submit">Add charge</button>
            </form>
        </div>
        @endcan
    </div>
</div>
<div class="grid grid-2">
    <div class="card flush"><div class="card-head"><h2>Payments</h2></div>
        <div class="table-wrap"><table class="table compact"><thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th class="num">Amount</th><th>Status</th><th></th></tr></thead><tbody>
        @forelse($payments as $p)
            <tr><td class="mono">{{ $p->receipt_no }}</td><td>{{ $p->paid_at->format('M d, Y') }}</td><td>{{ \App\Models\FinePayment::METHODS[$p->method] }}</td><td class="num">{{ money($p->amount) }}</td>
                <td><x-status :value="$p->status"/></td>
                <td class="nowrap"><a class="btn sm ghost" target="_blank" href="{{ route('payments.receipt', $p) }}">🖨</a>
                    @can('fines.adjust')@if($p->status === 'valid')<form class="inline" method="post" action="{{ route('payments.reverse', $p) }}" data-reason="Reason for reversing this payment">@csrf<input type="hidden" name="reason"><button class="btn sm ghost" type="submit">Reverse</button></form>@endif @endcan</td></tr>
        @empty <tr><td colspan="6" class="empty">No payments.</td></tr> @endforelse
        </tbody></table></div></div>
    <div class="card flush"><div class="card-head"><h2>Settled / closed fines</h2></div>
        <div class="table-wrap"><table class="table compact"><thead><tr><th>Fine</th><th>Type</th><th class="num">Amount</th><th>Status</th></tr></thead><tbody>
        @forelse($history as $f)
            <tr><td class="mono">{{ $f->fine_no }}<br><small>{{ $f->assessed_on->format('M d, Y') }}</small></td><td>{{ \App\Models\Fine::TYPES[$f->type] }}</td><td class="num">{{ money($f->amount) }}</td>
                <td><x-status :value="$f->status"/>@if($f->adjust_reason)<br><small>{{ $f->adjust_reason }}</small>@endif</td></tr>
        @empty <tr><td colspan="4" class="empty">None.</td></tr> @endforelse
        </tbody></table></div></div>
</div>
@endsection
@push('scripts')
<script>
(() => {
    const boxes = [...document.querySelectorAll('input[name="fine_ids[]"]')], amt = document.querySelector('input[name=amount][form=payform]'), all = document.getElementById('all');
    const sync = () => { if (amt) amt.value = boxes.filter(b => b.checked).reduce((s, b) => s + parseFloat(b.dataset.bal), 0).toFixed(2); };
    boxes.forEach(b => b.addEventListener('change', sync));
    if (all) all.addEventListener('change', () => { boxes.forEach(b => b.checked = all.checked); sync(); });
})();
</script>
@endpush
