<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Labels · {{ $book->title }}</title>
<link rel="stylesheet" href="{{ asset('css/app.css') }}">
<style>body{background:#fff;padding:12px} @page{margin:10mm}</style></head>
<body>
<div class="no-print actions" style="margin-bottom:12px"><button class="btn primary" onclick="window.print()">Print</button> <a class="btn" href="{{ route('books.show', $book) }}">Back</a></div>
<div class="labels">
@foreach($copies as $c)
    <div class="label-card">
        <img class="qr" src="{{ route('codes.qr', $c->barcode) }}" alt="">
        <div>
            <img class="bc" src="{{ route('codes.barcode', $c->barcode) }}" alt="">
            <div class="t"><strong class="mono">{{ $c->accession_number }}</strong><br>{{ \Illuminate\Support\Str::limit($book->title, 40) }}<br>
                {{ $c->shelf ? $c->shelf->location.' · S'.$c->shelf->shelf_number.' R'.$c->shelf->rack_number : '' }}<br>{{ setting('library_name') }}</div>
        </div>
    </div>
@endforeach
</div>
</body></html>
