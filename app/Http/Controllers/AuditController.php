<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $q = AuditLog::with('user')->latest('id');
        foreach (['event' => 'event', 'type' => 'auditable_type', 'id' => 'auditable_id', 'user' => 'user_id'] as $param => $col) {
            if ($request->filled($param)) {
                $q->where($col, $request->input($param));
            }
        }
        if ($term = $request->q) {
            $q->where(fn ($w) => $w->where('description', 'like', "%{$term}%")->orWhere('new_values', 'like', "%{$term}%")->orWhere('old_values', 'like', "%{$term}%"));
        }
        if ($request->filled('from')) {
            $q->where('created_at', '>=', $request->date('from')->startOfDay());
        }
        if ($request->filled('to')) {
            $q->where('created_at', '<=', $request->date('to')->endOfDay());
        }

        return view('audit.index', [
            'logs' => $q->paginate(50)->withQueryString(),
            'events' => AuditLog::distinct()->orderBy('event')->pluck('event'),
            'types' => AuditLog::distinct()->orderBy('auditable_type')->pluck('auditable_type'),
            'users' => User::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(AuditLog $log)
    {
        return view('audit.show', ['log' => $log->load('user')]);
    }
}
