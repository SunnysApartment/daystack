<?php

use App\Http\Controllers\FriendsController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JoinCircleController;
use App\Http\Controllers\LetterController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StoryController;
use App\Http\Controllers\WriteController;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', HomeController::class)->name('home');
Route::get('/u/{username}', ProfileController::class)->name('profile');
Route::get('/u/{username}/{slug}', PostController::class)->name('post.show');
Route::get('/media/{attachment}', MediaController::class)->where('attachment', '[0-9]{1,18}')->name('media');
Route::get('/avatars/{user}', function (User $user) {
    abort_unless($user->avatar_path && Storage::exists($user->avatar_path), 404);

    return Storage::response($user->avatar_path, null, ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
})->where('user', '[0-9]{1,18}')->name('avatar');
// Vercel's daily cron calls this with "Authorization: Bearer CRON_SECRET"; without a secret it does not exist.
Route::get('/cron/daily', function (Request $request) {
    $secret = (string) config('daystack.cron_secret');
    abort_unless($secret !== '' && hash_equals('Bearer '.$secret, (string) $request->header('Authorization')), 404);
    Artisan::call('daystack:deliver'); // first: people are waiting for it
    Artisan::call('daystack:prune-attachments');

    return response()->noContent();
})->withoutMiddleware('web')->name('cron.daily'); // no session: it lives in a table that may not exist yet
// Run after a deploy that adds tables: curl -H "Authorization: Bearer $CRON_SECRET" https://SITE/cron/migrate
Route::get('/cron/migrate', function (Request $request) {
    $secret = (string) config('daystack.cron_secret');
    abort_unless($secret !== '' && hash_equals('Bearer '.$secret, (string) $request->header('Authorization')), 404);
    try {
        Artisan::call('migrate', ['--force' => true]);
    } catch (Throwable $e) { // the caller holds the secret; show why, since online logs cut long traces short
        return response($e::class.': '.$e->getMessage(), 500, ['Content-Type' => 'text/plain']);
    }

    return response(Artisan::output(), 200, ['Content-Type' => 'text/plain']);
})->withoutMiddleware('web')->name('cron.migrate');

Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /dashboard\nDisallow: /admin\nDisallow: /write\nDisallow: /tasks\nDisallow: /friends\nDisallow: /shared\nDisallow: /letters\nDisallow: /stories\nDisallow: /ask\n", 200, ['Content-Type' => 'text/plain']))->name('robots');

// The link itself is the permission to look; joining needs an account.
Route::get('/shared/join/{token}', [JoinCircleController::class, 'show'])->middleware('throttle:30,1')->name('shared.join');

Route::get('/letter/{letter}', [LetterController::class, 'open'])->where('letter', '[0-9]{1,18}')->middleware(['signed:relative', 'throttle:30,1'])->name('letter.open');

// Family answers come from people with no account: the signed link is the permission. No CSRF check, because a page
// left open all afternoon must still save, and nobody can forge the link.
Route::middleware(['signed:relative', 'throttle:30,1'])->withoutMiddleware(PreventRequestForgery::class)->group(function () {
    Route::get('/story/{story}', [StoryController::class, 'show'])->where('story', '[0-9]{1,18}')->name('story.answer');
    Route::post('/story/{story}', [StoryController::class, 'store'])->where('story', '[0-9]{1,18}');
    Route::get('/story-stop/{storybook}', [StoryController::class, 'stop'])->where('storybook', '[0-9]{1,18}')->name('story.stop');
    Route::post('/story-stop/{storybook}', [StoryController::class, 'stopped'])->where('storybook', '[0-9]{1,18}');
});

Route::middleware('auth')->group(function () {
    Route::view('/shared', 'shared.index')->name('shared');
    Route::post('/shared/join/{token}', [JoinCircleController::class, 'store']);
    Route::get('/shared/{circle}/{day?}', fn (int $circle, ?string $day = null) => view('shared.show', compact('circle', 'day')))
        ->where('circle', '[0-9]{1,18}')->name('shared.show');
    Route::get('/friends', FriendsController::class)->name('friends');
    Route::view('/letters', 'letters.index')->name('letters');
    Route::get('/letters/{letter}', [LetterController::class, 'show'])->where('letter', '[0-9]{1,18}')->name('letters.show');
    Route::view('/stories', 'stories.index')->name('stories');
    Route::get('/stories/{book}', fn (int $book) => view('stories.show', compact('book')))->where('book', '[0-9]{1,18}')->name('stories.show');
    Route::get('/stories/{storybook}/print', [StoryController::class, 'print'])->where('storybook', '[0-9]{1,18}')->name('stories.print');
    Route::view('/ask', 'ask')->name('ask');
    Route::view('/tasks', 'tasks')->name('tasks');
    Route::get('/write', [WriteController::class, 'create'])->name('write');
    Route::get('/write/{post}', [WriteController::class, 'edit'])->where('post', '[0-9]{1,18}')->name('write.edit');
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
