@extends('layouts.app')
@section('title', $member->exists ? 'Edit member' : 'Register member')
@section('content')
@php $canManage = auth()->user()->can('members.manage') || ! $member->exists; @endphp
<div class="page-head"><div><h1>{{ $member->exists ? 'Edit '.$member->full_name : 'Register a new member' }}</h1>
    <div class="sub">{{ $member->exists ? $member->member_code : 'A unique Member ID is generated automatically.' }}</div></div>
    <a class="btn" href="{{ $member->exists ? route('members.show', $member) : route('members.index') }}">Cancel</a></div>
<form method="post" action="{{ $member->exists ? route('members.update', $member) : route('members.store') }}">
    @csrf @if($member->exists) @method('put') @endif
    <div class="grid grid-3">
        <div class="card span-2">
            <h2>Personal and contact details</h2>
            <div class="form-grid">
                <x-field name="first_name" label="First name" :value="$member->first_name" required />
                <x-field name="last_name" label="Last name" :value="$member->last_name" required />
                <x-field name="email" type="email" label="E-mail" :value="$member->email" help="Used for due-date and reservation notices. Must be unique." />
                <x-field name="phone" label="Phone" :value="$member->phone" />
                <x-field class="full" name="address" label="Address" :value="$member->address" />
                <x-field name="id_number" label="Student / employee ID number" :value="$member->id_number" />
                <x-field name="department" label="Department / course" :value="$member->department" />
                <x-field class="full" name="notes" type="textarea" label="Notes" :value="$member->notes" />
            </div>
        </div>
        <div class="card">
            <h2>Membership</h2>
            @if($canManage)
                <x-field name="membership_type_id" label="Membership type" :options="$types" :value="$member->membership_type_id" required />
                <div class="mt-1"><x-field name="joined_at" type="date" label="Member since" :value="$member->joined_at?->format('Y-m-d')" /></div>
                <div class="mt-1"><x-field name="expires_at" type="date" label="Expires on" :value="$member->expires_at?->format('Y-m-d')" help="Leave blank to use the membership type's validity period." /></div>
            @else
                <p>{{ $member->membershipType->name }} · expires {{ $member->expires_at->format('M d, Y') }}</p>
                <p class="muted">Only librarians can change membership type or validity.</p>
            @endif
        </div>
    </div>
    <button class="btn primary lg" type="submit">{{ $member->exists ? 'Save changes' : 'Register member' }}</button>
</form>
@endsection
