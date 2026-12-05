@extends('layouts.app')
@section('title', $book->exists ? 'Edit book' : 'Add book')
@section('content')
<div class="page-head">
    <div><h1>{{ $book->exists ? 'Edit '.$book->title : 'Add a new book' }}</h1>
        <div class="sub">{{ $book->exists ? $book->book_code : 'A Book ID and accession numbers for each copy are generated automatically.' }}</div></div>
    <a class="btn" href="{{ $book->exists ? route('books.show', $book) : route('books.index') }}">Cancel</a>
</div>
<form method="post" enctype="multipart/form-data" action="{{ $book->exists ? route('books.update', $book) : route('books.store') }}">
    @csrf @if($book->exists) @method('put') @endif
    <div class="grid grid-3">
        <div class="card span-2">
            <h2>Bibliographic details</h2>
            <div class="form-grid">
                <x-field class="full" name="title" label="Title" :value="$book->title" required maxlength="255" />
                <x-field class="full" name="subtitle" label="Subtitle" :value="$book->subtitle" />
                <x-field class="full" name="authors" label="Author(s)" :value="$book->exists ? $book->authors->pluck('name')->join('; ') : ''" required help="Separate several authors with a semicolon ( ; )." list="author-list" />
                <x-field name="isbn" label="ISBN" :value="$book->isbn" help="10 or 13 digits; dashes are ignored. Must be unique." />
                <x-field name="category_id" label="Category" :options="$categories" :value="$book->category_id" required />
                <x-field name="publisher_id" label="Publisher" :options="$publishers" :value="$book->publisher_id" />
                <x-field name="new_publisher" label="…or new publisher" help="Fill in to create a publisher." />
                <x-field name="publication_year" type="number" label="Publication year" :value="$book->publication_year" min="1400" max="{{ date('Y') + 1 }}" />
                <x-field name="edition" label="Edition" :value="$book->edition" placeholder="e.g. 2nd" />
                <x-field name="language" label="Language" :value="$book->language ?? 'English'" />
                <x-field name="pages" type="number" label="Pages" :value="$book->pages" min="1" />
                <x-field class="full" name="description" type="textarea" label="Description / notes" :value="$book->description" />
            </div>
        </div>
        <div>
            <div class="card">
                <h2>Location & cost</h2>
                <x-field name="shelf_id" label="Default location (shelf / rack)" :options="$shelves" :value="$book->shelf_id" help="New copies are placed here." />
                <div class="mt-1"><x-field name="replacement_cost" type="number" step="0.01" min="0" label="Replacement cost" :value="$book->replacement_cost" help="Used for lost / damaged charges and inventory valuation." /></div>
            </div>
            @unless($book->exists)
            <div class="card">
                <h2>Initial copies</h2>
                <x-field name="copies" type="number" label="Number of copies" value="1" min="0" max="500" required />
                <div class="mt-1"><x-field name="acquisition_cost" type="number" step="0.01" min="0" label="Acquisition cost per copy" help="Defaults to the replacement cost." /></div>
                <div class="mt-1"><x-field name="acquisition_date" type="date" label="Acquisition date" :value="date('Y-m-d')" /></div>
                <div class="mt-1"><x-field name="acquisition_source" label="Source" :options="['purchase' => 'Purchase', 'donation' => 'Donation', 'transfer' => 'Transfer']" value="purchase" :empty="false" /></div>
            </div>
            @endunless
            <div class="card">
                <h2>Cover image</h2>
                @if($book->cover_url)<img src="{{ $book->cover_url }}" class="cover" alt=""><x-field name="remove_cover" type="checkbox" label="Remove current cover" />@endif
                <x-field name="cover" type="file" accept="image/*" help="JPG or PNG, up to 4 MB." />
            </div>
        </div>
    </div>
    <div class="actions"><button class="btn primary lg" type="submit">{{ $book->exists ? 'Save changes' : 'Create book' }}</button></div>
</form>
<datalist id="author-list">@foreach(\App\Models\Author::orderBy('name')->limit(500)->pluck('name') as $a)<option value="{{ $a }}">@endforeach</datalist>
@endsection
