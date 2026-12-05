<?php

namespace App\Http\Controllers;

use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\BorrowingTransaction;
use App\Models\Member;
use App\Models\Reservation;
use App\Services\CirculationService;
use Illuminate\Http\Request;

class BorrowingController extends Controller
{
    public function __construct(protected CirculationService $circ) {}

    public function create(Request $request)
    {
        return view('circulation.checkout', ['prefill' => $request->member]);
    }

    /** JSON: find members by ID / name, or one exact member with eligibility info. */
    public function lookupMember(Request $request)
    {
        $term = trim((string) $request->q);
        if ($term === '') {
            return response()->json(['members' => []]);
        }
        $exact = Member::with('membershipType')->where('member_code', $term)->first();
        if (! $exact && $request->filled('id')) {
            $exact = Member::with('membershipType')->find($request->id);
        }
        if ($exact) {
            return response()->json(['member' => $this->memberPayload($exact)]);
        }
        $list = Member::with('membershipType')->search($term)->orderBy('last_name')->limit(10)->get()
            ->map(fn ($m) => ['id' => $m->id, 'code' => $m->member_code, 'name' => $m->full_name, 'type' => $m->membershipType->name, 'status' => $m->account_status]);

        return response()->json(['members' => $list]);
    }

    protected function memberPayload(Member $m): array
    {
        $problems = $this->circ->memberProblems($m, 0, now());
        $loans = $m->activeLoans()->with('copy.book')->orderBy('due_date')->get();

        return [
            'id' => $m->id, 'code' => $m->member_code, 'name' => $m->full_name, 'type' => $m->membershipType->name,
            'status' => $m->account_status, 'expires' => $m->expires_at->format('M d, Y'),
            'max' => $m->membershipType->effectiveMaxBooks(), 'loan_days' => $m->membershipType->effectiveLoanDays(),
            'on_loan' => $loans->count(), 'overdue' => $loans->filter->isOverdue()->count(),
            'balance' => $m->outstandingBalance(), 'due_date' => $this->circ->dueDateFor($m, now())->format('M d, Y'),
            'problems' => $problems, 'url' => route('members.show', $m),
            'loans' => $loans->map(fn ($l) => ['title' => $l->copy->book->title, 'acc' => $l->copy->accession_number,
                'due' => $l->due_date->format('M d, Y'), 'overdue' => $l->isOverdue()])->values(),
            'ready' => Reservation::with('copy', 'book')->where('member_id', $m->id)->where('status', Reservation::READY)->get()
                ->map(fn ($r) => ['title' => $r->book->title, 'barcode' => $r->copy?->barcode])->values(),
        ];
    }

    /** JSON: validate a scanned copy for the selected member. */
    public function lookupCopy(Request $request)
    {
        $code = trim((string) $request->barcode);
        $copy = BookCopy::with(['book.authors', 'shelf'])->where('barcode', $code)->orWhere('accession_number', $code)->first();
        $member = Member::find($request->member_id);
        if (! $copy) {
            return response()->json(['message' => "No copy with barcode “{$code}”."], 404);
        }
        $problem = $member ? $this->circ->copyProblem($copy, $member) : null;
        if ($problem) {
            return response()->json(['message' => $problem], 422);
        }

        return response()->json(['copy' => [
            'id' => $copy->id, 'barcode' => $copy->barcode, 'accession' => $copy->accession_number, 'title' => $copy->book->title,
            'authors' => $copy->book->author_names, 'location' => $copy->shelf?->label, 'status' => $copy->status_label,
        ]]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'member_id' => 'required|exists:members,id',
            'barcodes' => 'required|array|min:1|max:50',
            'barcodes.*' => 'required|string|max:50',
            'notes' => 'nullable|string|max:255',
        ], ['barcodes.required' => 'Scan at least one book.']);
        $txn = $this->circ->checkout(Member::findOrFail($data['member_id']), $data['barcodes'], $this->userId(), $data['notes'] ?? null);

        return redirect()->route('borrowings.show', $txn)->with('success', "Checkout {$txn->transaction_no} completed: {$txn->details->count()} book(s), due ".$txn->details->first()->due_date->format('M d, Y').'.')
            ->with('print', route('borrowings.receipt', $txn));
    }

    public function renew(BorrowingDetail $detail)
    {
        $d = $this->circ->renew($detail, $this->userId());

        return back()->with('success', "Loan renewed. New due date: {$d->due_date->format('M d, Y')}.");
    }

    public function index(Request $request)
    {
        $q = BorrowingTransaction::with(['member', 'processedBy'])->withCount('details');
        if ($term = $request->q) {
            $q->where(fn ($w) => $w->where('transaction_no', 'like', "%{$term}%")
                ->orWhereHas('member', fn ($m) => $m->search($term))
                ->orWhereHas('details.copy', fn ($c) => $c->where('accession_number', $term)->orWhere('barcode', $term)));
        }
        if ($request->filled('status')) {
            $q->where('status', $request->status);
        }
        if ($request->filled('from')) {
            $q->where('borrowed_at', '>=', $request->date('from')->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('borrowed_at', '<=', $request->date('to')->endOfDay());
        }
        $this->sorted($q, ['no' => 'transaction_no', 'date' => 'borrowed_at', 'items' => 'details_count'], 'date', 'desc');

        return view('circulation.borrowings', ['txns' => $q->paginate($this->perPage())->withQueryString()]);
    }

    public function loans(Request $request)
    {
        $q = BorrowingDetail::with(['member.membershipType', 'copy.book', 'transaction'])->where('status', BorrowingDetail::BORROWED);
        if ($term = $request->q) {
            $q->where(fn ($w) => $w->whereHas('member', fn ($m) => $m->search($term))
                ->orWhereHas('copy', fn ($c) => $c->where('accession_number', 'like', "%{$term}%")->orWhereHas('book', fn ($b) => $b->where('title', 'like', "%{$term}%"))));
        }
        match ($request->due) {
            'overdue' => $q->where('due_date', '<', today()),
            'today' => $q->where('due_date', today()),
            'soon' => $q->whereBetween('due_date', [today(), today()->addDays((int) setting('due_soon_days'))]),
            default => null,
        };
        $this->sorted($q, ['due' => 'due_date', 'borrowed' => 'borrowed_at'], 'due');

        return view('circulation.loans', ['loans' => $q->paginate($this->perPage())->withQueryString()]);
    }

    public function show(BorrowingTransaction $borrowing)
    {
        $borrowing->load(['member.membershipType', 'details.copy.book', 'details.returnDetail.returnTransaction', 'processedBy', 'cancelledBy']);

        return view('circulation.borrowing-show', ['txn' => $borrowing]);
    }

    public function receipt(BorrowingTransaction $borrowing)
    {
        $borrowing->load(['member.membershipType', 'details.copy.book.authors', 'processedBy']);

        return view('circulation.receipt-borrow', ['txn' => $borrowing]);
    }

    public function cancel(Request $request, BorrowingTransaction $borrowing)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $this->circ->cancel($borrowing, $data['reason'], $this->userId());

        return back()->with('success', "Transaction {$borrowing->transaction_no} cancelled and the copies returned to inventory.");
    }
}
