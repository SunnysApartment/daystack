<?php

use App\Http\Controllers\FriendsController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WriteController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/u/{username}', ProfileController::class)->name('profile');
Route::get('/u/{username}/{slug}', PostController::class)->name('post.show');
Route::get('/media/{attachment}', MediaController::class)->whereNumber('attachment')->name('media');

Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /dashboard\nDisallow: /admin\nDisallow: /write\nDisallow: /tasks\nDisallow: /friends\n", 200, ['Content-Type' => 'text/plain']))->name('robots');

Route::middleware('auth')->group(function () {
    Route::get('/friends', FriendsController::class)->name('friends');
    Route::view('/tasks', 'tasks')->name('tasks');
    Route::get('/write', [WriteController::class, 'create'])->name('write');
    Route::get('/write/{post}', [WriteController::class, 'edit'])->whereNumber('post')->name('write.edit');
});

Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

// Blog "Sign in" links come here so the visitor returns to the page they left.
Route::get('/sign-in', function () {
    $back = url()->previous(route('home'));
    $parts = parse_url($back);
    // Same host only (a prefix check would let https://app.evil.tld through), and never the dashboard or this route.
    if (in_array($parts['scheme'] ?? '', ['http', 'https'], true) && ($parts['host'] ?? null) === request()->getHost()
        && ! str_starts_with($parts['path'] ?? '/', '/dashboard') && ($parts['path'] ?? '/') !== '/sign-in') {
        session()->put('url.intended', $back);
    }

    return redirect()->route('filament.member.auth.login');
})->name('sign-in');
