<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Publisher;
use App\Models\Reservation;
use App\Models\Shelf;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookController extends Controller
{
    public function __construct(protected InventoryService $inventory) {}

    public function index(Request $request)
    {
        $q = Book::query()->with(['authors', 'category', 'publisher'])->withCopyCounts()->search($request->q);
        if ($request->filled('category')) {
            $q->where('category_id', $request->category);
        }
        if ($request->filled('publisher')) {
            $q->where('publisher_id', $request->publisher);
        }
        if ($request->filled('author')) {
            $q->whereHas('authors', fn ($a) => $a->where('name', 'like', '%'.$request->author.'%'));
        }
        if ($request->filled('isbn')) {
            $q->where('isbn', 'like', '%'.Book::normalizeIsbn($request->isbn).'%');
        }
        match ($request->availability) {
            'available' => $q->whereHas('copies', fn ($c) => $c->where('status', BookCopy::AVAILABLE)->where('is_active', true)),
            'unavailable' => $q->whereDoesntHave('copies', fn ($c) => $c->where('status', BookCopy::AVAILABLE)->where('is_active', true)),
            default => null,
        };
        $status = $request->input('status', 'active');
        if ($status !== 'all') {
            $q->where('is_active', $status === 'active');
        }
        $this->sorted($q, [
            'title' => 'title', 'code' => 'book_code', 'year' => 'publication_year', 'total' => 'total_copies',
            'available' => 'available_copies', 'created' => 'books.created_at',
        ], 'title');

        return view('books.index', [
            'books' => $q->paginate($this->perPage())->withQueryString(),
            'categories' => Category::orderBy('name')->pluck('name', 'id'),
            'publishers' => Publisher::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create()
    {
        return view('books.form', ['book' => new Book(['is_active' => true]), ...$this->lookups()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $copies = (int) $request->input('copies', 1);
        $book = $this->inventory->createBook($data['book'], $data['authors'], $copies, [
            'acquisition_cost' => $request->input('acquisition_cost') ?: null,
            'acquisition_date' => $request->input('acquisition_date') ?: null,
            'acquisition_source' => $request->input('acquisition_source', 'purchase'),
        ], $this->userId());

        return redirect()->route('books.show', $book)->with('success', "Book {$book->book_code} created with {$copies} copy/copies.");
    }

    public function show(Book $book)
    {
        $book->load(['authors', 'category', 'publisher', 'shelf', 'createdBy', 'updatedBy']);
        $book->loadCount([
            'copies as total_copies' => fn ($c) => $c->where('is_active', true),
            'copies as available_copies' => fn ($c) => $c->where('is_active', true)->where('status', BookCopy::AVAILABLE),
        ]);
        $copies = $book->copies()->with(['shelf', 'activeLoan.member'])->orderBy('accession_number')->get();
        $statusCounts = $copies->groupBy('status')->map->count();
        $queue = Reservation::with('member')->where('book_id', $book->id)->whereIn('status', [Reservation::PENDING, Reservation::READY])
            ->orderBy('reserved_at')->get();
        $history = \App\Models\BorrowingDetail::with(['member', 'copy', 'transaction'])
            ->whereHas('copy', fn ($c) => $c->where('book_id', $book->id))->latest('borrowed_at')->limit(15)->get();
        $timesBorrowed = \App\Models\BorrowingDetail::whereHas('copy', fn ($c) => $c->where('book_id', $book->id))
            ->where('status', '!=', 'cancelled')->count();
        $audit = AuditLog::with('user')->where(fn ($q) => $q->where('auditable_type', 'Book')->where('auditable_id', $book->id))
            ->latest('id')->limit(10)->get();

        return view('books.show', compact('book', 'copies', 'statusCounts', 'queue', 'history', 'timesBorrowed', 'audit')
            + ['shelves' => Shelf::where('is_active', true)->get()->pluck('label', 'id')]);
    }

    public function edit(Book $book)
    {
        $book->load('authors');

        return view('books.form', ['book' => $book, ...$this->lookups()]);
    }

    public function update(Request $request, Book $book)
    {
        $data = $this->validated($request, $book);
        if ($request->boolean('remove_cover') && $book->cover_path) {
            $data['book']['cover_path'] = null;
        }
        $book->update($data['book'] + ['updated_by' => $this->userId()]);
        $before = $book->authors->pluck('name')->join('; ');
        $this->inventory->syncAuthors($book, $data['authors']);
        $after = $book->fresh('authors')->authors->pluck('name')->join('; ');
        if ($before !== $after) {
            AuditLog::record('updated', $book, 'Authors changed', ['authors' => $before], ['authors' => $after]);
        }

        return redirect()->route('books.show', $book)->with('success', 'Book updated.');
    }

    public function toggle(Book $book)
    {
        if ($book->is_active && $book->copies()->whereIn('status', [BookCopy::BORROWED, BookCopy::ON_HOLD])->exists()) {
            return back()->with('error', 'This book has copies on loan or on hold. Process them before deactivating.');
        }
        $book->update(['is_active' => ! $book->is_active, 'updated_by' => $this->userId()]);

        return back()->with('success', $book->is_active ? 'Book re-activated.' : 'Book deactivated. Its history is kept.');
    }

    protected function lookups(): array
    {
        return [
            'categories' => Category::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'publishers' => Publisher::orderBy('name')->pluck('name', 'id'),
            'shelves' => Shelf::where('is_active', true)->orderBy('location')->orderBy('shelf_number')->orderBy('rack_number')->get()->pluck('label', 'id'),
        ];
    }

    protected function validated(Request $request, ?Book $book = null): array
    {
        $request->merge(['isbn' => Book::normalizeIsbn($request->isbn)]);
        $v = $request->validate([
            'isbn' => ['nullable', 'regex:/^(\d{9}[\dX]|\d{13})$/', Rule::unique('books', 'isbn')->ignore($book?->id)],
            'title' => 'required|string|max:255',
            'subtitle' => 'nullable|string|max:255',
            'authors' => 'required|string|max:500',
            'publisher_id' => 'nullable|exists:publishers,id',
            'new_publisher' => 'nullable|string|max:150',
            'category_id' => 'required|exists:categories,id',
            'shelf_id' => 'nullable|exists:shelves,id',
            'publication_year' => 'nullable|integer|min:1400|max:'.(date('Y') + 1),
            'edition' => 'nullable|string|max:50',
            'language' => 'nullable|string|max:50',
            'pages' => 'nullable|integer|min:1|max:100000',
            'description' => 'nullable|string|max:5000',
            'replacement_cost' => 'nullable|numeric|min:0|max:9999999',
            'cover' => 'nullable|image|max:4096',
            'copies' => $book ? 'nullable' : 'required|integer|min:0|max:500',
            'acquisition_cost' => 'nullable|numeric|min:0',
            'acquisition_date' => 'nullable|date|before_or_equal:today',
            'acquisition_source' => 'nullable|in:purchase,donation,transfer',
        ], ['isbn.regex' => 'ISBN must be 10 or 13 digits (the last ISBN-10 character may be X).']);

        if ($request->filled('new_publisher')) {
            $v['publisher_id'] = Publisher::firstOrCreate(['name' => trim($request->new_publisher)])->id;
        }
        $bookData = collect($v)->only(['isbn', 'title', 'subtitle', 'publisher_id', 'category_id', 'shelf_id', 'publication_year',
            'edition', 'language', 'pages', 'description'])->all();
        $bookData['replacement_cost'] = $v['replacement_cost'] ?? 0;
        if ($request->hasFile('cover')) {
            $bookData['cover_path'] = $request->file('cover')->store('covers', 'public');
        }

        return ['book' => $bookData, 'authors' => $v['authors']];
    }
}
