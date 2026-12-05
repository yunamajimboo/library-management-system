<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Reservation extends Model
{
    use NeverDeleted;

    public const PENDING = 'pending';
    public const READY = 'ready';
    public const FULFILLED = 'fulfilled';
    public const CANCELLED = 'cancelled';
    public const EXPIRED = 'expired';

    public const STATUSES = [
        self::PENDING => 'Pending (in queue)',
        self::READY => 'Ready for pickup',
        self::FULFILLED => 'Fulfilled',
        self::CANCELLED => 'Cancelled',
        self::EXPIRED => 'Expired',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reserved_at' => 'datetime', 'expires_at' => 'date', 'ready_at' => 'datetime', 'hold_until' => 'datetime',
            'notified_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class, 'book_copy_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** 1-based position in the waiting queue for this title (pending only). */
    public function queuePosition(): ?int
    {
        if ($this->status !== self::PENDING) {
            return null;
        }

        return static::where('book_id', $this->book_id)->where('status', self::PENDING)
            ->where(fn ($q) => $q->where('reserved_at', '<', $this->reserved_at)
                ->orWhere(fn ($q2) => $q2->where('reserved_at', $this->reserved_at)->where('id', '<', $this->id)))
            ->count() + 1;
    }
}
