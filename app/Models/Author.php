<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Author extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    public function books(): BelongsToMany
    {
        return $this->belongsToMany(Book::class);
    }

    public static function resolveNames(string|array|null $names): array
    {
        $list = is_array($names) ? $names : preg_split('/[;|]/', (string) $names);

        return collect($list)->map(fn ($n) => trim(preg_replace('/\s+/', ' ', (string) $n)))->filter()->unique()
            ->map(fn ($n) => static::firstOrCreate(['name' => $n])->id)->values()->all();
    }
}
