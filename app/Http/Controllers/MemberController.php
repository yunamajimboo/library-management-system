<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BorrowingDetail;
use App\Models\Fine;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Reservation;
use App\Support\Exporter;
use App\Support\Numbering;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MemberController extends Controller
{
    protected function filtered(Request $request)
    {
        $q = Member::query()->with('membershipType')->search($request->q)
            ->withCount(['activeLoans as loans_count', 'activeLoans as overdue_count' => fn ($l) => $l->where('due_date', '<', today())])
            ->withSum(['fines as balance' => fn ($f) => $f->whereIn('status', [Fine::UNPAID, Fine::PARTIAL])], DB::raw('amount - amount_paid - amount_waived'));
        if ($request->filled('type')) {
            $q->where('membership_type_id', $request->type);
        }
        match ($request->status) {
            'active' => $q->where('status', Member::ACTIVE)->where('expires_at', '>=', today()),
            'expired' => $q->where('status', Member::ACTIVE)->where('expires_at', '<', today()),
            'suspended' => $q->where('status', Member::SUSPENDED),
            'inactive' => $q->where('status', Member::INACTIVE),
            default => null,
        };
        if ($request->boolean('overdue')) {
            $q->whereHas('activeLoans', fn ($l) => $l->where('due_date', '<', today()));
        }
        if ($request->boolean('owing')) {
            $q->whereHas('fines', fn ($f) => $f->whereIn('status', [Fine::UNPAID, Fine::PARTIAL]));
        }

        return $this->sorted($q, ['code' => 'member_code', 'name' => 'last_name', 'expires' => 'expires_at', 'joined' => 'joined_at',
            'loans' => 'loans_count', 'balance' => 'balance'], 'name');
    }

    public function index(Request $request)
    {
        return view('members.index', [
            'members' => $this->filtered($request)->paginate($this->perPage())->withQueryString(),
            'types' => MembershipType::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function export(Request $request)
    {
        $cols = ['code' => ['label' => 'Member ID'], 'name' => ['label' => 'Name'], 'type' => ['label' => 'Membership type'], 'id_number' => ['label' => 'ID number'],
            'email' => ['label' => 'E-mail'], 'phone' => ['label' => 'Phone'], 'address' => ['label' => 'Address'], 'joined' => ['label' => 'Joined'],
            'expires' => ['label' => 'Expires'], 'status' => ['label' => 'Status'], 'loans' => ['label' => 'Books on loan', 'type' => 'int'],
            'overdue' => ['label' => 'Overdue', 'type' => 'int'], 'balance' => ['label' => 'Unpaid fines', 'type' => 'money']];
        $rows = $this->filtered($request)->get()->map(fn ($m) => ['code' => $m->member_code, 'name' => $m->full_name, 'type' => $m->membershipType->name,
            'id_number' => $m->id_number, 'email' => $m->email, 'phone' => $m->phone, 'address' => $m->address, 'joined' => $m->joined_at->toDateString(),
            'expires' => $m->expires_at->toDateString(), 'status' => $m->account_status, 'loans' => $m->loans_count, 'overdue' => $m->overdue_count,
            'balance' => (float) $m->balance]);

        return Exporter::download(in_array($request->format, ['csv', 'xlsx', 'pdf']) ? $request->format : 'xlsx', 'members-'.date('Ymd'), 'Members', $cols, $rows);
    }

    public function create()
    {
        return view('members.form', ['member' => new Member(['joined_at' => today()]), 'types' => $this->types()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $type = MembershipType::findOrFail($data['membership_type_id']);
        $member = DB::transaction(fn () => Member::create($data + [
            'member_code' => Numbering::memberCode(),
            'joined_at' => $data['joined_at'] ?? today(),
            'expires_at' => $data['expires_at'] ?? today()->addMonths($type->validity_months),
            'status' => Member::ACTIVE,
            'created_by' => $this->userId(),
            'updated_by' => $this->userId(),
        ]));

        return redirect()->route('members.show', $member)->with('success', "Member {$member->member_code} registered.");
    }

    public function show(Request $request, Member $member)
    {
        $member->load('membershipType');
        $loans = $member->activeLoans()->with(['copy.book', 'transaction'])->orderBy('due_date')->get();
        $history = BorrowingDetail::with(['copy.book', 'transaction', 'returnDetail'])->where('member_id', $member->id)
            ->latest('borrowed_at')->paginate(15, ['*'], 'hpage')->withQueryString();
        $fines = $member->fines()->latest('assessed_on')->latest('id')->limit(10)->get();
        $reservations = $member->reservations()->with('book')->latest('reserved_at')->limit(10)->get();
        $stats = [
            'total_borrowed' => BorrowingDetail::where('member_id', $member->id)->where('status', '!=', 'cancelled')->count(),
            'on_loan' => $loans->count(),
            'overdue' => $loans->filter->isOverdue()->count(),
            'balance' => $member->outstandingBalance(),
            'max' => $member->membershipType->effectiveMaxBooks(),
        ];
        $audit = AuditLog::with('user')->where('auditable_type', 'Member')->where('auditable_id', $member->id)->latest('id')->limit(10)->get();

        return view('members.show', compact('member', 'loans', 'history', 'fines', 'reservations', 'stats', 'audit'));
    }

    public function card(Member $member)
    {
        return view('members.card', compact('member'));
    }

    public function edit(Member $member)
    {
        return view('members.form', ['member' => $member, 'types' => $this->types()]);
    }

    public function update(Request $request, Member $member)
    {
        $data = $this->validated($request, $member);
        if (! $request->user()->can('members.manage')) {
            // Assistants may edit contact details only.
            unset($data['membership_type_id'], $data['expires_at'], $data['joined_at']);
        }
        $member->update($data + ['updated_by' => $this->userId()]);

        return redirect()->route('members.show', $member)->with('success', 'Member updated.');
    }

    public function renew(Request $request, Member $member)
    {
        $data = $request->validate(['months' => 'nullable|integer|min:1|max:120']);
        $months = (int) ($data['months'] ?? $member->membershipType->validity_months);
        $from = $member->expires_at->isPast() ? today() : $member->expires_at;
        $member->update(['expires_at' => $from->copy()->addMonths($months), 'updated_by' => $this->userId()]);
        AuditLog::record('membership_renewed', $member, "Renewed for {$months} month(s) until ".$member->expires_at->format('M d, Y'));

        return back()->with('success', 'Membership renewed until '.$member->expires_at->format('M d, Y').'.');
    }

    public function status(Request $request, Member $member)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([Member::ACTIVE, Member::SUSPENDED, Member::INACTIVE])],
            'reason' => 'required_unless:status,active|nullable|string|max:255',
        ]);
        if ($data['status'] === Member::INACTIVE && $member->activeLoans()->exists()) {
            return back()->with('error', 'This member still has books on loan. Process the returns before deactivating.');
        }
        if ($data['status'] !== Member::ACTIVE) {
            // Release any copies held for this member's reservations.
            foreach ($member->reservations()->whereIn('status', [Reservation::PENDING, Reservation::READY])->get() as $res) {
                app(\App\Services\ReservationService::class)->cancel($res, 'Member '.$data['status'], $this->userId());
            }
        }
        $member->update(['status' => $data['status'], 'status_reason' => $data['reason'] ?? null, 'updated_by' => $this->userId()]);

        return back()->with('success', "Member is now {$data['status']}.");
    }

    protected function types()
    {
        return MembershipType::where('is_active', true)->orderBy('name')->get()
            ->mapWithKeys(fn ($t) => [$t->id => "{$t->name} — {$t->effectiveMaxBooks()} books / {$t->effectiveLoanDays()} days"]);
    }

    protected function validated(Request $request, ?Member $member = null): array
    {
        return $request->validate([
            'membership_type_id' => [$member ? 'sometimes' : 'required', 'exists:membership_types,id'],
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'id_number' => 'nullable|string|max:50',
            'email' => ['nullable', 'email', 'max:255', Rule::unique('members', 'email')->ignore($member?->id)],
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255',
            'department' => 'nullable|string|max:100',
            'joined_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:joined_at',
            'notes' => 'nullable|string|max:2000',
        ]);
    }
}
