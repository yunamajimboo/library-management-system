<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipType extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'fine_per_day' => 'decimal:2', 'membership_fee' => 'decimal:2'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function effectiveFinePerDay(): float
    {
        return $this->fine_per_day !== null ? (float) $this->fine_per_day : (float) Settings::get('fine_per_day');
    }

    public function effectiveGraceDays(): int
    {
        return $this->grace_days !== null ? (int) $this->grace_days : (int) Settings::get('grace_days');
    }

    public function effectiveLoanDays(): int
    {
        return $this->loan_days ?: (int) Settings::get('default_loan_days');
    }

    public function effectiveMaxBooks(): int
    {
        return $this->max_books ?: (int) Settings::get('default_max_books');
    }
}
