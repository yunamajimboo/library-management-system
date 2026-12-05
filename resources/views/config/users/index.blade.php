@extends('layouts.app')
@section('title', 'Users')
@section('content')
<div class="page-head"><div><h1>System users</h1><div class="sub">Staff accounts. Users are deactivated, never deleted, so their transaction history stays attributable.</div></div><a class="btn primary" href="{{ route('config.users.create') }}">+ Add user</a></div>
<div class="card flush"><div class="table-wrap"><table class="table">
    <thead><tr><th>Name</th><th>Username</th><th>E-mail</th><th>Role</th><th>Last sign-in</th><th>Status</th><th></th></tr></thead>
    <tbody>@foreach($users as $u)
        <tr><td><strong>{{ $u->name }}</strong></td><td class="mono">{{ $u->username }}</td><td>{{ $u->email }}</td><td>{{ $u->role->name }}</td>
            <td>{{ $u->last_login_at?->format('M d, Y H:i') ?? 'never' }}</td><td><x-status :value="$u->is_active ? 'active' : 'inactive'"/></td>
            <td><a class="btn sm" href="{{ route('config.users.edit', $u) }}">Edit</a> <a class="btn sm ghost" href="{{ route('audit.index', ['user' => $u->id]) }}">Activity</a></td></tr>
    @endforeach</tbody></table></div>{{ $users->links() }}</div>
@endsection
