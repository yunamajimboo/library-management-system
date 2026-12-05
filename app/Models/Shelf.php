<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shelf extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function copies(): HasMany
    {
        return $this->hasMany(BookCopy::class);
    }

    public function getLabelAttribute(): string
    {
        return "{$this->location} · Shelf {$this->shelf_number} · Rack {$this->rack_number}";
    }
}
