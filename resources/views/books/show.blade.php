@extends('layouts.app')
@section('title', $book->title)
@section('content')
<div class="page-head">
    <div><h1>{{ $book->title }}</h1><div class="sub">{{ $book->subtitle }} {{ $book->subtitle ? '·' : '' }} <span class="mono">{{ $book->book_code }}</span>
        @if(!$book->is_active) <x-status value="inactive" label="Deactivated"/>@endif</div></div>
    <div class="actions">
        <a class="btn" href="{{ route('books.labels', $book) }}" target="_blank">🏷 Print labels</a>
        @can('reservations.manage')@if($book->available_copies == 0 && $book->is_active)<a class="btn" href="{{ route('reservations.create', ['book' => $book->id]) }}">⚑ Reserve</a>@endif @endcan
        @can('books.manage')
            <a class="btn" href="{{ route('books.edit', $book) }}">Edit</a>
            <form class="inline" method="post" action="{{ route('books.toggle', $book) }}" data-confirm="{{ $book->is_active ? 'Deactivate this book? Its copies will no longer circulate. History is kept.' : 'Re-activate this book?' }}">@csrf
                <button class="btn {{ $book->is_active ? 'danger' : 'success' }}" type="submit">{{ $book->is_active ? 'Deactivate' : 'Activate' }}</button></form>
        @endcan
    </div>
</div>

<div class="grid grid-3">
    <div class="card span-2">
        <div style="display:flex;gap:1.2rem;flex-wrap:wrap">
            @if($book->cover_url)<img class="cover" src="{{ $book->cover_url }}" alt="Cover">@else<div class="cover">📕</div>@endif
            <dl class="details" style="flex:1;min-width:260px">
                <dt>Author(s)</dt><dd>{{ $book->author_names ?: '—' }}</dd>
                <dt>ISBN</dt><dd class="mono">{{ $book->isbn ?: '—' }}</dd>
                <dt>Publisher</dt><dd>{{ $book->publisher?->name ?? '—' }}</dd>
                <dt>Year / edition</dt><dd>{{ $book->publication_year ?? '—' }} {{ $book->edition ? '· '.$book->edition.' edition' : '' }}</dd>
                <dt>Category</dt><dd>{{ $book->category?->name }}</dd>
                <dt>Default location</dt><dd>{{ $book->shelf?->label ?? '—' }}</dd>
                <dt>Language / pages</dt><dd>{{ $book->language ?? '—' }} · {{ $book->pages ?? '—' }} pages</dd>
                <dt>Replacement cost</dt><dd>{{ money($book->replacement_cost) }}</dd>
                <dt>Times borrowed</dt><dd>{{ $timesBorrowed }}</dd>
                <dt>Created</dt><dd>{{ $book->created_at->format('M d, Y H:i') }} by {{ $book->createdBy?->name ?? 'system' }}</dd>
                <dt>Last modified</dt><dd>{{ $book->updated_at->format('M d, Y H:i') }} by {{ $book->updatedBy?->name ?? 'system' }}</dd>
            </dl>
        </div>
        @if($book->description)<p class="muted mt-2">{{ $book->description }}</p>@endif
    </div>
    <div class="card">
        <h2>Copy status</h2>
        <div class="kpis" style="grid-template-columns:1fr 1fr">
            <div class="kpi"><div class="label">Total copies</div><div class="value">{{ $book->total_copies }}</div></div>
            <div class="kpi success"><div class="label">Available</div><div class="value">{{ $book->available_copies }}</div></div>
        </div>
        <ul class="list-plain">
            @foreach(\App\Models\BookCopy::STATUSES as $k => $label)
                <li style="display:flex;justify-content:space-between"><x-status :value="$k" :label="$label"/><strong>{{ $statusCounts[$k] ?? 0 }}</strong></li>
            @endforeach
        </ul>
    </div>
</div>

<div class="card flush">
    <div class="card-head"><h2 class="mb-0">Physical copies</h2>
        @can('copies.adjust')<details><summary class="btn sm">+ Add copies</summary>
            <form method="post" action="{{ route('copies.store', $book) }}" class="card mt-1" style="min-width:320px">@csrf
                <x-field name="count" type="number" label="How many copies" value="1" min="1" max="500" required />
                <div class="mt-1"><x-field name="shelf_id" label="Location" :options="$shelves" :value="$book->shelf_id" /></div>
                <div class="mt-1"><x-field name="acquisition_cost" type="number" step="0.01" label="Cost per copy" :value="$book->replacement_cost" /></div>
                <div class="mt-1"><x-field name="acquisition_date" type="date" label="Acquired on" :value="date('Y-m-d')" /></div>
                <div class="mt-1"><x-field name="acquisition_source" label="Source" :options="['purchase' => 'Purchase', 'donation' => 'Donation', 'transfer' => 'Transfer']" value="purchase" :empty="false" /></div>
                <button class="btn primary mt-1" type="submit">Add copies</button>
            </form></details>@endcan
    </div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Accession no.</th><th>Barcode</th><th>Location</th><th>Status</th><th>Borrower / due</th><th>Acquired</th><th class="num">Cost</th><th></th></tr></thead>
        <tbody>
        @forelse($copies as $c)
            <tr>
                <td class="mono"><a href="{{ route('copies.show', $c) }}">{{ $c->accession_number }}</a></td>
                <td><img src="{{ route('codes.barcode', $c->barcode) }}" alt="{{ $c->barcode }}" style="height:26px"></td>
                <td>{{ $c->shelf?->label ?? '—' }}</td>
                <td><x-status :value="$c->status" :label="$c->status_label"/>@if(!$c->is_active && $c->status !== 'withdrawn') <x-status value="inactive"/>@endif</td>
                <td>@if($c->activeLoan)<a href="{{ route('members.show', $c->activeLoan->member) }}">{{ $c->activeLoan->member->full_name }}</a><br><small class="{{ $c->activeLoan->isOverdue() ? 'error-text' : '' }}">due {{ $c->activeLoan->due_date->format('M d, Y') }}</small>@else — @endif</td>
                <td>{{ $c->acquisition_date?->format('M d, Y') }} <small>({{ $c->acquisition_source }})</small></td>
                <td class="num">{{ $c->acquisition_cost !== null ? money($c->acquisition_cost) : '—' }}</td>
                <td class="nowrap"><a class="btn sm" href="{{ route('copies.show', $c) }}">Manage</a> <a class="btn sm ghost" target="_blank" href="{{ route('books.labels', [$book, 'copy' => $c->id]) }}">🏷</a></td>
            </tr>
        @empty
            <tr><td colspan="8" class="empty">No copies yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div>

<div class="grid grid-2">
    <div class="card flush">
        <div class="card-head"><h2>Reservation queue</h2></div>
        <table class="table compact"><thead><tr><th>#</th><th>Member</th><th>Reserved</th><th>Status</th></tr></thead><tbody>
            @forelse($queue as $i => $r)
                <tr><td>{{ $i + 1 }}</td><td><a href="{{ route('members.show', $r->member) }}">{{ $r->member->full_name }}</a></td><td>{{ $r->reserved_at->format('M d, Y') }}</td><td><x-status :value="$r->status"/></td></tr>
            @empty <tr><td colspan="4" class="empty">Nobody is waiting.</td></tr> @endforelse
        </tbody></table>
    </div>
    <div class="card flush">
        <div class="card-head"><h2>Recent borrowing</h2></div>
        <table class="table compact"><thead><tr><th>Copy</th><th>Member</th><th>Borrowed</th><th>Returned</th></tr></thead><tbody>
            @forelse($history as $h)
                <tr><td class="mono">{{ $h->copy->accession_number }}</td><td><a href="{{ route('members.show', $h->member) }}">{{ $h->member->full_name }}</a></td>
                    <td><a href="{{ route('borrowings.show', $h->borrowing_transaction_id) }}">{{ $h->borrowed_at->format('M d, Y') }}</a></td>
                    <td>{{ $h->returned_at?->format('M d, Y') ?? '' }} @if($h->status !== 'returned')<x-status :value="$h->status"/>@endif</td></tr>
            @empty <tr><td colspan="4" class="empty">Never borrowed.</td></tr> @endforelse
        </tbody></table>
    </div>
</div>

@can('audit.view')
<div class="card flush">
    <div class="card-head"><h2>Change history</h2><a href="{{ route('audit.index', ['type' => 'Book', 'id' => $book->id]) }}">Full audit trail →</a></div>
    @include('audit._table', ['logs' => $audit])
</div>
@endcan
@endsection
