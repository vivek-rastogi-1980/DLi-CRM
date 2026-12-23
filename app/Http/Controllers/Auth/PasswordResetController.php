<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        // Sent after the page is returned, with the same answer every time. Neither the wording
        // nor the waiting time shows whether an email has an account.
        $email = mb_strtolower($request->string('email'));
        defer(fn () => Password::sendResetLink(['email' => $email, 'is_active' => true]));

        return back()->with('success', 'If that email belongs to an active account, a reset link is on its way.');
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $credentials = [
            ...$request->only('password', 'password_confirmation', 'token'),
            'email' => mb_strtolower($request->string('email')),
            'is_active' => true,
        ];

        $status = Password::reset($credentials, function (User $user, string $password) {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'This reset link is not valid or has expired. Please ask for a new one.',
            ]);
        }

        return redirect()->route('login')->with('success', 'Your password has been changed. You can log in now.');
    }
}
