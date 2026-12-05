<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index()
    {
        return view('config.users.index', ['users' => User::with('role')->orderBy('name')->paginate(50)]);
    }

    public function create()
    {
        return view('config.users.form', ['user' => new User(['is_active' => true]), 'roles' => Role::where('is_active', true)->pluck('name', 'id')]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        User::create($data);

        return redirect()->route('config.users.index')->with('success', 'User created.');
    }

    public function edit(User $user)
    {
        return view('config.users.form', ['user' => $user, 'roles' => Role::where('is_active', true)->pluck('name', 'id')]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        if ($user->id === $this->userId() && (! $data['is_active'] || ! Role::find($data['role_id'])->allows('users.manage'))) {
            return back()->with('error', 'You cannot deactivate yourself or remove your own user-management access.');
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);

        return redirect()->route('config.users.index')->with('success', 'User updated.');
    }

    protected function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'username' => ['required', 'alpha_dash', 'max:50', Rule::unique('users')->ignore($user?->id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'role_id' => 'required|exists:roles,id',
            'is_active' => 'boolean',
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
        ]);
    }
}
