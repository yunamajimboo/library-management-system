@extends('layouts.app')
@section('title', $meta['title'])
@section('content')
<div class="page-head"><div><h1>{{ $meta['title'] }}</h1></div></div>
<div class="grid grid-3">
    <div class="card span-2 flush">
        <form class="filters" method="get" style="padding:1rem 1.2rem 0"><div class="f grow"><input type="search" name="q" value="{{ request('q') }}" placeholder="Search"></div><div class="f"><button class="btn">Search</button></div></form>
        <div class="table-wrap"><table class="table">
            <thead><tr>@foreach($meta['fields'] as $f => $d)<th>{{ $d['label'] }}</th>@endforeach<th class="num">{{ ucfirst($meta['count']) }}</th><th></th></tr></thead>
            <tbody>
            @forelse($items as $it)
                <tr>@foreach($meta['fields'] as $f => $d)<td>@if(($d['type'] ?? '') === 'checkbox')<x-status :value="$it->$f ? 'active' : 'inactive'"/>@else{{ \Illuminate\Support\Str::limit((string) $it->$f, 60) }}@endif</td>@endforeach
                    <td class="num">{{ $it->{$meta['count'].'_count'} }}</td>
                    <td><a class="btn sm" href="{{ route('config.lookups', [$lookup, 'edit' => $it->id]) }}">Edit</a></td></tr>
            @empty <tr><td colspan="9" class="empty">Nothing yet.</td></tr> @endforelse
            </tbody></table></div>
        {{ $items->links() }}
    </div>
    <div class="card">
        <h2>{{ $edit ? 'Edit' : 'Add new' }}</h2>
        <form method="post" action="{{ $edit ? route('config.lookups.update', [$lookup, $edit->id]) : route('config.lookups.store', $lookup) }}">@csrf @if($edit) @method('put') @endif
            @foreach($meta['fields'] as $f => $d)
                <div class="mb-1"><x-field :name="$f" :label="$d['label']" :type="$d['type'] ?? 'text'" :value="$edit ? $edit->$f : (($d['type'] ?? '') === 'checkbox' ? true : null)" :required="str_contains($d['rules'], 'required')" /></div>
            @endforeach
            <button class="btn primary" type="submit">Save</button> @if($edit)<a class="btn ghost" href="{{ route('config.lookups', $lookup) }}">Cancel</a>@endif
        </form>
        <p class="muted mt-2"><small>Records in use are deactivated rather than deleted, so history stays intact.</small></p>
    </div>
</div>
@endsection
