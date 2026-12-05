<?php

use App\Services\AlertService;
use App\Services\ReservationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('lms:daily', function (ReservationService $reservations, AlertService $alerts) {
    $exp = $reservations->processExpirations();
    $new = $alerts->generate();
    Cache::put('lms.daily_run', today()->toDateString(), now()->addDay());
    $this->info("Expired holds: {$exp['holds']}, expired queue entries: {$exp['queue']}, new alerts: {$new}");
})->purpose('Expire reservations and generate due-date, overdue, expiry, fine and inventory alerts');

Schedule::command('lms:daily')->dailyAt('06:00');
Schedule::command('lms:daily')->dailyAt('13:00');
