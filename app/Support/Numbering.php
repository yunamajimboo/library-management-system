<?php

namespace App\Support;

use App\Models\Sequence;
use Illuminate\Support\Facades\DB;

/**
 * Lock-protected sequence numbers. Safe under concurrency because the counter row is
 * locked with SELECT ... FOR UPDATE inside the caller's transaction; uniqueness is also
 * enforced by unique indexes on every generated column.
 */
class Numbering
{
    public static function next(string $name): int
    {
        return DB::transaction(function () use ($name) {
            $seq = Sequence::where('name', $name)->lockForUpdate()->first();
            if (! $seq) {
                Sequence::insertOrIgnore(['name' => $name, 'next_value' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $seq = Sequence::where('name', $name)->lockForUpdate()->first();
            }
            $value = $seq->next_value;
            $seq->increment('next_value');

            return $value;
        });
    }

    public static function bookCode(): string
    {
        return Settings::get('book_prefix', 'BK-').str_pad((string) static::next('book'), 6, '0', STR_PAD_LEFT);
    }

    public static function accession(): string
    {
        return Settings::get('accession_prefix', 'ACC-').str_pad((string) static::next('accession'), 6, '0', STR_PAD_LEFT);
    }

    public static function memberCode(): string
    {
        return Settings::get('member_prefix', 'MEM-').str_pad((string) static::next('member'), 6, '0', STR_PAD_LEFT);
    }

    /** Yearly document numbers, e.g. BRW-2026-000123. */
    public static function document(string $prefix, ?\DateTimeInterface $at = null): string
    {
        $year = ($at ?? now())->format('Y');

        return sprintf('%s-%s-%06d', $prefix, $year, static::next($prefix.'-'.$year));
    }
}
