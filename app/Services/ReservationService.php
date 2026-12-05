<?php

namespace App\Services;

use App\Exceptions\LibraryRuleException;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\Member;
use App\Models\Reservation;
use App\Support\Numbering;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReservationService
{
    public function __construct(protected AlertService $alerts) {}

    public function reserve(Member $member, Book $book, int $userId, ?Carbon $at = null): Reservation
    {
        $at ??= now();

        return DB::transaction(function () use ($member, $book, $userId, $at) {
            $member = Member::with('membershipType')->lockForUpdate()->findOrFail($member->id);
            $errors = [];
            if (! $book->is_active) {
                $errors[] = 'This book is deactivated.';
            }
            if ($member->status !== Member::ACTIVE) {
                $errors[] = "Member account is {$member->status}.";
            } elseif ($member->expires_at->lt($at->copy()->startOfDay())) {
                $errors[] = 'Membership expired on '.$member->expires_at->format('M d, Y').'.';
            }
            $available = BookCopy::where('book_id', $book->id)->where('is_active', true)->where('status', BookCopy::AVAILABLE)->count();
            if ($available > 0) {
                $errors[] = "A copy of this book is available now ({$available} on shelf). Borrow it instead of reserving.";
            }
            if (BookCopy::where('book_id', $book->id)->where('is_active', true)->whereNotIn('status', [BookCopy::LOST, BookCopy::WITHDRAWN])->doesntExist()) {
                $errors[] = 'The library has no circulating copy of this book.';
            }
            if (BorrowingDetail::where('member_id', $member->id)->where('status', BorrowingDetail::BORROWED)
                ->whereHas('copy', fn ($q) => $q->where('book_id', $book->id))->exists()) {
                $errors[] = 'Member already has this book on loan.';
            }
            $open = Reservation::where('member_id', $member->id)->whereIn('status', [Reservation::PENDING, Reservation::READY]);
            if ((clone $open)->where('book_id', $book->id)->exists()) {
                $errors[] = 'Member already has an active reservation for this book.';
            }
            $max = $member->membershipType->max_reservations;
            if ($max && (clone $open)->count() >= $max) {
                $errors[] = "Reservation limit reached ({$max}).";
            }
            if ($errors) {
                throw new LibraryRuleException('Reservation not allowed.', $errors);
            }

            $res = Reservation::create([
                'reservation_no' => Numbering::document('RSV', $at),
                'book_id' => $book->id,
                'member_id' => $member->id,
                'reserved_at' => $at,
                'expires_at' => $at->copy()->addDays((int) Settings::get('reservation_expiry_days'))->toDateString(),
                'status' => Reservation::PENDING,
                'created_by' => $userId,
            ]);
            AuditLog::record('reserved', $res, "{$member->member_code} reserved {$book->title}");

            return $res;
        });
    }

    public function cancel(Reservation $reservation, string $reason, int $userId, ?Carbon $at = null): void
    {
        $at ??= now();
        DB::transaction(function () use ($reservation, $reason, $userId, $at) {
            $res = Reservation::lockForUpdate()->findOrFail($reservation->id);
            if (! in_array($res->status, [Reservation::PENDING, Reservation::READY], true)) {
                throw new LibraryRuleException('Only pending or ready reservations can be cancelled.');
            }
            $copyId = $res->status === Reservation::READY ? $res->book_copy_id : null;
            $res->update(['status' => Reservation::CANCELLED, 'closed_at' => $at, 'closed_by' => $userId, 'cancel_reason' => $reason]);
            AuditLog::record('reservation_cancelled', $res, "Reservation {$res->reservation_no} cancelled: {$reason}");
            if ($copyId) {
                $this->releaseHeldCopy(BookCopy::lockForUpdate()->find($copyId), $at);
            }
        });
    }

    /**
     * Called whenever a copy becomes free (return, cancellation, repair done).
     * Puts it on hold for the first member in the queue, else marks it available.
     * Must be called inside a transaction with the copy locked.
     */
    public function releaseHeldCopy(BookCopy $copy, Carbon $at): void
    {
        $next = Reservation::where('book_id', $copy->book_id)->where('status', Reservation::PENDING)
            ->whereDate('expires_at', '>=', $at->toDateString())
            ->orderBy('reserved_at')->orderBy('id')->lockForUpdate()->first();

        if (! $next) {
            $copy->update(['status' => BookCopy::AVAILABLE]);

            return;
        }

        $copy->update(['status' => BookCopy::ON_HOLD]);
        $next->update([
            'status' => Reservation::READY,
            'book_copy_id' => $copy->id,
            'ready_at' => $at,
            'hold_until' => $at->copy()->addDays((int) Settings::get('reservation_hold_days'))->endOfDay(),
            'notified_at' => $at,
        ]);
        $this->alerts->reservationReady($next->fresh(['member', 'book', 'copy']));
    }

    /** Daily: expire uncollected holds (and pass the copy on) and queue entries past their expiry date. */
    public function processExpirations(?Carbon $at = null): array
    {
        $at ??= now();
        $holds = 0;
        $queued = 0;

        $readyIds = Reservation::where('status', Reservation::READY)->where('hold_until', '<', $at)->pluck('id');
        foreach ($readyIds as $id) {
            DB::transaction(function () use ($id, $at, &$holds) {
                $res = Reservation::lockForUpdate()->find($id);
                if ($res->status !== Reservation::READY) {
                    return;
                }
                $res->update(['status' => Reservation::EXPIRED, 'closed_at' => $at, 'cancel_reason' => 'Not collected before hold expiry']);
                AuditLog::record('reservation_expired', $res, "Hold for {$res->reservation_no} expired");
                if ($res->book_copy_id) {
                    $this->releaseHeldCopy(BookCopy::lockForUpdate()->find($res->book_copy_id), $at);
                }
                $holds++;
            });
        }

        $queued = Reservation::where('status', Reservation::PENDING)->whereDate('expires_at', '<', $at->toDateString())
            ->update(['status' => Reservation::EXPIRED, 'closed_at' => $at, 'cancel_reason' => 'Reservation period ended', 'updated_at' => now()]);

        return ['holds' => $holds, 'queue' => $queued];
    }
}
