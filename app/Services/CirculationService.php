<?php

namespace App\Services;

use App\Exceptions\LibraryRuleException;
use App\Models\AuditLog;
use App\Models\BookCopy;
use App\Models\BorrowingDetail;
use App\Models\BorrowingTransaction;
use App\Models\Member;
use App\Models\Reservation;
use App\Models\ReturnDetail;
use App\Models\ReturnTransaction;
use App\Support\Numbering;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CirculationService
{
    public function __construct(protected FineService $fines, protected ReservationService $reservations) {}

    public function dueDateFor(Member $member, Carbon $from): Carbon
    {
        $due = $from->copy()->startOfDay()->addDays($member->membershipType->effectiveLoanDays());
        if (Settings::get('skip_weekends_due') && $due->isWeekend()) {
            $due = $due->next(Carbon::MONDAY);
        }

        return $due;
    }

    /** Member-level checks; returns a list of blocking problems (empty = OK). */
    public function memberProblems(Member $member, int $newItems, Carbon $at): array
    {
        $problems = [];
        if ($member->status !== Member::ACTIVE) {
            $problems[] = 'Member account is '.$member->status.($member->status_reason ? " ({$member->status_reason})" : '').'.';
        }
        if ($member->expires_at->lt($at->copy()->startOfDay())) {
            $problems[] = 'Membership expired on '.$member->expires_at->format('M d, Y').'. Renew the membership first.';
        }
        if (Settings::get('block_on_overdue')) {
            $overdue = BorrowingDetail::where('member_id', $member->id)->where('status', BorrowingDetail::BORROWED)
                ->where('due_date', '<', $at->toDateString())->count();
            if ($overdue > 0) {
                $problems[] = "Member has {$overdue} overdue book(s). Return them before borrowing.";
            }
        }
        $balance = $member->outstandingBalance();
        $limit = (float) Settings::get('max_outstanding_fine');
        if ($balance > $limit + 0.004) {
            $problems[] = 'Member has unpaid penalties of '.money($balance).($limit > 0 ? ' (limit '.money($limit).')' : '').'.';
        }
        $max = $member->membershipType->effectiveMaxBooks();
        $current = BorrowingDetail::where('member_id', $member->id)->where('status', BorrowingDetail::BORROWED)->count();
        if ($newItems > 0 && $current + $newItems > $max) {
            $problems[] = "Borrowing limit for {$member->membershipType->name} is {$max} book(s); member has {$current} and is trying to borrow {$newItems}.";
        }

        return $problems;
    }

    /** Copy-level check for a given member. */
    public function copyProblem(?BookCopy $copy, Member $member): ?string
    {
        if (! $copy) {
            return 'Barcode not found.';
        }
        if (! $copy->is_active || ! $copy->book->is_active) {
            return "{$copy->accession_number} is deactivated.";
        }
        if ($copy->status === BookCopy::ON_HOLD) {
            $holder = Reservation::where('book_copy_id', $copy->id)->where('status', Reservation::READY)->first();
            if (! $holder || $holder->member_id !== $member->id) {
                return "{$copy->accession_number} is on hold for another member's reservation.";
            }

            return null;
        }
        if ($copy->status !== BookCopy::AVAILABLE) {
            return "{$copy->accession_number} is not available (status: {$copy->status_label}).";
        }

        return null;
    }

    /**
     * Check out one or more copies to a member in a single transaction.
     * Locks the member and every copy row so limits and availability cannot be raced.
     */
    public function checkout(Member $member, array $barcodes, int $userId, ?string $notes = null, ?Carbon $at = null): BorrowingTransaction
    {
        $at ??= now();
        $barcodes = array_values(array_unique(array_filter(array_map('trim', $barcodes))));
        if (! $barcodes) {
            throw new LibraryRuleException('Scan at least one book.');
        }

        return DB::transaction(function () use ($member, $barcodes, $userId, $notes, $at) {
            $member = Member::with('membershipType')->lockForUpdate()->findOrFail($member->id);
            $copies = BookCopy::with('book')->where(fn ($q) => $q->whereIn('barcode', $barcodes)->orWhereIn('accession_number', $barcodes))
                ->lockForUpdate()->get();

            $errors = $this->memberProblems($member, count($barcodes), $at);
            $resolved = [];
            foreach ($barcodes as $code) {
                $copy = $copies->first(fn ($c) => $c->barcode === $code || $c->accession_number === $code);
                if ($problem = $this->copyProblem($copy, $member)) {
                    $errors[] = $copy ? $problem : "{$code}: {$problem}";

                    continue;
                }
                if (isset($resolved[$copy->id])) {
                    continue;
                }
                $resolved[$copy->id] = $copy;
            }
            if ($errors) {
                throw new LibraryRuleException('Checkout not allowed.', $errors);
            }

            $txn = BorrowingTransaction::create([
                'transaction_no' => Numbering::document('BRW', $at),
                'member_id' => $member->id,
                'borrowed_at' => $at,
                'status' => BorrowingTransaction::OPEN,
                'notes' => $notes,
                'processed_by' => $userId,
            ]);
            $due = $this->dueDateFor($member, $at);

            foreach ($resolved as $copy) {
                $detail = $txn->details()->create([
                    'book_copy_id' => $copy->id,
                    'member_id' => $member->id,
                    'borrowed_at' => $at,
                    'due_date' => $due->toDateString(),
                    'status' => BorrowingDetail::BORROWED,
                ]);
                $copy->update(['status' => BookCopy::BORROWED]);

                // Fulfil this member's reservation for the title (the held copy, or any queued one).
                $res = Reservation::where('member_id', $member->id)->where('book_id', $copy->book_id)
                    ->whereIn('status', [Reservation::READY, Reservation::PENDING])
                    ->orderByRaw('book_copy_id = ? desc', [$copy->id])->lockForUpdate()->first();
                if ($res) {
                    $otherHeld = $res->status === Reservation::READY && $res->book_copy_id !== $copy->id ? $res->book_copy_id : null;
                    $res->update(['status' => Reservation::FULFILLED, 'borrowing_detail_id' => $detail->id, 'closed_at' => $at,
                        'closed_by' => $userId, 'book_copy_id' => $copy->id]);
                    if ($otherHeld) {
                        $this->reservations->releaseHeldCopy(BookCopy::lockForUpdate()->find($otherHeld), $at);
                    }
                }
            }

            AuditLog::record('checkout', $txn, "{$txn->transaction_no}: ".count($resolved)." book(s) to {$member->member_code}", null, [
                'member' => $member->member_code,
                'copies' => collect($resolved)->pluck('accession_number')->values()->all(),
                'due_date' => $due->toDateString(),
            ]);

            return $txn->load('details.copy.book', 'member');
        });
    }

    /**
     * Process the return of one or more loans belonging to a single member.
     * $items: [borrowing_detail_id => ['condition' => good|damaged|lost|for_repair, 'charge' => ?float, 'remarks' => ?string]]
     */
    public function returnItems(array $items, int $userId, ?string $notes = null, ?Carbon $at = null): ReturnTransaction
    {
        $at ??= now();
        if (! $items) {
            throw new LibraryRuleException('Select at least one book to return.');
        }

        return DB::transaction(function () use ($items, $userId, $notes, $at) {
            $details = BorrowingDetail::with(['copy.book', 'member.membershipType', 'transaction'])
                ->whereIn('id', array_keys($items))->lockForUpdate()->get();
            if ($details->count() !== count($items)) {
                throw new LibraryRuleException('One or more loans could not be found.');
            }
            $errors = [];
            foreach ($details as $d) {
                if ($d->status !== BorrowingDetail::BORROWED) {
                    $errors[] = "{$d->copy->accession_number} is not currently on loan.";
                }
                if (! array_key_exists($items[$d->id]['condition'] ?? 'good', ReturnDetail::CONDITIONS)) {
                    $errors[] = "Invalid condition for {$d->copy->accession_number}.";
                }
            }
            if ($details->pluck('member_id')->unique()->count() > 1) {
                $errors[] = 'Books from different members must be returned in separate transactions.';
            }
            if ($errors) {
                throw new LibraryRuleException('Return not allowed.', $errors);
            }

            $member = $details->first()->member;
            $rtn = ReturnTransaction::create([
                'return_no' => Numbering::document('RTN', $at),
                'member_id' => $member->id,
                'returned_at' => $at,
                'notes' => $notes,
                'processed_by' => $userId,
            ]);

            $total = 0;
            $freed = [];
            foreach ($details as $d) {
                $item = $items[$d->id];
                $condition = $item['condition'] ?? 'good';
                $od = $this->fines->overdue($d, $at);
                $charge = isset($item['charge']) && $item['charge'] !== '' && $item['charge'] !== null
                    ? max(0, round((float) $item['charge'], 2))
                    : $this->fines->defaultConditionCharge($d, $condition);

                $rd = ReturnDetail::create([
                    'return_transaction_id' => $rtn->id,
                    'borrowing_detail_id' => $d->id,
                    'book_copy_id' => $d->book_copy_id,
                    'condition' => $condition,
                    'overdue_days' => $od['overdue_days'],
                    'chargeable_days' => $od['chargeable_days'],
                    'overdue_fine' => $od['amount'],
                    'condition_charge' => $condition === 'good' ? 0 : $charge,
                    'remarks' => $item['remarks'] ?? null,
                ]);

                $title = $d->copy->book->title;
                $this->fines->assess($member, 'overdue', $od['amount'],
                    "Overdue {$od['chargeable_days']} day(s) × ".money($od['rate'])." – {$title} ({$d->copy->accession_number})",
                    $userId, $at, $d->id, $rd->id);
                if ($condition !== 'good' && $charge > 0) {
                    $type = $condition === 'lost' ? 'lost' : 'damaged';
                    $label = ReturnDetail::CONDITIONS[$condition];
                    $this->fines->assess($member, $type, $charge, "{$label} – {$title} ({$d->copy->accession_number})", $userId, $at, $d->id, $rd->id);
                }
                $total += $od['amount'] + ($condition === 'good' ? 0 : $charge);

                $d->update(['status' => $condition === 'lost' ? BorrowingDetail::LOST : BorrowingDetail::RETURNED, 'returned_at' => $at]);

                $copy = $d->copy;
                $copy = BookCopy::lockForUpdate()->find($copy->id);
                match ($condition) {
                    'good' => $freed[] = $copy,
                    'damaged' => $copy->update(['status' => BookCopy::DAMAGED, 'condition' => 'damaged']),
                    'lost' => $copy->update(['status' => BookCopy::LOST]),
                    'for_repair' => $copy->update(['status' => BookCopy::FOR_REPAIR]),
                };
            }

            // Returned-in-good-condition copies go to the reservation queue first, otherwise back on the shelf.
            foreach ($freed as $copy) {
                $this->reservations->releaseHeldCopy($copy, $at);
            }

            $rtn->update(['total_charges' => round($total, 2)]);
            $details->pluck('transaction')->unique('id')->each(fn ($t) => $t->refreshStatus());

            AuditLog::record('return', $rtn, "{$rtn->return_no}: ".$details->count()." book(s) from {$member->member_code}", null, [
                'copies' => $details->map(fn ($d) => $d->copy->accession_number.' ('.($items[$d->id]['condition'] ?? 'good').')')->all(),
                'charges' => round($total, 2),
            ]);

            return $rtn->load('details.copy.book', 'details.borrowingDetail.transaction', 'member');
        });
    }

    public function renew(BorrowingDetail $detail, int $userId, ?Carbon $at = null): BorrowingDetail
    {
        $at ??= now();

        return DB::transaction(function () use ($detail, $userId, $at) {
            $d = BorrowingDetail::with(['member.membershipType', 'copy.book'])->lockForUpdate()->findOrFail($detail->id);
            $errors = [];
            if ($d->status !== BorrowingDetail::BORROWED) {
                $errors[] = 'Loan is not active.';
            }
            if ($d->due_date->lt($at->copy()->startOfDay())) {
                $errors[] = 'Overdue loans cannot be renewed. Return the book and settle the fine.';
            }
            $max = $d->member->membershipType->max_renewals;
            if ($d->renewal_count >= $max) {
                $errors[] = "Renewal limit reached ({$max}).";
            }
            if (Reservation::where('book_id', $d->copy->book_id)->where('status', Reservation::PENDING)->exists()) {
                $errors[] = 'Other members are waiting for this book.';
            }
            if ($p = $this->memberProblems($d->member, 0, $at)) {
                $errors = array_merge($errors, array_filter($p, fn ($x) => ! str_contains($x, 'overdue')));
            }
            if ($errors) {
                throw new LibraryRuleException('Renewal not allowed.', $errors);
            }
            $old = $d->due_date->toDateString();
            $d->update(['due_date' => $this->dueDateFor($d->member, $at)->toDateString(), 'renewal_count' => $d->renewal_count + 1]);
            AuditLog::record('renewed', $d, "Loan of {$d->copy->accession_number} renewed", ['due_date' => $old], ['due_date' => $d->due_date->toDateString()]);

            return $d;
        });
    }

    /** Reverse a checkout made in error. Only allowed while every item is still on loan. */
    public function cancel(BorrowingTransaction $txn, string $reason, int $userId, ?Carbon $at = null): void
    {
        $at ??= now();
        DB::transaction(function () use ($txn, $reason, $userId, $at) {
            $txn = BorrowingTransaction::lockForUpdate()->findOrFail($txn->id);
            if ($txn->status !== BorrowingTransaction::OPEN) {
                throw new LibraryRuleException('Only transactions with no returns can be cancelled.');
            }
            $details = $txn->details()->lockForUpdate()->get();
            foreach ($details as $d) {
                $d->update(['status' => BorrowingDetail::CANCELLED]);
                // A fulfilled reservation goes back to the queue head as ready for the same member.
                $res = Reservation::where('borrowing_detail_id', $d->id)->first();
                $copy = BookCopy::lockForUpdate()->find($d->book_copy_id);
                if ($res) {
                    $res->update(['status' => Reservation::READY, 'borrowing_detail_id' => null, 'closed_at' => null, 'closed_by' => null,
                        'hold_until' => $at->copy()->addDays((int) Settings::get('reservation_hold_days'))->endOfDay()]);
                    $copy->update(['status' => BookCopy::ON_HOLD]);
                } else {
                    $this->reservations->releaseHeldCopy($copy, $at);
                }
            }
            $txn->update(['status' => BorrowingTransaction::CANCELLED, 'cancelled_by' => $userId, 'cancelled_at' => $at, 'cancel_reason' => $reason]);
            AuditLog::record('checkout_cancelled', $txn, "{$txn->transaction_no} cancelled: {$reason}");
        });
    }
}
