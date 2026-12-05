<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Shelf;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookCopyController extends Controller
{
    public function __construct(protected InventoryService $inventory) {}

    public function index(Request $request)
    {
        $q = BookCopy::query()->with(['book', 'shelf'])->join('books', 'books.id', '=', 'book_copies.book_id')->select('book_copies.*');
        if ($term = $request->q) {
            $q->where(fn ($w) => $w->where('accession_number', 'like', "%{$term}%")->orWhere('barcode', 'like', "%{$term}%")
                ->orWhere('books.title', 'like', "%{$term}%")->orWhere('books.isbn', 'like', "%{$term}%"));
        }
        if ($request->filled('status')) {
            $q->where('book_copies.status', $request->status);
        }
        if ($request->filled('category')) {
            $q->where('books.category_id', $request->category);
        }
        if ($request->filled('shelf')) {
            $q->where('book_copies.shelf_id', $request->shelf);
        }
        $this->sorted($q, ['accession' => 'accession_number', 'title' => 'books.title', 'status' => 'book_copies.status',
            'acquired' => 'acquisition_date', 'cost' => 'acquisition_cost'], 'accession');

        return view('copies.index', [
            'copies' => $q->paginate($this->perPage())->withQueryString(),
            'categories' => Category::orderBy('name')->pluck('name', 'id'),
            'shelves' => Shelf::orderBy('location')->get()->pluck('label', 'id'),
        ]);
    }

    public function show(BookCopy $copy)
    {
        $copy->load(['book.authors', 'shelf', 'activeLoan.member']);
        $loans = $copy->loans()->with(['member', 'transaction', 'returnDetail.returnTransaction'])->latest('borrowed_at')->paginate(20);
        $audit = AuditLog::with('user')->where('auditable_type', 'BookCopy')->where('auditable_id', $copy->id)->latest('id')->limit(20)->get();

        return view('copies.show', compact('copy', 'loans', 'audit') + ['shelves' => Shelf::where('is_active', true)->get()->pluck('label', 'id')]);
    }

    public function store(Request $request, Book $book)
    {
        $data = $request->validate([
            'count' => 'required|integer|min:1|max:500',
            'shelf_id' => 'nullable|exists:shelves,id',
            'acquisition_cost' => 'nullable|numeric|min:0',
            'acquisition_date' => 'nullable|date|before_or_equal:today',
            'acquisition_source' => 'required|in:purchase,donation,transfer',
            'notes' => 'nullable|string|max:255',
        ]);
        if (! $book->is_active) {
            return back()->with('error', 'Re-activate the book before adding copies.');
        }
        $created = $this->inventory->addCopies($book, (int) $data['count'], $data, $this->userId());

        return back()->with('success', count($created).' copy/copies added: '.collect($created)->pluck('accession_number')->join(', '));
    }

    public function update(Request $request, BookCopy $copy)
    {
        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:50', Rule::unique('book_copies', 'barcode')->ignore($copy->id)],
            'shelf_id' => 'nullable|exists:shelves,id',
            'acquisition_cost' => 'nullable|numeric|min:0',
            'acquisition_date' => 'nullable|date|before_or_equal:today',
            'acquisition_source' => 'required|in:purchase,donation,transfer',
            'notes' => 'nullable|string|max:255',
        ]);
        $copy->update($data + ['updated_by' => $this->userId()]);

        return back()->with('success', 'Copy details updated.');
    }

    public function status(Request $request, BookCopy $copy)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(BookCopy::MANUAL_STATUSES)],
            'reason' => 'required|string|max:200',
        ]);
        $this->inventory->setCopyStatus($copy, $data['status'], $data['reason'], $this->userId());

        return back()->with('success', "{$copy->accession_number} is now ".BookCopy::STATUSES[$data['status']].'.');
    }

    public function labels(Request $request, Book $book)
    {
        $copies = $book->copies()->where('is_active', true)->with('shelf')->orderBy('accession_number')->get();
        if ($request->filled('copy')) {
            $copies = $copies->where('id', (int) $request->copy);
        }

        return view('copies.labels', compact('book', 'copies'));
    }
}
