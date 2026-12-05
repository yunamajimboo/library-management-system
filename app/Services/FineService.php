<?php

namespace App\Services;

use App\Exceptions\LibraryRuleException;
use App\Models\AuditLog;
use App\Models\BorrowingDetail;
use App\Models\Fine;
use App\Models\FinePayment;
use App\Models\FinePaymentAllocation;
use App\Models\Member;
use App\Support\Numbering;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FineService
{
    /**
     * Overdue calculation for a loan returned (or evaluated) at $at.
     * overdue_days = calendar days after the due date; chargeable = overdue - grace.
     */
    public function overdue(BorrowingDetail $detail, Carbon $at): array
    {
        $type = $detail->member->membershipType;
        $overdue = max(0, (int) $detail->due_date->copy()->startOfDay()->diffInDays($at->copy()->startOfDay(), false));
        $grace = $type->effectiveGraceDays();
        $chargeable = max(0, $overdue - $grace);
        $amount = round($chargeable * $type->effectiveFinePerDay(), 2);
        if ($amount > 0 && Settings::get('cap_fine_at_replacement')) {
            $cap = $detail->copy->replacementCost();
            if ($cap > 0) {
                $amount = min($amount, $cap);
            }
        }

        return ['overdue_days' => $overdue, 'chargeable_days' => $chargeable, 'amount' => $amount, 'grace_days' => $grace,
            'rate' => $type->effectiveFinePerDay()];
    }

    public function defaultConditionCharge(BorrowingDetail $detail, string $condition): float
    {
        $cost = $detail->copy->replacementCost();

        return match ($condition) {
            'damaged' => round($cost * (float) Settings::get('damage_charge_percent') / 100, 2),
            'lost' => round($cost + (float) Settings::get('lost_processing_fee'), 2),
            default => 0.0,
        };
    }

    public function assess(Member $member, string $type, float $amount, string $description, ?int $userId, Carbon $at,
        ?int $borrowingDetailId = null, ?int $returnDetailId = null): ?Fine
    {
        if ($amount <= 0) {
            return null;
        }

        return Fine::create([
            'fine_no' => Numbering::document('FIN', $at),
            'member_id' => $member->id,
            'borrowing_detail_id' => $borrowingDetailId,
            'return_detail_id' => $returnDetailId,
            'type' => $type,
            'description' => mb_substr($description, 0, 255),
            'amount' => round($amount, 2),
            'assessed_on' => $at->toDateString(),
            'status' => Fine::UNPAID,
            'created_by' => $userId,
        ]);
    }

    /**
     * Record a payment, allocated oldest-first across the selected (or all) open fines.
     * Partial payments are allowed; overpayment is rejected.
     */
    public function pay(Member $member, float $amount, string $method, ?string $reference, ?string $notes, ?array $fineIds,
        int $userId, ?Carbon $at = null): FinePayment
    {
        $at ??= now();
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new LibraryRuleException('Payment amount must be greater than zero.');
        }
        if (! array_key_exists($method, FinePayment::METHODS)) {
            throw new LibraryRuleException('Unknown payment method.');
        }

        return DB::transaction(function () use ($member, $amount, $method, $reference, $notes, $fineIds, $userId, $at) {
            $query = Fine::where('member_id', $member->id)->whereIn('status', [Fine::UNPAID, Fine::PARTIAL])
                ->orderBy('assessed_on')->orderBy('id')->lockForUpdate();
            if ($fineIds) {
                $query->whereIn('id', $fineIds);
            }
            $fines = $query->get();
            $due = round($fines->sum(fn (Fine $f) => $f->balance()), 2);
            if ($fines->isEmpty() || $due <= 0) {
                throw new LibraryRuleException('There is no outstanding balance to pay.');
            }
            if ($amount - $due > 0.004) {
                throw new LibraryRuleException('Payment of '.money($amount).' is more than the outstanding balance of '.money($due).'.');
            }

            $payment = FinePayment::create([
                'receipt_no' => Numbering::document('OR', $at),
                'member_id' => $member->id,
                'paid_at' => $at,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'notes' => $notes,
                'status' => 'valid',
                'received_by' => $userId,
            ]);

            $remaining = $amount;
            foreach ($fines as $fine) {
                if ($remaining <= 0) {
                    break;
                }
                $apply = min($remaining, $fine->balance());
                if ($apply <= 0) {
                    continue;
                }
                FinePaymentAllocation::create(['fine_payment_id' => $payment->id, 'fine_id' => $fine->id, 'amount' => $apply]);
                $fine->amount_paid = round((float) $fine->amount_paid + $apply, 2);
                $fine->refreshStatus();
                $fine->save();
                $remaining = round($remaining - $apply, 2);
            }

            AuditLog::record('payment', $payment, "Payment {$payment->receipt_no} of ".money($amount)." from {$member->member_code}", null,
                ['amount' => $amount, 'method' => $method, 'fines' => $fines->pluck('fine_no')->all()]);

            return $payment;
        });
    }

    public function reversePayment(FinePayment $payment, string $reason, int $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId) {
            $payment = FinePayment::lockForUpdate()->findOrFail($payment->id);
            if ($payment->status === 'reversed') {
                throw new LibraryRuleException('This payment has already been reversed.');
            }
            foreach ($payment->allocations()->with('fine')->get() as $alloc) {
                $fine = Fine::lockForUpdate()->find($alloc->fine_id);
                $fine->amount_paid = round((float) $fine->amount_paid - (float) $alloc->amount, 2);
                $fine->refreshStatus();
                $fine->save();
            }
            $payment->update(['status' => 'reversed', 'reversed_by' => $userId, 'reversed_at' => now(), 'reversal_reason' => $reason]);
            AuditLog::record('payment_reversed', $payment, "Payment {$payment->receipt_no} reversed: {$reason}");
        });
    }

    public function waive(Fine $fine, float $amount, string $reason, int $userId): void
    {
        DB::transaction(function () use ($fine, $amount, $reason, $userId) {
            $fine = Fine::lockForUpdate()->findOrFail($fine->id);
            $amount = round($amount, 2);
            if ($amount <= 0 || $amount - $fine->balance() > 0.004) {
                throw new LibraryRuleException('Waived amount must be between 0 and the outstanding balance ('.money($fine->balance()).').');
            }
            $fine->amount_waived = round((float) $fine->amount_waived + $amount, 2);
            $fine->adjust_reason = $reason;
            $fine->adjusted_by = $userId;
            $fine->refreshStatus();
            $fine->save();
        });
    }

    public function cancel(Fine $fine, string $reason, int $userId): void
    {
        DB::transaction(function () use ($fine, $reason, $userId) {
            $fine = Fine::lockForUpdate()->findOrFail($fine->id);
            if ((float) $fine->amount_paid > 0) {
                throw new LibraryRuleException('A fine with payments cannot be cancelled. Reverse the payments or waive the balance.');
            }
            if ($fine->status === Fine::CANCELLED) {
                throw new LibraryRuleException('Fine is already cancelled.');
            }
            $fine->update(['status' => Fine::CANCELLED, 'adjust_reason' => $reason, 'adjusted_by' => $userId]);
        });
    }
}
