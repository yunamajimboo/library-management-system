<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;

abstract class Controller
{
    /** Apply ?sort=&dir= from the request, limited to an allow-list of column => SQL expression. */
    protected function sorted(Builder $query, array $allowed, string $default, string $defaultDir = 'asc'): Builder
    {
        $sort = request('sort');
        $dir = request('dir') === 'desc' ? 'desc' : (request('dir') === 'asc' ? 'asc' : $defaultDir);
        if (! $sort || ! array_key_exists($sort, $allowed)) {
            $sort = $default;
            $dir = request('sort') ? $dir : $defaultDir;
        }

        return $query->orderByRaw($allowed[$sort].' '.$dir);
    }

    protected function perPage(): int
    {
        return in_array((int) request('per_page'), [10, 25, 50, 100], true) ? (int) request('per_page') : 25;
    }

    protected function userId(): int
    {
        return (int) auth()->id();
    }
}
