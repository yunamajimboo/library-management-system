<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BookCopy extends Model
{
    use Auditable;

    public const AVAILABLE = 'available';
    public const BORROWED = 'borrowed';
    public const ON_HOLD = 'on_hold';
    public const DAMAGED = 'damaged';
    public const LOST = 'lost';
    public const FOR_REPAIR = 'for_repair';
    public const WITHDRAWN = 'withdrawn';

    public const STATUSES = [
        self::AVAILABLE => 'Available',
        self::BORROWED => 'Borrowed',
        self::ON_HOLD => 'On hold (reserved)',
        self::DAMAGED => 'Damaged',
        self::LOST => 'Lost',
        self::FOR_REPAIR => 'For repair',
        self::WITHDRAWN => 'Withdrawn',
    ];

    /** Statuses a librarian may set by hand (borrowed / on hold only change through circulation). */
    public const MANUAL_STATUSES = [self::AVAILABLE, self::DAMAGED, self::LOST, self::FOR_REPAIR, self::WITHDRAWN];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'acquisition_date' => 'date', 'acquisition_cost' => 'decimal:2'];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function shelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(BorrowingDetail::class);
    }

    public function activeLoan(): HasOne
    {
        return $this->hasOne(BorrowingDetail::class)->where('status', BorrowingDetail::BORROWED);
    }

    public function replacementCost(): float
    {
        $cost = (float) ($this->acquisition_cost ?? 0);

        return $cost > 0 ? $cost : (float) ($this->book->replacement_cost ?? 0);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
