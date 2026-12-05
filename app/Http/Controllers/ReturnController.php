<?php

namespace App\Http\Controllers;

use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\ReturnDetail;
use App\Models\ReturnTransaction;
use App\Services\CirculationService;
use App\Services\FineService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReturnController extends Controller
{
    public function __construct(protected CirculationService $circ, protected FineService $fines) {}

    public function create(Request $request)
    {
        return view('circulation.return', ['prefill' => $request->barcode]);
    }

    /** JSON: find the open loan for a scanned copy and preview charges. */
    public function lookupLoan(Request $request)
    {
        $code = trim((string) $request->barcode);
        $copy = BookCopy::where('barcode', $code)->orWhere('accession_number', $code)->first();
        if (! $copy) {
            return response()->json(['message' => "No copy with barcode “{$code}”."], 404);
        }
        $loan = BorrowingDetail::with(['member.membershipType', 'copy.book', 'transaction'])->where('book_copy_id', $copy->id)
            ->where('status', BorrowingDetail::BORROWED)->first();
        if (! $loan) {
            return response()->json(['message' => "{$copy->accession_number} is not on loan (status: {$copy->status_label})."], 422);
        }
        $od = $this->fines->overdue($loan, now());
        $others = BorrowingDetail::where('borrowing_transaction_id', $loan->borrowing_transaction_id)->where('status', BorrowingDetail::BORROWED)
            ->where('id', '!=', $loan->id)->with('copy.book')->get();

        return response()->json(['loan' => [
            'id' => $loan->id, 'barcode' => $copy->barcode, 'accession' => $copy->accession_number, 'title' => $loan->copy->book->title,
            'member_id' => $loan->member_id, 'member' => $loan->member->full_name, 'member_code' => $loan->member->member_code,
            'member_url' => route('members.show', $loan->member_id),
            'transaction' => $loan->transaction->transaction_no, 'transaction_url' => route('borrowings.show', $loan->borrowing_transaction_id),
            'borrowed' => $loan->borrowed_at->format('M d, Y'), 'due' => $loan->due_date->format('M d, Y'),
            'overdue_days' => $od['overdue_days'], 'chargeable_days' => $od['chargeable_days'], 'grace' => $od['grace_days'],
            'rate' => $od['rate'], 'fine' => $od['amount'],
            'charges' => ['good' => 0, 'damaged' => $this->fines->defaultConditionCharge($loan, 'damaged'),
                'lost' => $this->fines->defaultConditionCharge($loan, 'lost'), 'for_repair' => 0],
            'others' => $others->map(fn ($o) => ['barcode' => $o->copy->barcode, 'title' => $o->copy->book->title])->values(),
        ]]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.condition' => ['required', Rule::in(array_keys(ReturnDetail::CONDITIONS))],
            'items.*.charge' => 'nullable|numeric|min:0|max:9999999',
            'items.*.remarks' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:255',
        ], ['items.required' => 'Scan at least one book to return.']);
        $rtn = $this->circ->returnItems($data['items'], $this->userId(), $data['notes'] ?? null);
        $msg = "Return {$rtn->return_no} recorded: {$rtn->details->count()} book(s).";
        if ($rtn->total_charges > 0) {
            $msg .= ' Charges of '.money($rtn->total_charges).' were added to the member account.';
        }

        return redirect()->route('returns.show', $rtn)->with('success', $msg)->with('print', route('returns.receipt', $rtn));
    }

    public function index(Request $request)
    {
        $q = ReturnTransaction::with(['member', 'processedBy'])->withCount('details');
        if ($term = $request->q) {
            $q->where(fn ($w) => $w->where('return_no', 'like', "%{$term}%")->orWhereHas('member', fn ($m) => $m->search($term)));
        }
        if ($request->filled('from')) {
            $q->where('returned_at', '>=', $request->date('from')->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('returned_at', '<=', $request->date('to')->endOfDay());
        }
        $this->sorted($q, ['no' => 'return_no', 'date' => 'returned_at', 'charges' => 'total_charges'], 'date', 'desc');

        return view('circulation.returns', ['returns' => $q->paginate($this->perPage())->withQueryString()]);
    }

    public function show(ReturnTransaction $return)
    {
        $return->load(['member', 'details.copy.book', 'details.borrowingDetail.transaction', 'processedBy']);

        return view('circulation.return-show', ['rtn' => $return]);
    }

    public function receipt(ReturnTransaction $return)
    {
        $return->load(['member', 'details.copy.book', 'details.borrowingDetail.transaction', 'processedBy']);

        return view('circulation.receipt-return', ['rtn' => $return, 'balance' => $return->member->outstandingBalance()]);
    }
}
