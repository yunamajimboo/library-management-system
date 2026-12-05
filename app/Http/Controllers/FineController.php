<?php

namespace App\Http\Controllers;

use App\Models\Fine;
use App\Models\FinePayment;
use App\Models\Member;
use App\Services\FineService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FineController extends Controller
{
    public function __construct(protected FineService $fines) {}

    public function index(Request $request)
    {
        $status = $request->input('status', 'open');
        $q = Fine::with(['member', 'borrowingDetail.copy.book']);
        if ($status === 'open') {
            $q->whereIn('status', [Fine::UNPAID, Fine::PARTIAL]);
        } elseif ($status !== 'all') {
            $q->where('status', $status);
        }
        if ($request->filled('type')) {
            $q->where('type', $request->type);
        }
        if ($term = $request->q) {
            $q->where(fn ($w) => $w->where('fine_no', 'like', "%{$term}%")->orWhereHas('member', fn ($m) => $m->search($term)));
        }
        if ($request->filled('from')) {
            $q->where('assessed_on', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $q->where('assessed_on', '<=', $request->to);
        }
        $totals = (clone $q)->reorder()->selectRaw('SUM(amount) amount, SUM(amount_paid) paid, SUM(amount_waived) waived')->first();
        $this->sorted($q, ['no' => 'fine_no', 'date' => 'assessed_on', 'amount' => 'amount', 'balance' => '(amount - amount_paid - amount_waived)'], 'date', 'desc');

        return view('fines.index', ['fines' => $q->paginate($this->perPage())->withQueryString(), 'totals' => $totals, 'status' => $status]);
    }

    public function member(Member $member)
    {
        $member->load('membershipType');
        $open = $member->fines()->with('borrowingDetail.copy.book')->whereIn('status', [Fine::UNPAID, Fine::PARTIAL])->orderBy('assessed_on')->orderBy('id')->get();
        $history = $member->fines()->with('allocations.payment')->whereNotIn('status', [Fine::UNPAID, Fine::PARTIAL])->latest('assessed_on')->limit(50)->get();
        $payments = $member->payments()->with(['receivedBy', 'allocations.fine'])->latest('paid_at')->limit(50)->get();

        return view('fines.member', compact('member', 'open', 'history', 'payments') + ['balance' => $open->sum(fn ($f) => $f->balance())]);
    }

    public function pay(Request $request, Member $member)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => ['required', Rule::in(array_keys(FinePayment::METHODS))],
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:255',
            'fine_ids' => 'nullable|array',
            'fine_ids.*' => 'integer',
        ]);
        $payment = $this->fines->pay($member, (float) $data['amount'], $data['method'], $data['reference'] ?? null, $data['notes'] ?? null,
            $data['fine_ids'] ?? null, $this->userId());

        return back()->with('success', "Payment {$payment->receipt_no} of ".money($payment->amount).' recorded.')->with('print', route('payments.receipt', $payment));
    }

    public function charge(Request $request, Member $member)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Fine::TYPES))],
            'amount' => 'required|numeric|min:0.01|max:9999999',
            'description' => 'required|string|max:255',
        ]);
        $fine = DB::transaction(fn () => $this->fines->assess($member, $data['type'], (float) $data['amount'], $data['description'], $this->userId(), now()));

        return back()->with('success', "Charge {$fine->fine_no} of ".money($fine->amount).' added.');
    }

    public function waive(Request $request, Fine $fine)
    {
        $data = $request->validate(['amount' => 'required|numeric|min:0.01', 'reason' => 'required|string|max:255']);
        $this->fines->waive($fine, (float) $data['amount'], $data['reason'], $this->userId());

        return back()->with('success', 'Fine waived by '.money($data['amount']).'.');
    }

    public function cancel(Request $request, Fine $fine)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $this->fines->cancel($fine, $data['reason'], $this->userId());

        return back()->with('success', "Fine {$fine->fine_no} cancelled.");
    }

    public function payments(Request $request)
    {
        $q = FinePayment::with(['member', 'receivedBy']);
        if ($term = $request->q) {
            $q->where(fn ($w) => $w->where('receipt_no', 'like', "%{$term}%")->orWhere('reference', 'like', "%{$term}%")->orWhereHas('member', fn ($m) => $m->search($term)));
        }
        if ($request->filled('method')) {
            $q->where('method', $request->method);
        }
        if ($request->filled('status')) {
            $q->where('status', $request->status);
        }
        if ($request->filled('from')) {
            $q->where('paid_at', '>=', $request->date('from')->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('paid_at', '<=', $request->date('to')->endOfDay());
        }
        $total = (clone $q)->where('status', 'valid')->sum('amount');
        $this->sorted($q, ['no' => 'receipt_no', 'date' => 'paid_at', 'amount' => 'amount'], 'date', 'desc');

        return view('fines.payments', ['payments' => $q->paginate($this->perPage())->withQueryString(), 'total' => $total]);
    }

    public function receipt(FinePayment $payment)
    {
        $payment->load(['member', 'allocations.fine', 'receivedBy']);

        return view('fines.receipt', ['payment' => $payment, 'balance' => $payment->member->outstandingBalance()]);
    }

    public function reverse(Request $request, FinePayment $payment)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $this->fines->reversePayment($payment, $data['reason'], $this->userId());

        return back()->with('success', "Payment {$payment->receipt_no} reversed. The fines are open again.");
    }
}
