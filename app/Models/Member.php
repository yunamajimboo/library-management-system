<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    use Auditable;

    public const ACTIVE = 'active';
    public const SUSPENDED = 'suspended';
    public const INACTIVE = 'inactive';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['joined_at' => 'date', 'expires_at' => 'date'];
    }

    public function membershipType(): BelongsTo
    {
        return $this->belongsTo(MembershipType::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(BorrowingDetail::class);
    }

    public function activeLoans(): HasMany
    {
        return $this->loans()->where('status', BorrowingDetail::BORROWED);
    }

    public function borrowings(): HasMany
    {
        return $this->hasMany(BorrowingTransaction::class);
    }

    public function fines(): HasMany
    {
        return $this->hasMany(Fine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FinePayment::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->lt(today());
    }

    /** Status shown to staff: active / expired / suspended / inactive. */
    public function getAccountStatusAttribute(): string
    {
        if ($this->status === self::ACTIVE && $this->isExpired()) {
            return 'expired';
        }

        return $this->status;
    }

    public function outstandingBalance(): float
    {
        return (float) $this->fines()->whereIn('status', [Fine::UNPAID, Fine::PARTIAL])
            ->selectRaw('COALESCE(SUM(amount - amount_paid - amount_waived),0) as bal')->value('bal');
    }

    public function overdueCount(): int
    {
        return $this->activeLoans()->where('due_date', '<', today())->count();
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        if (! $term) {
            return $q;
        }

        return $q->where(function ($w) use ($term) {
            $w->where('member_code', 'like', "%{$term}%")
                ->orWhere('first_name', 'like', "%{$term}%")
                ->orWhere('last_name', 'like', "%{$term}%")
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$term}%"])
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('id_number', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%");
        });
    }
}
