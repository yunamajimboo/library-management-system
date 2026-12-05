<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BorrowingTransaction extends Model
{
    use NeverDeleted;

    public const OPEN = 'open';
    public const PARTIAL = 'partial';
    public const CLOSED = 'closed';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['borrowed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(BorrowingDetail::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /** Recompute header status from its lines. */
    public function refreshStatus(): void
    {
        if ($this->status === self::CANCELLED) {
            return;
        }
        $statuses = $this->details()->pluck('status');
        $open = $statuses->filter(fn ($s) => $s === BorrowingDetail::BORROWED)->count();
        $this->status = $open === 0 ? self::CLOSED : ($open < $statuses->count() ? self::PARTIAL : self::OPEN);
        $this->save();
    }
}
