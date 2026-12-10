<?php

use App\Actions\MakeUsername;
use App\Enums\Visibility;
use App\Filament\Member\Pages\Auth\EditProfile;
use App\Filament\Member\Pages\Auth\Login;
use App\Filament\Member\Pages\Auth\Register;
use App\Filament\Member\Pages\Auth\RequestPasswordReset;
use App\Livewire\CommentThread;
use App\Livewire\FriendButton;
use App\Models\Post;
use App\Models\User;
use App\Notifications\NewFriend;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Auth\Notifications\VerifyEmail;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialUser;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('member');
    Notification::fake();
});

function registrationData(array $over = []): array
{
    return $over + [
        'name' => 'Ada L', 'username' => 'ada', 'email' => 'ada@daystack.test',
        'password' => 'Long-enough-1', 'passwordConfirmation' => 'Long-enough-1', 'timezone' => 'Africa/Cairo',
    ];
}

it('registers with a username and lands on the dashboard', function () {
    Livewire::test(Register::class)->fillForm(registrationData(['username' => 'Ada_9']))
        ->call('register')->assertHasNoFormErrors()->assertRedirect();

    $user = User::where('email', 'ada@daystack.test')->first();
    expect($user->username)->toBe('ada_9')->and($user->name)->toBe('Ada L')->and($user->timezone)->toBe('Africa/Cairo')
        ->and($user->is_admin)->toBeFalse();
    expect(auth()->id())->toBe($user->id);
    $this->get('/dashboard')->assertOk();
});

it('falls back to UTC for a timezone the browser made up', function () {
    Livewire::test(Register::class)->fillForm(registrationData(['timezone' => 'Mars/Olympus']))->call('register')->assertHasNoFormErrors();
    expect(User::first()->timezone)->toBe('UTC');
});

it('rejects a username that only differs by case from an existing one', function () {
    User::factory()->create(['username' => 'ada']);
    Livewire::test(Register::class)->fillForm(registrationData(['name' => 'X', 'username' => 'Ada', 'email' => 'x@daystack.test']))
        ->call('register')->assertHasFormErrors(['username']);
    expect(User::count())->toBe(1);
});

it('rejects malformed usernames at registration', function (string $name) {
    Livewire::test(Register::class)->fillForm(registrationData(['username' => $name]))->call('register')->assertHasFormErrors(['username']);
})->with(['ab', 'has space', 'dots.not.ok', str_repeat('a', 31)]);

it('makes unique usernames from Google emails', function () {
    User::factory()->create(['username' => 'ada']);
    expect(MakeUsername::fromEmail('Ada@x.test'))->toBe('ada_2');
    User::factory()->create(['username' => 'ada_2']);
    expect(MakeUsername::fromEmail('ada@y.test'))->toBe('ada_3')
        ->and(MakeUsername::fromEmail('a.b+c@y.test'))->toBe('a_b_c')
        ->and(MakeUsername::fromEmail('x@y.test'))->toBe('x__')
        ->and(strlen(MakeUsername::fromEmail(str_repeat('z', 50).'@y.test')))->toBe(30);
});

function googleReturns(string $email, array $raw = [], ?string $id = null, string $name = 'G Person'): void
{
    config(['services.google.client_id' => 'test-id']);
    $u = (new SocialUser)->map(['id' => $id ?? 'g-'.$email, 'name' => $name, 'email' => $email]);
    $u->user = ['email' => $email, 'email_verified' => true, ...$raw];
    Socialite::shouldReceive('driver->user')->once()->andReturn($u);
}

function googleCallback()
{
    return test()->get(route('auth.google.callback'))->assertRedirect();
}

it('signs in with Google: a verified account links, a new email creates a verified member', function () {
    $existing = User::factory()->create(['email' => 'old@daystack.test']);
    googleReturns('old@daystack.test');
    googleCallback();
    expect(auth()->id())->toBe($existing->id)->and($existing->fresh()->google_id)->toBe('g-old@daystack.test');
    auth()->logout();

    googleReturns('new@daystack.test', name: 'New Person');
    googleCallback();
    $new = User::where('email', 'new@daystack.test')->first();
    expect(auth()->id())->toBe($new->id)->and($new->username)->toBe('new')->and($new->name)->toBe('New Person')
        ->and($new->email_verified_at)->not->toBeNull()->and($new->is_admin)->toBeFalse()->and($new->timezone)->toBe('UTC');
    auth()->logout();

    // A returning linked account is found by google_id, even if its email changed on the Google side.
    googleReturns('renamed@daystack.test', id: 'g-old@daystack.test');
    googleCallback();
    expect(auth()->id())->toBe($existing->id);
});

it('refuses Google sign-in that could take over an account', function (string $case) {
    $victim = User::factory()->create(['email' => 'victim@daystack.test']);
    $unverified = User::factory()->unverified()->create(['email' => 'pending@daystack.test']);
    $linked = User::factory()->create(['email' => 'linked@daystack.test']);
    $linked->forceFill(['google_id' => 'g-owner'])->save();
    $blocked = User::factory()->create(['email' => 'bad@daystack.test']);
    $blocked->forceFill(['blocked_at' => now()])->save();

    match ($case) {
        'google says unverified' => googleReturns('victim@daystack.test', ['email_verified' => false]),
        'flag missing' => googleReturns('victim@daystack.test', ['email_verified' => null]),
        'unverified local account' => googleReturns('pending@daystack.test'),
        'other google id' => googleReturns('linked@daystack.test', id: 'g-attacker'),
        'blocked' => googleReturns('bad@daystack.test'),
    };
    $before = User::count();

    $this->get(route('auth.google.callback'))->assertRedirect(route('filament.member.auth.login'));
    expect(auth()->check())->toBeFalse()->and(User::count())->toBe($before)
        ->and($victim->fresh()->google_id)->toBeNull()->and($unverified->fresh()->google_id)->toBeNull()
        ->and($unverified->fresh()->email_verified_at)->toBeNull();
})->with(['google says unverified', 'flag missing', 'unverified local account', 'other google id', 'blocked']);

it('sends a Google sign-in with an invalid state back to the login page, not a 500', function () {
    config(['services.google.client_id' => 'test-id']);
    Socialite::shouldReceive('driver->user')->once()->andThrow(new InvalidStateException);
    $this->get(route('auth.google.callback'))->assertRedirect(route('filament.member.auth.login'));
    expect(auth()->check())->toBeFalse();
});

it('shows the Google button only when Google is configured', function () {
    config(['services.google.client_id' => null]);
    $this->get('/dashboard/login')->assertOk()->assertDontSee('Continue with Google');
    config(['services.google.client_id' => 'test-id']);
    $this->get('/dashboard/login')->assertOk()->assertSee('Continue with Google');
    $this->get('/dashboard/register')->assertOk()->assertSee('Continue with Google')->assertSee('data.timezone', false);
});

it('blocks writing for unverified members only when the setting is on', function (bool $required, bool $allowed) {
    config(['daystack.require_verified_email' => $required]);
    $post = Post::factory()->create();
    $member = User::factory()->unverified()->create();

    $test = Livewire::actingAs($member)->test(CommentThread::class, ['postId' => $post->id])->set('body', 'hello there');
    $allowed ? $test->call('submit')->assertOk() : $test->call('submit')->assertForbidden();
    expect($post->comments()->count())->toBe($allowed ? 1 : 0);
})->with([[false, true], [true, false]]);

it('blocks adding friends for unverified members only when the setting is on', function (bool $required, bool $allowed) {
    config(['daystack.require_verified_email' => $required]);
    $target = User::factory()->create();
    $member = User::factory()->unverified()->create();

    Livewire::actingAs($member)->test(FriendButton::class, ['userId' => $target->id])->call('toggle')
        ->assertDispatched('sound', name: $allowed ? 'like' : 'error');
    expect($member->friends()->count())->toBe($allowed ? 1 : 0);
    $allowed ? Notification::assertSentTo($target, NewFriend::class) : Notification::assertNothingSent();
})->with([[false, true], [true, false]]);

it('signs in and asks for a password reset whatever the case of the email', function () {
    $user = User::factory()->create(['email' => 'ada@daystack.test']);

    Livewire::test(Login::class)->fillForm(['email' => 'Ada@Daystack.Test', 'password' => 'password'])
        ->call('authenticate')->assertHasNoFormErrors();
    expect(auth()->id())->toBe($user->id);

    auth()->logout();
    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => 'ADA@daystack.test'])->call('request')->assertHasNoFormErrors();
    Notification::assertSentTo($user, ResetPassword::class);
});

it('saves profile settings and caps links at five', function () {
    Storage::fake();
    $user = User::factory()->create(['username' => 'grace']);
    User::factory()->create(['username' => 'taken']);
    $links = fn (int $n) => collect(range(1, $n))->map(fn ($i) => ['label' => "L$i", 'url' => "https://example.com/$i"])->all();

    $page = Livewire::actingAs($user)->test(EditProfile::class);
    $page->fillForm([
        'name' => 'Grace H', 'username' => 'Grace_H', 'bio' => 'Compilers.', 'links' => $links(5),
        'default_visibility' => 'friends', 'timezone' => 'Europe/Paris',
        'avatar_path' => UploadedFile::fake()->image('me.png', 100, 100),
    ])->call('save')->assertHasNoFormErrors();

    $user->refresh();
    expect($user->name)->toBe('Grace H')->and($user->username)->toBe('grace_h')->and($user->bio)->toBe('Compilers.')
        ->and($user->links)->toHaveCount(5)
        ->and($user->default_visibility)->toBe(Visibility::Friends)->and($user->timezone)->toBe('Europe/Paris')
        ->and($user->avatar_path)->toStartWith("avatars/{$user->id}/");
    Storage::assertExists($user->avatar_path);
    $this->get($user->avatarUrl())->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public');

    $page->fillForm(['links' => $links(6)])->call('save')->assertHasFormErrors(['links']);
    $page->fillForm(['links' => $links(2), 'username' => 'TAKEN'])->call('save')->assertHasFormErrors(['username']);
    $page->fillForm(['username' => 'grace_h', 'timezone' => 'Nowhere/Land'])->call('save')->assertHasFormErrors(['timezone']);
    $page->fillForm(['timezone' => 'Europe/Paris', 'avatar_path' => UploadedFile::fake()->create('x.svg', 10, 'image/svg+xml')])
        ->call('save')->assertHasFormErrors(['avatar_path']);
    $page->fillForm(['avatar_path' => UploadedFile::fake()->image('big.png')->size(6000)])->call('save')->assertHasFormErrors(['avatar_path']);
    expect($user->fresh()->links)->toHaveCount(5);
});

it('cannot set admin or blocked flags from the profile form', function () {
    $user = User::factory()->create();
    Livewire::actingAs($user)->test(EditProfile::class)
        ->fillForm(['name' => 'Same'])->set('data.is_admin', true)->set('data.blocked_at', now())->call('save');
    expect($user->fresh()->is_admin)->toBeFalse()->and($user->fresh()->blocked_at)->toBeNull();
});

it('refuses a blocked account at sign-in', function () {
    $user = User::factory()->create(['email' => 'bad@daystack.test']);
    $user->forceFill(['blocked_at' => now()])->save();

    Livewire::test(Login::class)->fillForm(['email' => 'bad@daystack.test', 'password' => 'password'])
        ->call('authenticate')->assertHasFormErrors(['email']);
    expect(auth()->check())->toBeFalse();
    $this->actingAs($user)->get('/dashboard')->assertForbidden();
});

it('signs in an ordinary member and returns to the page they came from', function () {
    User::factory()->create(['email' => 'ok@daystack.test']);
    $this->withHeader('referer', url('/friends'))->get(route('sign-in'))->assertRedirect(route('filament.member.auth.login'));
    expect(session('url.intended'))->toBe(url('/friends'));
    Livewire::test(Login::class)->fillForm(['email' => 'ok@daystack.test', 'password' => 'password'])->call('authenticate')->assertRedirect(url('/friends'));
});

it('serves the themed dashboard pages and the notifications bell', function () {
    $user = User::factory()->create();
    $this->get('/dashboard/login')->assertOk()->assertSee('assets/sounds-', false);
    $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('data-sound-toggle', false);
    $this->actingAs($user)->get('/dashboard/profile')->assertOk();
});

it('sends exactly one working verification mail on registration', function () {
    // Real notifications and a real (array) mailer: Notification::fake() would hide a broken verification route.
    Notification::swap(new ChannelManager(app()));
    config(['mail.default' => 'array']);
    $sent = [];
    Event::listen(MessageSent::class, function ($e) use (&$sent) {
        $sent[] = $e->message->getHtmlBody().$e->message->getTextBody();
    });

    Livewire::test(Register::class)->fillForm(registrationData())->call('register')->assertHasNoFormErrors();

    expect($sent)->toHaveCount(1)->and($sent[0])->toContain('/dashboard/email-verification/verify/');
});

it('only remembers a same-host page for the sign-in return', function (string $referer, bool $kept) {
    $host = parse_url(url('/'), PHP_URL_HOST);
    $this->withHeader('referer', str_replace('{host}', $host, $referer))->get(route('sign-in'))->assertRedirect(route('filament.member.auth.login'));
    expect(session()->has('url.intended'))->toBe($kept);
})->with([
    ['http://{host}/friends', true],
    ['https://{host}.evil.test/', false],
    ['https://evil.test/{host}', false],
    ['javascript://{host}/%0aalert(1)', false],
    ['http://{host}/dashboard/profile', false],
]);

it('normalises email case and sends the verification mail via Filament', function () {
    $user = User::factory()->unverified()->create(['email' => 'Mixed@Daystack.Test']);
    expect($user->email)->toBe('mixed@daystack.test');
    $user->sendEmailVerificationNotification();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('keeps the primary colour the blog slate blue and drops the stock Filament widgets', function () {
    expect(Filament::getPanel('member')->getColors()['primary'])->toHaveKey(500);
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk()->assertDontSee('Documentation')->assertDontSee('--primary-500:oklch(0.7', false);
});

describe('the sign-up spam check', function () {
    beforeEach(fn () => config(['services.turnstile.site_key' => 'site', 'services.turnstile.secret_key' => 'secret']));

    it('lets a person through when Cloudflare says yes, and shows the widget', function () {
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
        $this->get('/dashboard/register')->assertOk()->assertSee('turnstile', false);
        Livewire::test(Register::class)->fillForm(registrationData(['captcha' => 'token']))
            ->call('register')->assertHasNoFormErrors()->assertDispatched('turnstile-reset');
        expect(User::where('username', 'ada')->exists())->toBeTrue();
        Http::assertSent(fn ($r) => $r['secret'] === 'secret' && $r['response'] === 'token');
    });

    it('refuses when Cloudflare says no, cannot be reached, or no token came', function (?string $token, $reply) {
        Http::fake(['challenges.cloudflare.com/*' => $reply]);
        Livewire::test(Register::class)->fillForm(registrationData(['captcha' => $token]))
            ->call('register')->assertHasFormErrors(['captcha'])->assertDispatched('turnstile-reset');
        expect(User::count())->toBe(0);
    })->with([
        'refused' => ['token', fn () => Http::response(['success' => false])],
        'unreachable' => ['token', fn () => Http::response('down', 503)],
        'no token' => [null, fn () => Http::response(['success' => true])],
    ]);
});

it('sends real email once a mailbox password is set, and only logs it before', function (?string $password, string $mailer) {
    $set = function (string $key, ?string $value) {
        foreach ([&$_ENV, &$_SERVER] as &$bag) {
            if ($value === null) {
                unset($bag[$key]);
            } else {
                $bag[$key] = $value;
            }
        }
        $value === null ? putenv($key) : putenv("$key=$value");
    };
    $before = [$_ENV['MAIL_MAILER'] ?? null, $_ENV['MAIL_PASSWORD'] ?? null];
    $set('MAIL_MAILER', 'log');
    $set('MAIL_PASSWORD', $password);
    expect((require config_path('mail.php'))['default'])->toBe($mailer);
    $set('MAIL_MAILER', $before[0]);
    $set('MAIL_PASSWORD', $before[1]);
})->with([['secret', 'smtp'], [null, 'log']]);
