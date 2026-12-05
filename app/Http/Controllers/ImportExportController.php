<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Publisher;
use App\Models\Shelf;
use App\Services\InventoryService;
use App\Support\Exporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportExportController extends Controller
{
    public const IMPORT_COLUMNS = ['isbn', 'title', 'subtitle', 'authors', 'publisher', 'publication_year', 'edition', 'language',
        'pages', 'category', 'location', 'shelf', 'rack', 'replacement_cost', 'copies', 'acquisition_cost', 'acquisition_date'];

    public function __construct(protected InventoryService $inventory) {}

    public function export(Request $request)
    {
        $format = in_array($request->format, ['csv', 'xlsx', 'pdf'], true) ? $request->format : 'xlsx';

        if ($request->level === 'copies') {
            $cols = ['accession' => ['label' => 'Accession No.'], 'barcode' => ['label' => 'Barcode'], 'book_code' => ['label' => 'Book ID'],
                'isbn' => ['label' => 'ISBN'], 'title' => ['label' => 'Title'], 'location' => ['label' => 'Location'],
                'status' => ['label' => 'Status'], 'condition' => ['label' => 'Condition'], 'acquired' => ['label' => 'Acquired', 'type' => 'date'],
                'source' => ['label' => 'Source'], 'cost' => ['label' => 'Cost', 'type' => 'money']];
            $rows = BookCopy::with(['book', 'shelf'])->orderBy('accession_number')->lazy()->map(fn ($c) => [
                'accession' => $c->accession_number, 'barcode' => $c->barcode, 'book_code' => $c->book->book_code, 'isbn' => $c->book->isbn,
                'title' => $c->book->title, 'location' => $c->shelf?->label, 'status' => $c->status_label, 'condition' => $c->condition,
                'acquired' => $c->acquisition_date?->toDateString(), 'source' => $c->acquisition_source, 'cost' => $c->acquisition_cost]);

            return Exporter::download($format, 'copies-'.date('Ymd'), 'Book copies', $cols, $rows);
        }

        $q = Book::with(['authors', 'publisher', 'category', 'shelf'])->withCopyCounts()->search($request->q)->orderBy('title');
        if ($request->filled('category')) {
            $q->where('category_id', $request->category);
        }
        if ($request->input('status', 'active') !== 'all') {
            $q->where('is_active', $request->input('status', 'active') === 'active');
        }
        $cols = ['book_code' => ['label' => 'Book ID'], 'isbn' => ['label' => 'ISBN'], 'title' => ['label' => 'Title'], 'subtitle' => ['label' => 'Subtitle'],
            'authors' => ['label' => 'Authors'], 'publisher' => ['label' => 'Publisher'], 'publication_year' => ['label' => 'Year', 'type' => 'int'],
            'edition' => ['label' => 'Edition'], 'category' => ['label' => 'Category'], 'location' => ['label' => 'Default location'],
            'replacement_cost' => ['label' => 'Replacement cost', 'type' => 'money'], 'total' => ['label' => 'Total copies', 'type' => 'int'],
            'available' => ['label' => 'Available', 'type' => 'int'], 'borrowed' => ['label' => 'Borrowed', 'type' => 'int'],
            'on_hold' => ['label' => 'On hold', 'type' => 'int'], 'damaged' => ['label' => 'Damaged', 'type' => 'int'],
            'lost' => ['label' => 'Lost', 'type' => 'int'], 'repair' => ['label' => 'For repair', 'type' => 'int'], 'status' => ['label' => 'Status']];
        $rows = $q->lazy()->map(fn ($b) => [
            'book_code' => $b->book_code, 'isbn' => $b->isbn, 'title' => $b->title, 'subtitle' => $b->subtitle, 'authors' => $b->authors->pluck('name')->join('; '),
            'publisher' => $b->publisher?->name, 'publication_year' => $b->publication_year, 'edition' => $b->edition, 'category' => $b->category?->name,
            'location' => $b->shelf?->label, 'replacement_cost' => $b->replacement_cost, 'total' => $b->total_copies, 'available' => $b->available_copies,
            'borrowed' => $b->borrowed_copies, 'on_hold' => $b->on_hold_copies, 'damaged' => $b->damaged_copies, 'lost' => $b->lost_copies,
            'repair' => $b->repair_copies, 'status' => $b->is_active ? 'Active' : 'Deactivated']);
        AuditLog::record('exported', 'Book', 'Inventory exported as '.$format);

        return Exporter::download($format, 'inventory-'.date('Ymd'), 'Book inventory', $cols, $rows);
    }

    public function template()
    {
        $cols = collect(self::IMPORT_COLUMNS)->mapWithKeys(fn ($c) => [$c => ['label' => $c]])->all();
        $rows = [[
            'isbn' => '9780131103627', 'title' => 'The C Programming Language', 'subtitle' => '', 'authors' => 'Brian W. Kernighan; Dennis M. Ritchie',
            'publisher' => 'Prentice Hall', 'publication_year' => 1988, 'edition' => '2nd', 'language' => 'English', 'pages' => 272,
            'category' => 'Computer Science', 'location' => 'Main Hall', 'shelf' => 'A', 'rack' => '1', 'replacement_cost' => 1500,
            'copies' => 2, 'acquisition_cost' => 1450, 'acquisition_date' => date('Y-m-d'),
        ]];

        return Exporter::download(request('format') === 'csv' ? 'csv' : 'xlsx', 'book-import-template', 'Import template', $cols, $rows);
    }

    public function showImport()
    {
        return view('books.import', ['columns' => self::IMPORT_COLUMNS]);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240']);
        try {
            $sheet = IOFactory::load($request->file('file')->getRealPath())->getActiveSheet()->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            return back()->with('error', 'Could not read the file: '.$e->getMessage());
        }
        // Find the header row (first row that contains "title").
        $headerIndex = collect($sheet)->search(fn ($r) => in_array('title', array_map(fn ($v) => strtolower(trim((string) $v)), $r), true));
        if ($headerIndex === false) {
            return back()->with('error', 'No header row with a "title" column was found. Download the template for the expected layout.');
        }
        $header = array_map(fn ($v) => strtolower(trim((string) $v)), $sheet[$headerIndex]);
        $rows = [];
        $errors = [];
        $seenIsbn = [];
        foreach (array_slice($sheet, $headerIndex + 1) as $i => $raw) {
            $line = $headerIndex + $i + 2;
            if (! array_filter($raw, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            $r = [];
            foreach ($header as $ci => $h) {
                if ($h !== '') {
                    $r[$h] = is_string($raw[$ci] ?? null) ? trim($raw[$ci]) : ($raw[$ci] ?? null);
                }
            }
            $r['isbn'] = Book::normalizeIsbn((string) ($r['isbn'] ?? ''));
            $rowErr = [];
            if (empty($r['title'])) {
                $rowErr[] = 'title is required';
            }
            if (empty($r['authors'])) {
                $rowErr[] = 'authors is required';
            }
            if (empty($r['category'])) {
                $rowErr[] = 'category is required';
            }
            if ($r['isbn'] && ! preg_match('/^(\d{9}[\dX]|\d{13})$/', $r['isbn'])) {
                $rowErr[] = "invalid ISBN {$r['isbn']}";
            }
            if ($r['isbn'] && isset($seenIsbn[$r['isbn']])) {
                $rowErr[] = "ISBN repeated in file (row {$seenIsbn[$r['isbn']]})";
            }
            $copies = $r['copies'] ?? 1;
            if ($copies === '' || $copies === null) {
                $copies = 1;
            }
            if (! is_numeric($copies) || (int) $copies < 0 || (int) $copies > 500) {
                $rowErr[] = 'copies must be 0–500';
            }
            foreach (['publication_year', 'pages', 'replacement_cost', 'acquisition_cost'] as $num) {
                if (($r[$num] ?? '') !== '' && $r[$num] !== null && ! is_numeric($r[$num])) {
                    $rowErr[] = "{$num} must be a number";
                }
            }
            if (! empty($r['acquisition_date']) && ! strtotime((string) $r['acquisition_date'])) {
                $rowErr[] = 'acquisition_date is not a valid date';
            }
            if ($rowErr) {
                $errors[] = "Row {$line}: ".implode('; ', $rowErr);
            }
            if ($r['isbn']) {
                $seenIsbn[$r['isbn']] = $line;
            }
            $r['copies'] = (int) $copies;
            $rows[] = $r;
        }
        if ($errors) {
            return back()->with('error', 'Nothing was imported. Fix these rows and upload again.')->with('rule_errors', array_slice($errors, 0, 50));
        }
        if (! $rows) {
            return back()->with('error', 'The file has no data rows.');
        }

        $created = 0;
        $updated = 0;
        $copiesAdded = 0;
        DB::transaction(function () use ($rows, &$created, &$updated, &$copiesAdded) {
            foreach ($rows as $r) {
                $category = Category::firstOrCreate(['name' => $r['category']]);
                $publisher = ! empty($r['publisher']) ? Publisher::firstOrCreate(['name' => $r['publisher']]) : null;
                $shelf = ! empty($r['location']) ? Shelf::firstOrCreate(['location' => $r['location'], 'shelf_number' => (string) ($r['shelf'] ?: '-'),
                    'rack_number' => (string) ($r['rack'] ?: '-')]) : null;
                $copyAttrs = ['acquisition_cost' => is_numeric($r['acquisition_cost'] ?? null) ? $r['acquisition_cost'] : null,
                    'acquisition_date' => ! empty($r['acquisition_date']) ? date('Y-m-d', strtotime((string) $r['acquisition_date'])) : null,
                    'shelf_id' => $shelf?->id];
                $existing = $r['isbn'] ? Book::where('isbn', $r['isbn'])->first() : null;
                if ($existing) {
                    if ($r['copies'] > 0) {
                        $this->inventory->addCopies($existing, $r['copies'], array_filter($copyAttrs), $this->userId());
                        $copiesAdded += $r['copies'];
                    }
                    $updated++;

                    continue;
                }
                $this->inventory->createBook([
                    'isbn' => $r['isbn'], 'title' => $r['title'], 'subtitle' => $r['subtitle'] ?? null, 'publisher_id' => $publisher?->id,
                    'category_id' => $category->id, 'shelf_id' => $shelf?->id,
                    'publication_year' => is_numeric($r['publication_year'] ?? null) ? (int) $r['publication_year'] : null,
                    'edition' => $r['edition'] ?? null, 'language' => $r['language'] ?? null,
                    'pages' => is_numeric($r['pages'] ?? null) ? (int) $r['pages'] : null,
                    'replacement_cost' => is_numeric($r['replacement_cost'] ?? null) ? $r['replacement_cost'] : 0,
                ], $r['authors'], $r['copies'], array_filter($copyAttrs), $this->userId());
                $created++;
                $copiesAdded += $r['copies'];
            }
        });
        AuditLog::record('imported', 'Book', "Import: {$created} new titles, {$updated} existing titles, {$copiesAdded} copies added");

        return redirect()->route('books.index')->with('success', "Import complete: {$created} new title(s), {$updated} existing title(s) matched by ISBN, {$copiesAdded} copies added.");
    }
}
