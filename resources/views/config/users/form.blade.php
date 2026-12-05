@extends('layouts.app')
@section('title', 'User')
@section('content')
<div class="page-head"><h1>{{ $user->exists ? 'Edit '.$user->name : 'New user' }}</h1><a class="btn" href="{{ route('config.users.index') }}">Cancel</a></div>
<div class="card" style="max-width:720px">
<form method="post" action="{{ $user->exists ? route('config.users.update', $user) : route('config.users.store') }}">@csrf @if($user->exists) @method('put') @endif
    <div class="form-grid">
        <x-field name="name" label="Full name" :value="$user->name" required />
        <x-field name="username" label="Username" :value="$user->username" required />
        <x-field name="email" type="email" label="E-mail" :value="$user->email" required />
        <x-field name="role_id" label="Role" :options="$roles" :value="$user->role_id" required />
        <x-field name="password" type="password" label="Password" :required="!$user->exists" :help="$user->exists ? 'Leave blank to keep the current password.' : 'At least 8 characters.'" />
        <x-field name="password_confirmation" type="password" label="Confirm password" />
        <x-field class="full" name="is_active" type="checkbox" label="Active (can sign in)" :value="$user->is_active" />
    </div>
    <button class="btn primary mt-2" type="submit">Save</button>
</form></div>
@endsection
