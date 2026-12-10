<?php

namespace App\Http\Controllers;

use App\Actions\MakeUsername;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect(): RedirectResponse
    {
        abort_unless(config('services.google.client_id'), 404);

        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        abort_unless(config('services.google.client_id'), 404);

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable) { // invalid state, denied consent, Google down
            return $this->refuse('Google sign-in did not work. Please try again.');
        }

        $email = strtolower((string) $google->getEmail());
        if ($email === '' || ($google->user['email_verified'] ?? false) !== true) {
            return $this->refuse('Google did not confirm that email address.');
        }

        // A Google account that is already linked wins; email only matters for the first link.
        $user = User::where('google_id', $google->getId())->first();
        if (! $user) {
            $user = User::where('email', $email)->first();
            if ($user && $user->google_id) {
                return $this->refuse('That email is linked to a different Google account.');
            }
            if ($user && ! $user->email_verified_at) {
                return $this->refuse('Sign in with your password and verify your email first.');
            }
        }
        if ($user?->blocked_at) {
            return $this->refuse('This account has been blocked.');
        }

        if (! $user) {
            $user = new User([
                'name' => $google->getName() ?: Str::before($email, '@'),
                'username' => MakeUsername::fromEmail($email),
                'email' => $email,
                'password' => Str::random(40),
                'timezone' => 'UTC',
            ]);
            $user->forceFill(['email_verified_at' => now()]);
        }
        // Not fillable on purpose.
        $user->forceFill(['google_id' => $google->getId()])->save();

        Auth::login($user, true);
        request()->session()->regenerate();

        return redirect()->intended(route('filament.member.pages.dashboard'));
    }

    private function refuse(string $message): RedirectResponse
    {
        Notification::make()->title($message)->danger()->send();

        return redirect()->route('filament.member.auth.login');
    }
}
