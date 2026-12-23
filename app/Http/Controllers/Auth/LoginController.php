<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const ATTEMPTS_PER_ACCOUNT = 5;

    private const ATTEMPTS_PER_ADDRESS = 30;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $email = mb_strtolower($request->string('email'));
        $accountKey = 'login:'.sha1($email.'|'.$request->ip());
        $addressKey = 'login-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($accountKey, self::ATTEMPTS_PER_ACCOUNT)
            || RateLimiter::tooManyAttempts($addressKey, self::ATTEMPTS_PER_ADDRESS)) {
            $seconds = max(RateLimiter::availableIn($accountKey), RateLimiter::availableIn($addressKey));

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Try again in {$seconds} seconds.",
            ]);
        }

        $credentials = ['email' => $email, 'password' => $request->input('password'), 'is_active' => true];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($accountKey);
            RateLimiter::hit($addressKey);

            throw ValidationException::withMessages([
                'email' => 'The email or password is wrong, or the account is not active.',
            ]);
        }

        RateLimiter::clear($accountKey);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
