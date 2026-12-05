<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Book extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'replacement_cost' => 'decimal:2'];
    }

    public function authors(): BelongsToMany
    {
        return $this->belongsToMany(Author::class)->withPivot('position')->orderByPivot('position');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function shelf(): BelongsTo
    {
        return $this->belongsTo(Shelf::class);
    }

    public function copies(): HasMany
    {
        return $this->hasMany(BookCopy::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Adds total/available/borrowed/on_hold/damaged/lost/repair copy counts in one query. */
    public function scopeWithCopyCounts(Builder $q): Builder
    {
        return $q->withCount([
            'copies as total_copies' => fn ($c) => $c->where('is_active', true),
            'copies as available_copies' => fn ($c) => $c->where('is_active', true)->where('status', BookCopy::AVAILABLE),
            'copies as borrowed_copies' => fn ($c) => $c->where('status', BookCopy::BORROWED),
            'copies as on_hold_copies' => fn ($c) => $c->where('status', BookCopy::ON_HOLD),
            'copies as damaged_copies' => fn ($c) => $c->where('status', BookCopy::DAMAGED),
            'copies as lost_copies' => fn ($c) => $c->where('status', BookCopy::LOST),
            'copies as repair_copies' => fn ($c) => $c->where('status', BookCopy::FOR_REPAIR),
        ]);
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        if (! $term) {
            return $q;
        }
        $isbn = static::normalizeIsbn($term);

        return $q->where(function ($w) use ($term, $isbn) {
            $w->where('title', 'like', "%{$term}%")
                ->orWhere('subtitle', 'like', "%{$term}%")
                ->orWhere('book_code', 'like', "%{$term}%")
                ->orWhereHas('authors', fn ($a) => $a->where('name', 'like', "%{$term}%"))
                ->orWhereHas('publisher', fn ($a) => $a->where('name', 'like', "%{$term}%"))
                ->orWhereHas('copies', fn ($c) => $c->where('accession_number', $term)->orWhere('barcode', $term));
            if (strlen($isbn) >= 4) {
                $w->orWhere('isbn', 'like', "%{$isbn}%");
            }
        });
    }

    public static function normalizeIsbn(?string $isbn): ?string
    {
        $clean = strtoupper(preg_replace('/[^0-9Xx]/', '', (string) $isbn));

        return $clean === '' ? null : $clean;
    }

    public function getAuthorNamesAttribute(): string
    {
        return $this->authors->pluck('name')->join(', ');
    }

    public function getCoverUrlAttribute(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }
}
