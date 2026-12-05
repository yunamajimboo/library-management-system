<?php

use App\Support\Settings;

if (! function_exists('money')) {
    function money(float|int|string|null $amount): string
    {
        return Settings::get('currency_symbol', '').number_format((float) $amount, 2);
    }
}

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}

if (! function_exists('sort_link')) {
    /** Column header link that toggles sort direction while keeping other query params. */
    function sort_link(string $column, string $label): string
    {
        $current = request('sort');
        $dir = request('dir', 'asc');
        $newDir = ($current === $column && $dir === 'asc') ? 'desc' : 'asc';
        $arrow = $current === $column ? ($dir === 'asc' ? ' ▲' : ' ▼') : '';
        $url = request()->fullUrlWithQuery(['sort' => $column, 'dir' => $newDir, 'page' => null]);

        return '<a class="sort" href="'.e($url).'">'.e($label).$arrow.'</a>';
    }
}
