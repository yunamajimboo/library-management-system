@extends('layouts.app')
@section('title', 'Books')
@section('content')
<div class="page-head">
    <div><h1>Book inventory</h1><div class="sub">Titles with live copy counts. Each physical copy is tracked separately.</div></div>
    <div class="actions">
        @can('books.import')
            <a class="btn" href="{{ route('books.import') }}">⇪ Import</a>
            <a class="btn" href="{{ route('books.export', request()->query() + ['format' => 'xlsx']) }}">Excel</a>
            <a class="btn" href="{{ route('books.export', request()->query() + ['format' => 'csv']) }}">CSV</a>
        @endcan
        @can('books.manage')<a class="btn primary" href="{{ route('books.create') }}">+ Add book</a>@endcan
    </div>
</div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Title, author, publisher, ISBN, barcode"></div>
        <div class="f"><label>Author</label><input type="text" name="author" value="{{ request('author') }}"></div>
        <div class="f"><label>ISBN</label><input type="text" name="isbn" value="{{ request('isbn') }}"></div>
        <div class="f"><label>Category</label><select name="category"><option value="">All</option>@foreach($categories as $id => $n)<option value="{{ $id }}" @selected(request('category') == $id)>{{ $n }}</option>@endforeach</select></div>
        <div class="f"><label>Availability</label><select name="availability"><option value="">All</option><option value="available" @selected(request('availability')=='available')>Has available copy</option><option value="unavailable" @selected(request('availability')=='unavailable')>None available</option></select></div>
        <div class="f"><label>Status</label><select name="status"><option value="active" @selected(request('status','active')=='active')>Active</option><option value="inactive" @selected(request('status')=='inactive')>Deactivated</option><option value="all" @selected(request('status')=='all')>All</option></select></div>
        <div class="f"><button class="btn primary" type="submit">Filter</button> <a class="btn ghost" href="{{ route('books.index') }}">Reset</a></div>
    </form>
    <div class="table-wrap">
    <table class="table">
        <thead><tr>
            <th></th>
            <th>{!! sort_link('code', 'Book ID') !!}</th>
            <th>{!! sort_link('title', 'Title') !!}</th>
            <th>Author(s)</th><th>ISBN</th><th>Category</th>
            <th>{!! sort_link('year', 'Year') !!}</th>
            <th class="num">{!! sort_link('total', 'Copies') !!}</th>
            <th class="num">{!! sort_link('available', 'Available') !!}</th>
            <th class="num">Borrowed</th><th class="num">Damaged / Lost</th><th></th>
        </tr></thead>
        <tbody>
        @forelse($books as $b)
            <tr>
                <td>@if($b->cover_url)<img class="cover sm" src="{{ $b->cover_url }}" alt="">@else<div class="cover sm">📕</div>@endif</td>
                <td class="mono nowrap">{{ $b->book_code }}</td>
                <td><a href="{{ route('books.show', $b) }}"><strong>{{ $b->title }}</strong></a>@if(!$b->is_active) <x-status value="inactive" label="Deactivated"/>@endif
                    <br><small>{{ $b->publisher?->name }}{{ $b->edition ? ' · '.$b->edition.' ed.' : '' }}</small></td>
                <td>{{ $b->author_names }}</td>
                <td class="mono">{{ $b->isbn }}</td>
                <td>{{ $b->category?->name }}</td>
                <td>{{ $b->publication_year }}</td>
                <td class="num">{{ $b->total_copies }}</td>
                <td class="num">@if($b->available_copies > 0)<span class="badge available">{{ $b->available_copies }}</span>@else<span class="badge muted">0</span>@endif</td>
                <td class="num">{{ $b->borrowed_copies }}</td>
                <td class="num">{{ $b->damaged_copies }} / {{ $b->lost_copies }}</td>
                <td><a class="btn sm" href="{{ route('books.show', $b) }}">View</a></td>
            </tr>
        @empty
            <tr><td colspan="12" class="empty">No books match your filters.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    {{ $books->links() }}
</div>
@endsection
