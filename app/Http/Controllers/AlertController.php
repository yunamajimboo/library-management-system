<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Services\AlertService;
use App\Services\ReservationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AlertController extends Controller
{
    public function index(Request $request)
    {
        $q = Alert::with('member')->latest('id');
        if ($request->filled('type')) {
            $q->where('type', $request->type);
        }
        if ($request->input('show', 'unread') === 'unread') {
            $q->whereNull('read_at');
        }
        $counts = Alert::unread()->selectRaw('type, count(*) c')->groupBy('type')->pluck('c', 'type');

        return view('alerts.index', ['alerts' => $q->paginate(50)->withQueryString(), 'counts' => $counts,
            'lastRun' => Cache::get('lms.daily_run')]);
    }

    public function read(Alert $alert)
    {
        $alert->update(['read_at' => now(), 'read_by' => $this->userId()]);

        return $alert->url ? redirect($alert->url) : back();
    }

    public function readAll(Request $request)
    {
        $q = Alert::unread();
        if ($request->filled('type')) {
            $q->where('type', $request->type);
        }
        $n = $q->update(['read_at' => now(), 'read_by' => $this->userId()]);

        return back()->with('success', "{$n} alert(s) marked as read.");
    }

    public function run(ReservationService $reservations, AlertService $alerts)
    {
        $exp = $reservations->processExpirations();
        $new = $alerts->generate();
        Cache::put('lms.daily_run', today()->toDateString(), now()->addDay());

        return back()->with('success', "Checked now: {$new} new alert(s), {$exp['holds']} expired hold(s), {$exp['queue']} expired reservation(s).");
    }
}
