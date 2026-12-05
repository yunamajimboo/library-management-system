@extends('layouts.app')
@section('title', $member->full_name)
@section('content')
<div class="page-head">
    <div class="member-card">
        <div class="avatar-lg">{{ strtoupper(mb_substr($member->first_name,0,1).mb_substr($member->last_name,0,1)) }}</div>
        <div><h1>{{ $member->full_name }}</h1>
            <div class="sub"><span class="mono">{{ $member->member_code }}</span> · {{ $member->membershipType->name }} · <x-status :value="$member->account_status"/>
                @if($member->status_reason)<small>({{ $member->status_reason }})</small>@endif</div></div>
    </div>
    <div class="actions">
        @can('circulation.checkout')<a class="btn primary" href="{{ route('checkout', ['member' => $member->member_code]) }}">⇢ Check out books</a>@endcan
        @can('fines.view')<a class="btn" href="{{ route('fines.member', $member) }}">¤ Fines & payments</a>@endcan
        <a class="btn" target="_blank" href="{{ route('members.card', $member) }}">🪪 Card</a>
        @can('members.create')<a class="btn" href="{{ route('members.edit', $member) }}">Edit</a>@endcan
    </div>
</div>

<div class="kpis">
    <div class="kpi"><div class="label">Books on loan</div><div class="value">{{ $stats['on_loan'] }} <small class="muted">/ {{ $stats['max'] }}</small></div></div>
    <div class="kpi {{ $stats['overdue'] ? 'danger' : '' }}"><div class="label">Overdue</div><div class="value">{{ $stats['overdue'] }}</div></div>
    <div class="kpi {{ $stats['balance'] > 0 ? 'warning' : '' }}"><div class="label">Unpaid penalties</div><div class="value">{{ money($stats['balance']) }}</div></div>
    <div class="kpi"><div class="label">Total borrowed</div><div class="value">{{ $stats['total_borrowed'] }}</div></div>
    <div class="kpi {{ $member->isExpired() ? 'danger' : '' }}"><div class="label">Membership expires</div><div class="value" style="font-size:1.1rem">{{ $member->expires_at->format('M d, Y') }}</div><div class="hint">{{ $member->expires_at->diffForHumans() }}</div></div>
</div>

<div class="grid grid-3">
    <div class="card">
        <h2>Profile</h2>
        <dl class="details" style="grid-template-columns:110px 1fr">
            <dt>E-mail</dt><dd>{{ $member->email ?? '—' }}</dd>
            <dt>Phone</dt><dd>{{ $member->phone ?? '—' }}</dd>
            <dt>Address</dt><dd>{{ $member->address ?? '—' }}</dd>
            <dt>ID number</dt><dd>{{ $member->id_number ?? '—' }}</dd>
            <dt>Department</dt><dd>{{ $member->department ?? '—' }}</dd>
            <dt>Member since</dt><dd>{{ $member->joined_at->format('M d, Y') }}</dd>
            <dt>Loan policy</dt><dd>{{ $member->membershipType->effectiveMaxBooks() }} books · {{ $member->membershipType->effectiveLoanDays() }} days · {{ money($member->membershipType->effectiveFinePerDay()) }}/day</dd>
        </dl>
        @if($member->notes)<p class="muted mt-1">{{ $member->notes }}</p>@endif
    </div>
    @can('members.manage')
    <div class="card">
        <h2>Account actions</h2>
        <form method="post" action="{{ route('members.renew', $member) }}" class="mb-1">@csrf
            <label>Renew membership</label>
            <div class="scan"><input type="number" name="months" min="1" max="120" value="{{ $member->membershipType->validity_months }}" style="max-width:90px"><span style="align-self:center">months</span>
                <button class="btn success" type="submit">Renew</button></div>
        </form>
        <form method="post" action="{{ route('members.status', $member) }}" class="mt-2">@csrf
            <label>Change account status</label>
            <select name="status">
                @foreach(['active' => 'Active', 'suspended' => 'Suspended', 'inactive' => 'Deactivated'] as $k => $v)<option value="{{ $k }}" @selected($member->status === $k)>{{ $v }}</option>@endforeach
            </select>
            <input type="text" name="reason" class="mt-1" placeholder="Reason (required for suspension / deactivation)" value="{{ $member->status_reason }}">
            <button class="btn mt-1" type="submit">Update status</button>
        </form>
    </div>
    @endcan
    <div class="card">
        <h2>Reservations</h2>
        <ul class="list-plain">
            @forelse($reservations as $r)
                <li><a href="{{ route('books.show', $r->book_id) }}">{{ $r->book->title }}</a><br><small>{{ $r->reserved_at->format('M d, Y') }}</small> <x-status :value="$r->status"/>
                    @if($r->status === 'pending') <small>#{{ $r->queuePosition() }} in queue</small>@endif
                    @if($r->status === 'ready') <small>hold until {{ $r->hold_until->format('M d') }}</small>@endif</li>
            @empty <li class="muted">No reservations.</li> @endforelse
        </ul>
    </div>
</div>

<div class="card flush">
    <div class="card-head"><h2>Books currently on loan</h2></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Accession no.</th><th>Title</th><th>Transaction</th><th>Borrowed</th><th>Due</th><th>Renewals</th><th></th></tr></thead>
        <tbody>
        @forelse($loans as $l)
            <tr><td class="mono">{{ $l->copy->accession_number }}</td><td><a href="{{ route('books.show', $l->copy->book_id) }}">{{ $l->copy->book->title }}</a></td>
                <td><a class="mono" href="{{ route('borrowings.show', $l->borrowing_transaction_id) }}">{{ $l->transaction->transaction_no }}</a></td>
                <td>{{ $l->borrowed_at->format('M d, Y') }}</td>
                <td>{{ $l->due_date->format('M d, Y') }} @if($l->isOverdue())<span class="badge overdue">{{ $l->daysOverdue() }} days overdue</span>@endif</td>
                <td>{{ $l->renewal_count }} / {{ $member->membershipType->max_renewals }}</td>
                <td class="nowrap">
                    @can('circulation.renew')<form class="inline" method="post" action="{{ route('loans.renew', $l) }}">@csrf<button class="btn sm" type="submit">Renew</button></form>@endcan
                    @can('circulation.return')<a class="btn sm" href="{{ route('return', ['barcode' => $l->copy->barcode]) }}">Return</a>@endcan
                </td></tr>
        @empty <tr><td colspan="7" class="empty">No books on loan.</td></tr> @endforelse
        </tbody></table></div>
</div>

<div class="grid grid-2">
    <div class="card flush">
        <div class="card-head"><h2>Borrowing history</h2></div>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th>Title</th><th>Borrowed</th><th>Due</th><th>Returned</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($history as $h)
                <tr><td><a href="{{ route('borrowings.show', $h->borrowing_transaction_id) }}">{{ \Illuminate\Support\Str::limit($h->copy->book->title, 40) }}</a><br><small class="mono">{{ $h->copy->accession_number }}</small></td>
                    <td>{{ $h->borrowed_at->format('M d, Y') }}</td><td>{{ $h->due_date->format('M d, Y') }}</td>
                    <td>{{ $h->returned_at?->format('M d, Y') }} @if($h->returnDetail && $h->returnDetail->overdue_days)<small class="error-text">{{ $h->returnDetail->overdue_days }}d late</small>@endif</td>
                    <td><x-status :value="$h->status"/></td></tr>
            @empty <tr><td colspan="5" class="empty">No borrowing history.</td></tr> @endforelse
            </tbody></table></div>
        {{ $history->links() }}
    </div>
    <div class="card flush">
        <div class="card-head"><h2>Recent fines</h2>@can('fines.view')<a href="{{ route('fines.member', $member) }}">All fines & payments →</a>@endcan</div>
        <div class="table-wrap"><table class="table compact">
            <thead><tr><th>Fine</th><th>Type</th><th class="num">Amount</th><th class="num">Balance</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($fines as $f)
                <tr><td class="mono">{{ $f->fine_no }}<br><small>{{ $f->assessed_on->format('M d, Y') }}</small></td><td>{{ \App\Models\Fine::TYPES[$f->type] ?? $f->type }}</td>
                    <td class="num">{{ money($f->amount) }}</td><td class="num">{{ money($f->balance()) }}</td><td><x-status :value="$f->status"/></td></tr>
            @empty <tr><td colspan="5" class="empty">No fines.</td></tr> @endforelse
            </tbody></table></div>
    </div>
</div>
@can('audit.view')
<div class="card flush"><div class="card-head"><h2>Change history</h2></div>@include('audit._table', ['logs' => $audit])</div>
@endcan
@endsection
