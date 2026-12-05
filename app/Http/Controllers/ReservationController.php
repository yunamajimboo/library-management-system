<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Member;
use App\Models\Reservation;
use App\Services\ReservationService;
use Illuminate\Http\Request;

class ReservationController extends Controller
{
    public function __construct(protected ReservationService $reservations) {}

    public function index(Request $request)
    {
        $status = $request->input('status', 'active');
        $q = Reservation::with(['book', 'member', 'copy', 'createdBy']);
        if ($status === 'active') {
            $q->whereIn('status', [Reservation::PENDING, Reservation::READY]);
        } elseif ($status !== 'all') {
            $q->where('status', $status);
        }
        if ($term = $request->q) {
            $q->where(fn ($w) => $w->where('reservation_no', 'like', "%{$term}%")->orWhereHas('member', fn ($m) => $m->search($term))
                ->orWhereHas('book', fn ($b) => $b->where('title', 'like', "%{$term}%")));
        }
        $this->sorted($q, ['date' => 'reserved_at', 'expires' => 'expires_at', 'no' => 'reservation_no'], 'date', $status === 'active' ? 'asc' : 'desc');
        $counts = Reservation::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');

        return view('reservations.index', ['reservations' => $q->paginate($this->perPage())->withQueryString(), 'counts' => $counts, 'status' => $status]);
    }

    public function create(Request $request)
    {
        return view('reservations.create', [
            'book' => $request->filled('book') ? Book::withCopyCounts()->find($request->book) : null,
            'member' => $request->filled('member') ? Member::where('member_code', $request->member)->orWhere('id', $request->member)->first() : null,
            'books' => $request->filled('q') ? Book::withCopyCounts()->search($request->q)->where('is_active', true)->limit(20)->get() : collect(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['book_id' => 'required|exists:books,id', 'member_code' => 'required|string']);
        $member = Member::where('member_code', trim($data['member_code']))->first();
        if (! $member) {
            return back()->withInput()->with('error', 'Member ID not found.');
        }
        $res = $this->reservations->reserve($member, Book::findOrFail($data['book_id']), $this->userId());

        return redirect()->route('reservations.index')->with('success', "Reservation {$res->reservation_no} created. {$member->full_name} is #{$res->queuePosition()} in the queue.");
    }

    public function cancel(Request $request, Reservation $reservation)
    {
        $data = $request->validate(['reason' => 'required|string|max:255']);
        $this->reservations->cancel($reservation, $data['reason'], $this->userId());

        return back()->with('success', "Reservation {$reservation->reservation_no} cancelled.");
    }
}
