<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function index()
    {
        return view('config.roles.index', ['roles' => Role::withCount('users')->orderBy('id')->get(), 'catalog' => Permissions::catalog()]);
    }

    public function create()
    {
        return view('config.roles.form', ['role' => new Role(['is_active' => true, 'permissions' => []]), 'catalog' => Permissions::catalog()]);
    }

    public function store(Request $request)
    {
        Role::create($this->validated($request));

        return redirect()->route('config.roles.index')->with('success', 'Role created.');
    }

    public function edit(Role $role)
    {
        return view('config.roles.form', ['role' => $role, 'catalog' => Permissions::catalog()]);
    }

    public function update(Request $request, Role $role)
    {
        $data = $this->validated($request, $role);
        if ($role->code === 'admin') {
            $data['permissions'] = ['*'];
            $data['is_active'] = true;
            $data['code'] = 'admin';
        }
        $role->update($data);

        return redirect()->route('config.roles.index')->with('success', 'Role updated.');
    }

    protected function validated(Request $request, ?Role $role = null): array
    {
        $d = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:50', Rule::unique('roles')->ignore($role?->id)],
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'permissions' => 'array',
            'permissions.*' => [Rule::in(Permissions::all())],
            'is_active' => 'boolean',
        ]);
        $d['permissions'] = array_values($d['permissions'] ?? []);

        return $d;
    }
}
