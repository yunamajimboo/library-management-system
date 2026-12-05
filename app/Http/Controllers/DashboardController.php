<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\Category;
use App\Models\Fine;
use App\Models\FinePayment;
use App\Models\Member;
use App\Models\Reservation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        if (! $user->can('dashboard.view')) {
            return redirect()->route($user->can('circulation.checkout') ? 'checkout' : 'reports.index');
        }
        // Make sure today's reservation expiry and alerts ran even without a cron job.
        if (Cache::get('lms.daily_run') !== today()->toDateString()) {
            Artisan::call('lms:daily');
        }

        $today = today();
        $copyStatus = BookCopy::where('is_active', true)->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $kpis = [
            'titles' => Book::where('is_active', true)->count(),
            'copies' => $copyStatus->sum(),
            'available' => $copyStatus[BookCopy::AVAILABLE] ?? 0,
            'borrowed' => $copyStatus[BookCopy::BORROWED] ?? 0,
            'overdue' => BorrowingDetail::where('status', BorrowingDetail::BORROWED)->where('due_date', '<', $today)->count(),
            'members' => Member::where('status', '!=', Member::INACTIVE)->count(),
            'borrowed_today' => BorrowingDetail::where('status', '!=', 'cancelled')->whereDate('borrowed_at', $today)->count(),
            'returned_today' => BorrowingDetail::whereDate('returned_at', $today)->count(),
            'reserved' => Reservation::whereIn('status', [Reservation::PENDING, Reservation::READY])->count(),
            'ready' => Reservation::where('status', Reservation::READY)->count(),
            'on_hold' => $copyStatus[BookCopy::ON_HOLD] ?? 0,
            'damaged_lost' => ($copyStatus[BookCopy::DAMAGED] ?? 0) + ($copyStatus[BookCopy::LOST] ?? 0) + ($copyStatus[BookCopy::FOR_REPAIR] ?? 0),
            'outstanding' => (float) Fine::whereIn('status', [Fine::UNPAID, Fine::PARTIAL])->sum(DB::raw('amount - amount_paid - amount_waived')),
            'collected_today' => (float) FinePayment::where('status', 'valid')->whereDate('paid_at', $today)->sum('amount'),
            'due_today' => BorrowingDetail::where('status', BorrowingDetail::BORROWED)->whereDate('due_date', $today)->count(),
        ];

        // Last 12 months, oldest first.
        $months = collect(range(11, 0))->map(fn ($i) => $today->copy()->startOfMonth()->subMonths($i));
        $start = $months->first()->copy();
        $borrowByMonth = BorrowingDetail::where('status', '!=', 'cancelled')->where('borrowed_at', '>=', $start)
            ->selectRaw("DATE_FORMAT(borrowed_at, '%Y-%m') m, count(*) c")->groupBy('m')->pluck('c', 'm');
        $returnByMonth = BorrowingDetail::whereNotNull('returned_at')->where('returned_at', '>=', $start)
            ->selectRaw("DATE_FORMAT(returned_at, '%Y-%m') m, count(*) c")->groupBy('m')->pluck('c', 'm');
        // Overdue loans outstanding at each month end (or today for the current month).
        $overdueTrend = $months->map(function ($m) use ($today) {
            $point = $m->copy()->endOfMonth()->min($today->copy()->endOfDay());
            $day = $point->toDateString();

            return BorrowingDetail::where('status', '!=', 'cancelled')->where('borrowed_at', '<=', $point)
                ->where('due_date', '<', $day)
                ->where(fn ($q) => $q->whereNull('returned_at')->orWhere('returned_at', '>', $point))->count();
        });

        $charts = [
            'months' => $months->map(fn ($m) => $m->format('M Y'))->values(),
            'borrowed' => $months->map(fn ($m) => (int) ($borrowByMonth[$m->format('Y-m')] ?? 0))->values(),
            'returned' => $months->map(fn ($m) => (int) ($returnByMonth[$m->format('Y-m')] ?? 0))->values(),
            'overdue' => $overdueTrend->values(),
        ];

        $topBooks = BorrowingDetail::where('borrowing_details.status', '!=', 'cancelled')->where('borrowing_details.borrowed_at', '>=', $start)
            ->join('book_copies', 'book_copies.id', '=', 'borrowing_details.book_copy_id')->join('books', 'books.id', '=', 'book_copies.book_id')
            ->selectRaw('books.id, books.title, count(*) c')->groupBy('books.id', 'books.title')->orderByDesc('c')->limit(10)->get();
        $topMembers = BorrowingDetail::where('borrowing_details.status', '!=', 'cancelled')->where('borrowing_details.borrowed_at', '>=', $start)
            ->join('members', 'members.id', '=', 'borrowing_details.member_id')
            ->selectRaw("members.id, CONCAT(members.first_name, ' ', members.last_name) name, count(*) c")->groupBy('members.id', 'name')->orderByDesc('c')->limit(10)->get();
        $byCategory = Category::query()->join('books', 'books.category_id', '=', 'categories.id')
            ->join('book_copies', 'book_copies.book_id', '=', 'books.id')->where('book_copies.is_active', true)
            ->selectRaw('categories.id, categories.name, count(book_copies.id) c')->groupBy('categories.id', 'categories.name')->orderByDesc('c')->get();

        $overdueList = BorrowingDetail::with(['member', 'copy.book'])->where('status', BorrowingDetail::BORROWED)
            ->where('due_date', '<', $today)->orderBy('due_date')->limit(8)->get();
        $recent = BorrowingDetail::with(['member', 'copy.book'])->where('status', '!=', 'cancelled')->latest('borrowed_at')->limit(8)->get();

        return view('dashboard', compact('kpis', 'charts', 'topBooks', 'topMembers', 'byCategory', 'overdueList', 'recent'));
    }
}
