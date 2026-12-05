<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NeverDeleted;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FinePayment extends Model
{
    use Auditable, NeverDeleted;

    public const METHODS = ['cash' => 'Cash', 'card' => 'Card', 'bank_transfer' => 'Bank transfer', 'e_wallet' => 'E-wallet', 'other' => 'Other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'reversed_at' => 'datetime', 'amount' => 'decimal:2'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FinePaymentAllocation::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
