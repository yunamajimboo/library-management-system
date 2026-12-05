<?php

namespace App\Models;

use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinePaymentAllocation extends Model
{
    use NeverDeleted;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(FinePayment::class, 'fine_payment_id');
    }

    public function fine(): BelongsTo
    {
        return $this->belongsTo(Fine::class);
    }
}
