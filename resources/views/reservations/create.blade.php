@extends('layouts.app')
@section('title', 'New reservation')
@section('content')
<div class="page-head"><div><h1>Reserve a book</h1><div class="sub">Reservations are for titles with no copy on the shelf. The member joins the queue for the next returned copy.</div></div>
    <a class="btn" href="{{ route('reservations.index') }}">Back</a></div>
<div class="grid grid-2">
    <div class="card">
        <h2>1 · Find the book</h2>
        <form method="get"><div class="scan"><input type="search" name="q" value="{{ request('q') }}" placeholder="Title, author, ISBN"><button class="btn">Search</button></div>
            @if(request('member'))<input type="hidden" name="member" value="{{ request('member') }}">@endif</form>
        <ul class="list-plain mt-1">
            @foreach($books as $b)
                <li style="display:flex;justify-content:space-between;gap:1rem"><div><strong>{{ $b->title }}</strong><br><small>{{ $b->author_names }} · {{ $b->available_copies }}/{{ $b->total_copies }} available</small></div>
                    <a class="btn sm" href="{{ route('reservations.create', ['book' => $b->id, 'member' => request('member')]) }}">Select</a></li>
            @endforeach
        </ul>
    </div>
    <div class="card">
        <h2>2 · Reserve for member</h2>
        @if($book)
            <p><strong>{{ $book->title }}</strong><br><small>{{ $book->available_copies }} of {{ $book->total_copies }} copies available · {{ $book->borrowed_copies }} on loan</small></p>
            @if($book->available_copies > 0)<div class="flash warning">A copy is on the shelf now, so the member can borrow it directly.</div>@endif
            <form method="post" action="{{ route('reservations.store') }}">@csrf
                <input type="hidden" name="book_id" value="{{ $book->id }}">
                <x-field name="member_code" label="Member ID" :value="$member?->member_code" required placeholder="Scan or type member ID" />
                <button class="btn primary mt-1" type="submit">Place reservation</button>
            </form>
        @else
            <p class="muted">Select a book first.</p>
        @endif
    </div>
</div>
@endsection
