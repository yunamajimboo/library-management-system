<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Models\MembershipType;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MembershipTypeController extends Controller
{
    public function index()
    {
        return view('config.membership-types.index', ['types' => MembershipType::withCount('members')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('config.membership-types.form', ['type' => new MembershipType(['is_active' => true, 'max_books' => 3, 'loan_days' => 14,
            'max_renewals' => 1, 'max_reservations' => 3, 'validity_months' => 12])]);
    }

    public function store(Request $request)
    {
        MembershipType::create($this->validated($request));

        return redirect()->route('config.membership-types.index')->with('success', 'Membership type created.');
    }

    public function edit(MembershipType $type)
    {
        return view('config.membership-types.form', compact('type'));
    }

    public function update(Request $request, MembershipType $type)
    {
        $type->update($this->validated($request, $type));

        return redirect()->route('config.membership-types.index')->with('success', 'Membership type updated. New rules apply to future transactions.');
    }

    protected function validated(Request $request, ?MembershipType $type = null): array
    {
        $d = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('membership_types', 'code')->ignore($type?->id)],
            'name' => ['required', 'string', 'max:100', Rule::unique('membership_types', 'name')->ignore($type?->id)],
            'max_books' => 'required|integer|min:1|max:100',
            'loan_days' => 'required|integer|min:1|max:365',
            'max_renewals' => 'required|integer|min:0|max:20',
            'max_reservations' => 'required|integer|min:0|max:50',
            'validity_months' => 'required|integer|min:1|max:120',
            'fine_per_day' => 'nullable|numeric|min:0',
            'grace_days' => 'nullable|integer|min:0|max:60',
            'membership_fee' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
        ]);
        $d['membership_fee'] ??= 0;

        return $d;
    }
}
