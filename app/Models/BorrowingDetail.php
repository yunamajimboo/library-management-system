<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BorrowingDetail extends Model
{
    use NeverDeleted;

    public const BORROWED = 'borrowed';
    public const RETURNED = 'returned';
    public const LOST = 'lost';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id', 'active_copy_id'];

    protected function casts(): array
    {
        return ['borrowed_at' => 'datetime', 'due_date' => 'date', 'returned_at' => 'datetime'];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(BorrowingTransaction::class, 'borrowing_transaction_id');
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class, 'book_copy_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function returnDetail(): HasOne
    {
        return $this->hasOne(ReturnDetail::class);
    }

    public function fines(): HasMany
    {
        return $this->hasMany(Fine::class);
    }

    public function isOverdue(?\DateTimeInterface $at = null): bool
    {
        return $this->status === self::BORROWED && $this->due_date->lt(($at ? \Carbon\Carbon::instance($at) : now())->startOfDay());
    }

    public function daysOverdue(?\DateTimeInterface $at = null): int
    {
        $ref = ($at ? \Carbon\Carbon::instance($at) : ($this->returned_at ?? now()))->copy()->startOfDay();

        return max(0, (int) $this->due_date->copy()->startOfDay()->diffInDays($ref, false));
    }
}
