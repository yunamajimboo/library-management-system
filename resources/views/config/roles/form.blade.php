@extends('layouts.app')
@section('title', 'Role')
@section('content')
<div class="page-head"><h1>{{ $role->exists ? 'Edit role: '.$role->name : 'New role' }}</h1><a class="btn" href="{{ route('config.roles.index') }}">Cancel</a></div>
<form method="post" action="{{ $role->exists ? route('config.roles.update', $role) : route('config.roles.store') }}">@csrf @if($role->exists) @method('put') @endif
<div class="grid grid-3">
    <div class="card">
        <x-field name="code" label="Code" :value="$role->code" required />
        <div class="mt-1"><x-field name="name" label="Name" :value="$role->name" required /></div>
        <div class="mt-1"><x-field name="description" label="Description" :value="$role->description" /></div>
        <div class="mt-1"><x-field name="is_active" type="checkbox" label="Active" :value="$role->is_active" /></div>
    </div>
    <div class="card span-2">
        <h2>Permissions</h2>
        @if($role->code === 'admin')<div class="flash info">The Administrator role always has full access.</div>@endif
        <div class="grid grid-2">
        @foreach($catalog as $group => $perms)
            <div><h3>{{ $group }}</h3>
                @foreach($perms as $code => $label)
                    <label class="check"><input type="checkbox" name="permissions[]" value="{{ $code }}" @checked($role->allows($code)) @disabled($role->code === 'admin')> {{ $label }}</label>
                @endforeach</div>
        @endforeach
        </div>
    </div>
</div>
<button class="btn primary lg" type="submit">Save role</button>
</form>
@endsection
