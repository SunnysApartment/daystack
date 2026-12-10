<?php

// A sealed letter is closed to everyone until its day, then opens for its writer and for whoever holds its link.

use App\Livewire\LetterBox;
use App\Models\Letter;
use App\Models\User;
use App\Notifications\LetterArrived;
use App\Notifications\LetterOpened;
use App\Support\Outbox;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-10 15:00:00');
    $this->ada = User::factory()->create(['name' => 'Ada', 'timezone' => 'UTC']);
});

function ltLetter(User $by, array $attrs = []): Letter
{
    $letter = (new Letter)->forceFill($attrs + ['author_id' => $by->id, 'title' => 'Envelope', 'body_md' => 'the secret words', 'opens_on' => '2026-12-12']);
    $letter->save();

    return $letter;
}

/** The path and query of the private link, as the visitor's browser would send it. */
function ltPath(string $link): string
{
    return str_replace(rtrim(config('app.url'), '/'), '', $link);
}

test('a letter is sealed for its writer too, until its day', function () {
    Livewire::actingAs($this->ada)->test(LetterBox::class)
        ->set(['title' => 'Read me later', 'body_md' => 'the secret words', 'opens_on' => '2026-12-12'])
        ->call('seal')->assertHasNoErrors()
        ->assertSee('Sealed until December 12, 2026')->assertSee('Read me later')->assertDontSee('secret words');
    $letter = Letter::firstOrFail();

    $sealed = $this->actingAs($this->ada)->get("/letters/{$letter->id}")->assertNotFound();
    expect($sealed->getContent())->toBe($this->get('/letters/999')->assertNotFound()->getContent());
    $this->get(ltPath(Outbox::link('letter.open', $letter)))->assertNotFound(); // even with a good link

    $this->travelTo('2026-12-12 00:01:00');
    $this->get("/letters/{$letter->id}")->assertOk()->assertSee('the secret words');
    $admin = tap(User::factory()->create())->forceFill(['is_admin' => true]);
    $admin->save();
    foreach ([User::factory()->create(), $admin] as $who) {
        $this->actingAs($who)->get("/letters/{$letter->id}")->assertNotFound();
    }
});

test('a member can email only so many strangers a day', function () {
    $box = Livewire::actingAs($this->ada)->test(LetterBox::class);
    foreach (range(1, Outbox::PER_DAY + 1) as $i) {
        $box->set(['to' => 'other', 'recipient_name' => 'Mona', 'recipient_email' => "mona{$i}@example.test", 'title' => 'x', 'body_md' => 'y', 'opens_on' => '2027-01-01'])->call('seal');
    }
    $box->assertHasErrors('recipient_email');
    expect(Letter::count())->toBe(Outbox::PER_DAY);
});

test('the day is the one in the writer\'s time zone', function () {
    $tokyo = User::factory()->create(['timezone' => 'Asia/Tokyo']);
    $this->travelTo('2026-12-11 15:30:00'); // already the 12th in Tokyo
    expect(ltLetter($tokyo)->isOpen())->toBeTrue()->and(ltLetter($this->ada)->isOpen())->toBeFalse();
});

test('only the signed link opens a letter without an account', function () {
    $letter = ltLetter($this->ada, ['recipient_name' => 'Mona', 'recipient_email' => 'mona@example.test', 'opens_on' => '2026-12-10']);
    $other = ltLetter($this->ada, ['opens_on' => '2026-12-01']);
    $path = ltPath(Outbox::link('letter.open', $letter));

    $this->get($path)->assertOk()->assertSee('the secret words')->assertSee('noindex');
    expect($this->get($path)->headers->get('Cache-Control'))->toContain('no-store');
    $this->get("/letter/{$letter->id}")->assertForbidden();
    $this->get(str_replace("/letter/{$letter->id}?", "/letter/{$other->id}?", $path))->assertForbidden();

    $this->ada->forceFill(['blocked_at' => now()])->save();
    $this->get($path)->assertNotFound();
});

test('letters need a future day, and someone else needs a name and an email', function () {
    $box = Livewire::actingAs($this->ada)->test(LetterBox::class)->set(['title' => 'x', 'body_md' => 'y']);
    $box->set('opens_on', '2026-12-10')->call('seal')->assertHasErrors('opens_on');
    $box->set('opens_on', '2100-01-01')->call('seal')->assertHasErrors('opens_on');
    $box->set('opens_on', '2027-01-01')->set('to', 'other')->call('seal')->assertHasErrors(['recipient_name', 'recipient_email']);
    expect(Letter::count())->toBe(0);
});

test('the nightly job sends word once, on the day', function () {
    Notification::fake();
    $letter = ltLetter($this->ada, ['recipient_name' => 'Mona', 'recipient_email' => 'mona@example.test']);
    $this->artisan('daystack:deliver')->assertSuccessful();
    Notification::assertNothingSent();

    $this->travelTo('2026-12-12 03:00:00');
    $this->artisan('daystack:deliver');
    $this->artisan('daystack:deliver');
    Notification::assertSentOnDemandTimes(LetterArrived::class, 1);
    Notification::assertSentOnDemand(LetterArrived::class, function (LetterArrived $n, $channels, $to) {
        $mail = (string) $n->toMail($to)->render();

        return $to->routes['mail'] === 'mona@example.test' && str_contains($mail, '/letter/') && ! str_contains($mail, 'secret words') && ! str_contains($mail, 'Envelope');
    });
    Notification::assertSentToTimes($this->ada, LetterOpened::class, 1);
    expect($letter->fresh()->delivered_at)->not->toBeNull();
});

test('without a mailbox a letter to someone waits, and goes out once there is one', function () {
    config(['mail.default' => 'log']);
    $letter = ltLetter($this->ada, ['recipient_name' => 'Mona', 'recipient_email' => 'mona@example.test', 'opens_on' => '2026-12-10']);
    $mine = ltLetter($this->ada, ['opens_on' => '2026-12-10']);
    $this->artisan('daystack:deliver');
    $this->artisan('daystack:deliver');
    expect($letter->fresh()->delivered_at)->toBeNull()->and($mine->fresh()->delivered_at)->not->toBeNull()
        ->and($this->ada->notifications()->count())->toBe(2); // told once about each, however often the job runs
    $this->actingAs($this->ada)->get("/letters/{$letter->id}")->assertOk()->assertSee('/letter/'.$letter->id.'?signature=', false);

    config(['mail.default' => 'array']);
    $this->artisan('daystack:deliver');
    expect($letter->fresh()->delivered_at)->not->toBeNull();
});

test('only the writer can throw a letter away', function () {
    $letter = ltLetter($this->ada);
    Livewire::actingAs(User::factory()->create())->test(LetterBox::class)->assertDontSee('Envelope')->call('delete', $letter->id)->assertNotFound();
    expect(Letter::count())->toBe(1);
    Livewire::actingAs($this->ada)->test(LetterBox::class)->call('delete', $letter->id);
    expect(Letter::count())->toBe(0);
});
