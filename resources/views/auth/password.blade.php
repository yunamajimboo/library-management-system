@extends('layouts.app')
@section('title', 'Change password')
@section('content')
<div class="page-head"><h1>Change password</h1></div>
<div class="card" style="max-width:480px">
    <form method="post" action="{{ route('password.update') }}">
        @csrf @method('put')
        <x-field name="current_password" type="password" label="Current password" required />
        <div class="mt-1"><x-field name="password" type="password" label="New password" required help="At least 8 characters." /></div>
        <div class="mt-1"><x-field name="password_confirmation" type="password" label="Confirm new password" required /></div>
        <button class="btn primary mt-2" type="submit">Update password</button>
    </form>
</div>
@endsection
