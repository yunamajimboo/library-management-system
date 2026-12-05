@extends('layouts.app')
@section('title', $copy->accession_number)
@section('content')
<div class="page-head">
    <div><h1>Copy {{ $copy->accession_number }}</h1><div class="sub"><a href="{{ route('books.show', $copy->book) }}">{{ $copy->book->title }}</a> · {{ $copy->book->author_names }}</div></div>
    <div class="actions"><a class="btn" target="_blank" href="{{ route('books.labels', [$copy->book, 'copy' => $copy->id]) }}">🏷 Print label</a></div>
</div>
<div class="grid grid-3">
    <div class="card">
        <h2>Status</h2>
        <p><x-status :value="$copy->status" :label="$copy->status_label"/> <small>condition: {{ $copy->condition }}</small></p>
        @if($copy->activeLoan)
            <p>On loan to <a href="{{ route('members.show', $copy->activeLoan->member) }}">{{ $copy->activeLoan->member->full_name }}</a>, due <strong>{{ $copy->activeLoan->due_date->format('M d, Y') }}</strong>.</p>
        @endif
        <div style="display:flex;gap:1rem;align-items:center" class="mt-1">
            <img src="{{ route('codes.barcode', $copy->barcode) }}" alt="" style="height:50px">
            <img src="{{ route('codes.qr', $copy->barcode) }}" alt="" style="height:80px">
        </div>
        @can('copies.adjust')
        @if(!in_array($copy->status, ['borrowed', 'on_hold']))
        <form method="post" action="{{ route('copies.status', $copy) }}" class="mt-2">@csrf
            <h3>Inventory adjustment</h3>
            <x-field name="status" label="Set status to" :options="collect(\App\Models\BookCopy::MANUAL_STATUSES)->mapWithKeys(fn($s) => [$s => \App\Models\BookCopy::STATUSES[$s]])->except($copy->status)" required />
            <div class="mt-1"><x-field name="reason" label="Reason" required placeholder="e.g. water damage found during inventory" /></div>
            <button class="btn primary mt-1" type="submit">Apply</button>
        </form>
        @else
            <p class="muted mt-2">Status changes for borrowed or reserved copies go through check-in or reservation cancellation.</p>
        @endif
        @endcan
    </div>
    <div class="card span-2">
        <h2>Copy details</h2>
        @can('copies.adjust')
        <form method="post" action="{{ route('copies.update', $copy) }}">@csrf @method('put')
            <div class="form-grid">
                <x-field name="barcode" label="Barcode" :value="$copy->barcode" required help="Defaults to the accession number; change it to use pre-printed barcodes." />
                <x-field name="shelf_id" label="Location" :options="$shelves" :value="$copy->shelf_id" />
                <x-field name="acquisition_cost" type="number" step="0.01" label="Acquisition cost" :value="$copy->acquisition_cost" />
                <x-field name="acquisition_date" type="date" label="Acquired on" :value="$copy->acquisition_date?->format('Y-m-d')" />
                <x-field name="acquisition_source" label="Source" :options="['purchase' => 'Purchase', 'donation' => 'Donation', 'transfer' => 'Transfer']" :value="$copy->acquisition_source" :empty="false" />
                <x-field name="notes" label="Notes" :value="$copy->notes" />
            </div>
            <button class="btn primary mt-1" type="submit">Save</button>
        </form>
        @else
        <dl class="details"><dt>Barcode</dt><dd>{{ $copy->barcode }}</dd><dt>Location</dt><dd>{{ $copy->shelf?->label }}</dd><dt>Acquired</dt><dd>{{ $copy->acquisition_date?->format('M d, Y') }}</dd><dt>Cost</dt><dd>{{ money($copy->acquisition_cost) }}</dd></dl>
        @endcan
    </div>
</div>
<div class="card flush">
    <div class="card-head"><h2>Circulation history</h2></div>
    <div class="table-wrap"><table class="table compact">
        <thead><tr><th>Transaction</th><th>Member</th><th>Borrowed</th><th>Due</th><th>Returned</th><th>Condition</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($loans as $l)
            <tr><td><a href="{{ route('borrowings.show', $l->borrowing_transaction_id) }}" class="mono">{{ $l->transaction->transaction_no }}</a></td>
                <td><a href="{{ route('members.show', $l->member) }}">{{ $l->member->full_name }}</a></td>
                <td>{{ $l->borrowed_at->format('M d, Y') }}</td><td>{{ $l->due_date->format('M d, Y') }}</td>
                <td>@if($l->returnDetail)<a href="{{ route('returns.show', $l->returnDetail->return_transaction_id) }}">{{ $l->returned_at?->format('M d, Y') }}</a>@endif</td>
                <td>{{ $l->returnDetail?->condition }}</td><td><x-status :value="$l->status"/></td></tr>
        @empty <tr><td colspan="7" class="empty">Never borrowed.</td></tr> @endforelse
        </tbody></table></div>
    {{ $loans->links() }}
</div>
@can('audit.view')
<div class="card flush"><div class="card-head"><h2>Change history</h2></div>@include('audit._table', ['logs' => $audit])</div>
@endcan
@endsection
