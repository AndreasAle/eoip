<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        try {
            $request->authenticate();
        } catch (\Illuminate\Validation\ValidationException $e) {
            \App\Support\Audit::log('auth', 'login.failed', 'Login gagal untuk '.$request->input('email'), null, null, null);
            throw $e;
        }
        $user = $request->user();
        if (! $user->is_active) {
            Auth::guard('web')->logout();
            \App\Support\Audit::log('auth', 'login.blocked', 'Login ditolak: akun nonaktif '.$user->email, $user, null, $user->id);
            throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'Akun Anda dinonaktifkan. Hubungi IT Administrator.']);
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        \App\Support\Audit::log('auth', 'login', 'Login sebagai '.$user->roleLabel(), $user, null, $user->id);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()) {
            \App\Support\Audit::log('auth', 'logout', 'Logout', $request->user());
        }
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
