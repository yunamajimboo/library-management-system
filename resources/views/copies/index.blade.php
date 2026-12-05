@extends('layouts.app')
@section('title', 'Book copies')
@section('content')
<div class="page-head"><div><h1>Physical copies</h1><div class="sub">Every copy has its own accession number and barcode.</div></div></div>
<div class="card flush">
    <form class="filters" method="get" style="padding:1rem 1.2rem 0">
        <div class="f grow"><label>Search</label><input type="search" name="q" value="{{ request('q') }}" placeholder="Accession no., barcode, title, ISBN"></div>
        <div class="f"><label>Status</label><select name="status"><option value="">All</option>@foreach(\App\Models\BookCopy::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status')==$k)>{{ $v }}</option>@endforeach</select></div>
        <div class="f"><label>Category</label><select name="category"><option value="">All</option>@foreach($categories as $id => $n)<option value="{{ $id }}" @selected(request('category')==$id)>{{ $n }}</option>@endforeach</select></div>
        <div class="f"><label>Location</label><select name="shelf"><option value="">All</option>@foreach($shelves as $id => $n)<option value="{{ $id }}" @selected(request('shelf')==$id)>{{ $n }}</option>@endforeach</select></div>
        <div class="f"><button class="btn primary">Filter</button> <a class="btn ghost" href="{{ route('copies.index') }}">Reset</a></div>
    </form>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>{!! sort_link('accession', 'Accession no.') !!}</th><th>{!! sort_link('title', 'Title') !!}</th><th>Location</th><th>{!! sort_link('status', 'Status') !!}</th><th>{!! sort_link('acquired', 'Acquired') !!}</th><th class="num">{!! sort_link('cost', 'Cost') !!}</th></tr></thead>
        <tbody>
        @forelse($copies as $c)
            <tr><td class="mono"><a href="{{ route('copies.show', $c) }}">{{ $c->accession_number }}</a></td>
                <td><a href="{{ route('books.show', $c->book_id) }}">{{ $c->book->title }}</a></td>
                <td>{{ $c->shelf?->label ?? '—' }}</td><td><x-status :value="$c->status" :label="$c->status_label"/></td>
                <td>{{ $c->acquisition_date?->format('M d, Y') }}</td><td class="num">{{ $c->acquisition_cost !== null ? money($c->acquisition_cost) : '—' }}</td></tr>
        @empty <tr><td colspan="6" class="empty">No copies found.</td></tr> @endforelse
        </tbody></table></div>
    {{ $copies->links() }}
</div>
@endsection
