@extends('layouts.app')
@section('title', 'Membership types')
@section('content')
<div class="page-head"><div><h1>Membership types</h1><div class="sub">Borrowing limits, loan periods and fine rates per member category.</div></div><a class="btn primary" href="{{ route('config.membership-types.create') }}">+ Add type</a></div>
<div class="card flush"><div class="table-wrap"><table class="table">
    <thead><tr><th>Code</th><th>Name</th><th class="num">Max books</th><th class="num">Loan days</th><th class="num">Renewals</th><th class="num">Reservations</th><th class="num">Validity (months)</th><th class="num">Fine / day</th><th class="num">Grace days</th><th class="num">Members</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @foreach($types as $t)
        <tr><td class="mono">{{ $t->code }}</td><td><strong>{{ $t->name }}</strong></td><td class="num">{{ $t->max_books }}</td><td class="num">{{ $t->loan_days }}</td><td class="num">{{ $t->max_renewals }}</td>
            <td class="num">{{ $t->max_reservations }}</td><td class="num">{{ $t->validity_months }}</td><td class="num">{{ $t->fine_per_day !== null ? money($t->fine_per_day) : 'default ('.money(setting('fine_per_day')).')' }}</td>
            <td class="num">{{ $t->grace_days ?? 'default ('.setting('grace_days').')' }}</td><td class="num">{{ $t->members_count }}</td><td><x-status :value="$t->is_active ? 'active' : 'inactive'"/></td>
            <td><a class="btn sm" href="{{ route('config.membership-types.edit', $t) }}">Edit</a></td></tr>
    @endforeach
    </tbody></table></div></div>
@endsection
