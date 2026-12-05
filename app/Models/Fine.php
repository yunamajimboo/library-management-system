<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fine extends Model
{
    use Auditable, NeverDeleted;

    public const UNPAID = 'unpaid';
    public const PARTIAL = 'partial';
    public const PAID = 'paid';
    public const WAIVED = 'waived';
    public const CANCELLED = 'cancelled';

    public const TYPES = ['overdue' => 'Overdue', 'damaged' => 'Damaged book', 'lost' => 'Lost book', 'other' => 'Other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'amount_paid' => 'decimal:2', 'amount_waived' => 'decimal:2', 'assessed_on' => 'date'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function borrowingDetail(): BelongsTo
    {
        return $this->belongsTo(BorrowingDetail::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FinePaymentAllocation::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function balance(): float
    {
        if ($this->status === self::CANCELLED) {
            return 0;
        }

        return round((float) $this->amount - (float) $this->amount_paid - (float) $this->amount_waived, 2);
    }

    public function refreshStatus(): void
    {
        if ($this->status === self::CANCELLED) {
            return;
        }
        $bal = $this->balance();
        if ($bal <= 0.004) {
            $this->status = (float) $this->amount_paid > 0 ? self::PAID : self::WAIVED;
        } else {
            $this->status = ((float) $this->amount_paid > 0 || (float) $this->amount_waived > 0) ? self::PARTIAL : self::UNPAID;
        }
    }
}
