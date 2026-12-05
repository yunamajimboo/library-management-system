<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['login' => 'required|string', 'password' => 'required|string']);
        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        if (! Auth::attempt([$field => $data['login'], 'password' => $data['password'], 'is_active' => true], $request->boolean('remember'))) {
            return back()->withInput($request->only('login'))->with('error', 'Invalid credentials or inactive account.');
        }
        $request->session()->regenerate();
        $user = Auth::user();
        $user->timestamps = false;
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        AuditLog::record('login', $user, "{$user->username} signed in");

        $home = $user->can('dashboard.view') ? route('dashboard') : ($user->can('circulation.checkout') ? route('checkout') : route('reports.index'));

        return redirect()->intended($home);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    public function editPassword()
    {
        return view('auth.password');
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $request->user()->update(['password' => Hash::make($request->password)]);

        return redirect()->route('dashboard')->with('success', 'Password updated.');
    }
}
