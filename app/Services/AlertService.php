<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\Fine;
use App\Models\Member;
use App\Models\Reservation;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class AlertService
{
    public const TYPES = [
        'due_soon' => 'Due soon',
        'overdue' => 'Overdue',
        'reservation_ready' => 'Reservation ready',
        'membership_expiring' => 'Membership expiring',
        'unpaid_fines' => 'Unpaid penalties',
        'low_inventory' => 'Low inventory',
        'high_demand' => 'Frequently requested',
    ];

    /** Create an alert once per dedupe key; optionally e-mail the member. */
    public function raise(string $type, string $key, string $title, string $message, string $severity = 'info',
        ?Member $member = null, ?int $bookId = null, ?string $url = null, bool $email = false): ?Alert
    {
        $alert = Alert::firstOrCreate(['dedupe_key' => mb_substr($key, 0, 150)], [
            'type' => $type, 'severity' => $severity, 'title' => mb_substr($title, 0, 255), 'message' => $message,
            'member_id' => $member?->id, 'book_id' => $bookId, 'url' => $url,
        ]);

        if ($alert->wasRecentlyCreated && $email && $member?->email && Settings::get('email_members')) {
            try {
                Mail::raw($message."\n\n— ".Settings::get('library_name'), function ($m) use ($member, $title) {
                    $m->to($member->email, $member->full_name)->subject($title);
                });
                $alert->update(['emailed_at' => now()]);
            } catch (\Throwable $e) {
                Log::warning('Alert e-mail failed: '.$e->getMessage());
            }
        }

        return $alert;
    }

    public function reservationReady(Reservation $res): void
    {
        $this->raise('reservation_ready', "res_ready:{$res->id}:{$res->book_copy_id}",
            "Reserved book ready: {$res->book->title}",
            "Hello {$res->member->full_name}, your reserved book \"{$res->book->title}\" (copy {$res->copy->accession_number}) is ready for pickup. "
            .'It will be held for you until '.$res->hold_until->format('M d, Y').'.',
            'info', $res->member, $res->book_id, route('reservations.index', ['status' => 'ready']), true);
    }

    /** Scan the database and raise all time-based alerts. Safe to run many times a day. */
    public function generate(?Carbon $at = null): int
    {
        $at ??= now();
        $today = $at->copy()->startOfDay();
        $count = Alert::count();

        // Due soon
        $soon = $today->copy()->addDays((int) Settings::get('due_soon_days'));
        BorrowingDetail::with(['member', 'copy.book'])->where('status', BorrowingDetail::BORROWED)
            ->whereBetween('due_date', [$today->toDateString(), $soon->toDateString()])
            ->chunkById(200, function ($loans) {
                foreach ($loans as $l) {
                    $this->raise('due_soon', "due_soon:{$l->id}:{$l->due_date->toDateString()}",
                        "Due soon: {$l->copy->book->title}",
                        "Hello {$l->member->full_name}, \"{$l->copy->book->title}\" ({$l->copy->accession_number}) is due on {$l->due_date->format('M d, Y')}.",
                        'info', $l->member, $l->copy->book_id, route('members.show', $l->member_id), true);
                }
            });

        // Overdue
        BorrowingDetail::with(['member', 'copy.book'])->where('status', BorrowingDetail::BORROWED)
            ->where('due_date', '<', $today->toDateString())
            ->chunkById(200, function ($loans) use ($at) {
                foreach ($loans as $l) {
                    $days = $l->daysOverdue($at);
                    $this->raise('overdue', "overdue:{$l->id}",
                        "Overdue: {$l->copy->book->title}",
                        "Hello {$l->member->full_name}, \"{$l->copy->book->title}\" ({$l->copy->accession_number}) was due on {$l->due_date->format('M d, Y')} ({$days} day(s) overdue). Please return it as soon as possible; fines apply.",
                        'danger', $l->member, $l->copy->book_id, route('members.show', $l->member_id), true);
                }
            });

        // Membership expiry
        $expLimit = $today->copy()->addDays((int) Settings::get('membership_expiry_alert_days'));
        Member::where('status', Member::ACTIVE)->whereBetween('expires_at', [$today->toDateString(), $expLimit->toDateString()])
            ->chunkById(200, function ($members) {
                foreach ($members as $m) {
                    $this->raise('membership_expiring', "mem_exp:{$m->id}:{$m->expires_at->toDateString()}",
                        "Membership expiring: {$m->full_name}",
                        "Hello {$m->full_name}, your library membership ({$m->member_code}) expires on {$m->expires_at->format('M d, Y')}. Please renew at the circulation desk.",
                        'warning', $m, null, route('members.show', $m->id), true);
                }
            });

        // Unpaid penalties (one reminder per member per week)
        $week = $at->format('o-\WW');
        $owing = Fine::selectRaw('member_id, SUM(amount - amount_paid - amount_waived) as bal')
            ->whereIn('status', [Fine::UNPAID, Fine::PARTIAL])->groupBy('member_id')->havingRaw('bal > 0')->get();
        $members = Member::whereIn('id', $owing->pluck('member_id'))->get()->keyBy('id');
        foreach ($owing as $row) {
            $m = $members[$row->member_id];
            $this->raise('unpaid_fines', "unpaid:{$m->id}:{$week}", "Unpaid penalties: {$m->full_name}",
                "Hello {$m->full_name}, you have unpaid library penalties of ".money($row->bal).'. Please settle them at the circulation desk.',
                'warning', $m, null, route('fines.member', $m->id), true);
        }

        // Low inventory and frequently requested titles
        $threshold = (int) Settings::get('low_inventory_threshold');
        $demand = max(1, (int) Settings::get('high_demand_reservations'));
        Book::where('is_active', true)->withCopyCounts()
            ->withCount(['reservations as waiting' => fn ($q) => $q->where('status', Reservation::PENDING)])
            ->chunkById(200, function ($books) use ($threshold, $demand, $week) {
                foreach ($books as $b) {
                    if ($b->total_copies > 0 && $b->available_copies <= $threshold && $b->waiting > 0) {
                        $this->raise('low_inventory', "low_inv:{$b->id}:{$week}", "Low inventory: {$b->title}",
                            "{$b->available_copies} of {$b->total_copies} copies available and {$b->waiting} member(s) waiting. Consider acquiring more copies.",
                            'warning', null, $b->id, route('books.show', $b->id));
                    }
                    if ($b->waiting >= $demand) {
                        $this->raise('high_demand', "demand:{$b->id}:{$week}", "Frequently requested: {$b->title}",
                            "{$b->waiting} reservations are waiting for this title ({$b->total_copies} copies).",
                            'info', null, $b->id, route('books.show', $b->id));
                    }
                }
            });

        return Alert::count() - $count;
    }
}
