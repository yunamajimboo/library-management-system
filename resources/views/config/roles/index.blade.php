@extends('layouts.app')
@section('title', 'Roles')
@section('content')
<div class="page-head"><div><h1>Roles and permissions</h1></div><a class="btn primary" href="{{ route('config.roles.create') }}">+ Add role</a></div>
<div class="card flush"><div class="table-wrap"><table class="table">
    <thead><tr><th>Role</th><th>Description</th><th class="num">Users</th><th class="num">Permissions</th><th>Status</th><th></th></tr></thead>
    <tbody>@foreach($roles as $r)
        <tr><td><strong>{{ $r->name }}</strong> <small class="mono">{{ $r->code }}</small></td><td>{{ $r->description }}</td><td class="num">{{ $r->users_count }}</td>
            <td class="num">{{ in_array('*', $r->permissions) ? 'All' : count($r->permissions) }}</td><td><x-status :value="$r->is_active ? 'active' : 'inactive'"/></td>
            <td><a class="btn sm" href="{{ route('config.roles.edit', $r) }}">Edit</a></td></tr>
    @endforeach</tbody></table></div></div>
<div class="card"><h2>Permission matrix</h2><div class="table-wrap"><table class="table compact">
    <thead><tr><th>Permission</th>@foreach($roles as $r)<th class="text-center">{{ $r->name }}</th>@endforeach</tr></thead>
    <tbody>@foreach($catalog as $group => $perms)
        <tr class="group-row"><td colspan="{{ $roles->count() + 1 }}">{{ $group }}</td></tr>
        @foreach($perms as $code => $label)<tr><td>{{ $label }} <small class="mono muted">{{ $code }}</small></td>@foreach($roles as $r)<td class="text-center">{{ $r->allows($code) ? '✔' : '' }}</td>@endforeach</tr>@endforeach
    @endforeach</tbody></table></div></div>
@endsection
