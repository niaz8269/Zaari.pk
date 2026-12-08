<?php

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function __construct(protected CartService $carts) {}

    public function showLogin() { return view('auth.login'); }
    public function showRegister() { return view('auth.register'); }
    public function showForgot() { return view('auth.forgot'); }
    public function showReset(Request $request, string $token) { return view('auth.reset', ['token' => $token, 'email' => $request->query('email')]); }

    public function login(Request $request)
    {
        $cred = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (Auth::attempt(array_merge($cred, ['is_active' => true]), $request->boolean('remember'))) {
            $request->session()->regenerate();
            $user = Auth::user();
            $this->carts->mergeOnLogin($user->id);

            return redirect()->intended($user->isStaff() && $request->input('to') === 'admin' ? route('admin.dashboard') : route('account.dashboard'));
        }

        return back()->withErrors(['email' => 'These credentials do not match our records, or the account is disabled.'])->onlyInput('email');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'email' => 'required|email:rfc|max:190|unique:users,email',
            'phone' => ['nullable', new \App\Rules\PakistaniMobile],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
            'marketing_consent' => 'nullable|boolean',
        ], ['phone.regex' => 'Enter a valid Pakistani mobile number, e.g. 0300 1234567.']);
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => ! empty($data['phone']) ? CheckoutController::normalizePhone($data['phone']) : null,
            'password' => $data['password'],
            'marketing_consent' => $request->boolean('marketing_consent'),
        ]);
        if ($user->marketing_consent) {
            \App\Models\NewsletterSubscriber::firstOrCreate(['email' => $user->email], ['source' => 'register', 'token' => Str::random(32)]);
        }
        try { app(\App\Services\LeadConversionService::class)->forUser($user); } catch (\Throwable $e) { report($e); }   // links a matching lead to the new account
        Auth::login($user);
        $request->session()->regenerate();
        $this->carts->mergeOnLogin($user->id);

        return redirect()->route('account.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function sendReset(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink($request->only('email'));

        // Same response either way so accounts cannot be enumerated.
        return back()->with('status', 'If that email is registered, a password reset link is on its way.');
    }

    public function reset(Request $request)
    {
        $request->validate(['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'confirmed', PasswordRule::min(8)]]);
        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Your password has been reset. Please sign in.')
            : back()->withErrors(['email' => 'This reset link is invalid or has expired.']);
    }
}
