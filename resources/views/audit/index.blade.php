@extends('layouts.app')
@section('title', 'Audit trail')
@section('content')
<div class="page-head"><div><h1>Audit trail</h1><div class="sub">Append-only record of who changed what and when, with previous and new values. Entries cannot be edited or deleted.</div></div></div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Description or values"></div>
        <div class="f"><label>Event</label><select name="event"><option value="">All</option>@foreach($events as $e)<option @selected(request('event')==$e)>{{ $e }}</option>@endforeach</select></div>
        <div class="f"><label>Record type</label><select name="type"><option value="">All</option>@foreach($types as $t)<option @selected(request('type')==$t)>{{ $t }}</option>@endforeach</select></div>
        <div class="f"><label>User</label><select name="user"><option value="">All</option>@foreach($users as $id => $n)<option value="{{ $id }}" @selected(request('user')==$id)>{{ $n }}</option>@endforeach</select></div>
        @include('circulation._date_filters')
        <input type="hidden" name="id" value="{{ request('id') }}">
        <div class="f"><button class="btn primary">Filter</button> <a class="btn ghost" href="{{ route('audit.index') }}">Reset</a></div>
    </form>
    @include('audit._table', ['logs' => $logs])
    {{ $logs->links() }}
</div>
@endsection
