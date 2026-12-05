@extends('layouts.app')
@section('title', 'Membership type')
@section('content')
<div class="page-head"><h1>{{ $type->exists ? 'Edit '.$type->name : 'New membership type' }}</h1><a class="btn" href="{{ route('config.membership-types.index') }}">Cancel</a></div>
<div class="card" style="max-width:820px">
<form method="post" action="{{ $type->exists ? route('config.membership-types.update', $type) : route('config.membership-types.store') }}">@csrf @if($type->exists) @method('put') @endif
    <div class="form-grid">
        <x-field name="code" label="Code" :value="$type->code" required />
        <x-field name="name" label="Name" :value="$type->name" required />
        <x-field name="max_books" type="number" label="Maximum books on loan" :value="$type->max_books" required min="1" />
        <x-field name="loan_days" type="number" label="Borrowing period (days)" :value="$type->loan_days" required min="1" />
        <x-field name="max_renewals" type="number" label="Renewals allowed" :value="$type->max_renewals" required min="0" />
        <x-field name="max_reservations" type="number" label="Active reservations allowed" :value="$type->max_reservations" required min="0" />
        <x-field name="validity_months" type="number" label="Membership validity (months)" :value="$type->validity_months" required min="1" />
        <x-field name="membership_fee" type="number" step="0.01" label="Membership fee" :value="$type->membership_fee" min="0" />
        <x-field name="fine_per_day" type="number" step="0.01" label="Fine per overdue day" :value="$type->fine_per_day" help="Blank = system default" min="0" />
        <x-field name="grace_days" type="number" label="Grace period (days)" :value="$type->grace_days" help="Blank = system default" min="0" />
        <x-field class="full" name="is_active" type="checkbox" label="Active (available for new registrations)" :value="$type->is_active" />
    </div>
    <button class="btn primary mt-2" type="submit">Save</button>
</form></div>
@endsection
