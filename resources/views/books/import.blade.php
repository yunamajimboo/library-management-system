@extends('layouts.app')
@section('title', 'Import books')
@section('content')
<div class="page-head"><div><h1>Import inventory</h1><div class="sub">Upload an Excel (.xlsx) or CSV file. The whole file is validated first; if any row has an error, nothing is imported.</div></div>
    <a class="btn" href="{{ route('books.index') }}">Back</a></div>
<div class="grid grid-2">
    <div class="card">
        <h2>Upload file</h2>
        <form method="post" enctype="multipart/form-data">@csrf
            <x-field name="file" type="file" label="Excel or CSV file" required accept=".xlsx,.xls,.csv" />
            <button class="btn primary mt-2" type="submit">Validate and import</button>
        </form>
    </div>
    <div class="card">
        <h2>File layout</h2>
        <p>Download a template: <a href="{{ route('books.import.template') }}">Excel</a> · <a href="{{ route('books.import.template', ['format' => 'csv']) }}">CSV</a></p>
        <p class="muted">Columns (first row): <span class="mono">{{ implode(', ', $columns) }}</span></p>
        <ul class="muted">
            <li><strong>title</strong>, <strong>authors</strong> and <strong>category</strong> are required. Separate authors with “;”.</li>
            <li>If the ISBN already exists, the row adds <em>copies</em> to that title instead of creating a duplicate.</li>
            <li>Missing categories, publishers and shelf locations are created automatically.</li>
            <li>Each copy gets its own accession number and barcode.</li>
        </ul>
    </div>
</div>
@endsection
