<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnDetail extends Model
{
    use NeverDeleted;

    public const CONDITIONS = [
        'good' => 'Good condition',
        'damaged' => 'Damaged',
        'lost' => 'Lost',
        'for_repair' => 'For repair',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['overdue_fine' => 'decimal:2', 'condition_charge' => 'decimal:2'];
    }

    public function returnTransaction(): BelongsTo
    {
        return $this->belongsTo(ReturnTransaction::class);
    }

    public function borrowingDetail(): BelongsTo
    {
        return $this->belongsTo(BorrowingDetail::class);
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class, 'book_copy_id');
    }
}
