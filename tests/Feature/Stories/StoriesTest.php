<?php

// Family stories: a question a week, answered from a private link by someone with no account.

use App\Livewire\StorybookPage;
use App\Livewire\Storybooks;
use App\Models\Story;
use App\Models\Storybook;
use App\Models\User;
use App\Notifications\StoryQuestion;
use App\Notifications\StoryTold;
use App\Support\Outbox;
use App\Support\StoryQuestions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-10 15:00:00');
    Notification::fake();
    $this->ada = User::factory()->create(['name' => 'Ada', 'timezone' => 'UTC']);
});

function stBook(User $owner, string $email = 'dad@example.test'): Storybook
{
    Livewire::actingAs($owner)->test(Storybooks::class)
        ->set('teller_name', 'Dad')->set('teller_email', $email)->call('start')->assertHasNoErrors()->assertRedirect();
    auth()->forgetGuards();

    return Storybook::latest('id')->firstOrFail();
}

function stPath(string $link): string
{
    return str_replace(rtrim(config('app.url'), '/'), '', $link);
}

test('the first question goes out at once and is answered without an account', function () {
    $book = stBook($this->ada);
    $story = $book->stories()->sole();
    Notification::assertSentOnDemand(StoryQuestion::class, function ($n, $c, $to) use ($story) {
        $mail = (string) $n->toMail($to)->render();

        return $to->routes['mail'] === 'dad@example.test' && str_contains($mail, e($story->question)) && str_contains($mail, 'Stop these emails') && str_contains($mail, '/story-stop/');
    });

    $path = stPath($story->link());
    $this->get($path)->assertOk()->assertSee($story->question)->assertSee('noindex');
    $this->post($path, ['body_md' => ' '])->assertSessionHasErrors('body_md');
    $this->post($path, ['body_md' => "A blue door.\nAnd a fig tree."])->assertRedirect();
    $this->post($path, ['body_md' => 'A blue door, and a fig tree. <script>x</script>'])->assertRedirect();
    Notification::assertSentToTimes($this->ada, StoryTold::class, 1);

    $this->actingAs($this->ada)->get("/stories/{$book->id}")->assertOk()->assertSee('a fig tree')->assertDontSee('<script>x</script>', false);
    $this->get("/stories/{$book->id}/print")->assertOk()->assertSee('a fig tree');
});

test('a link opens its own question and nothing else', function () {
    $mine = stBook($this->ada)->stories()->sole();
    $other = stBook(User::factory()->create())->stories()->sole();
    $path = stPath($mine->link());

    $this->get($path)->assertOk();
    $this->get("/story/{$mine->id}")->assertForbidden();
    $this->post("/story/{$mine->id}", ['body_md' => 'x'])->assertForbidden();
    $this->get(str_replace("/story/{$mine->id}?", "/story/{$other->id}?", $path))->assertForbidden();
    expect($mine->fresh()->body_md)->toBeNull();

    $this->ada->forceFill(['blocked_at' => now()])->save();
    $this->get($path)->assertNotFound();
});

test('only the owner sees the book', function () {
    $book = stBook($this->ada);
    $this->actingAs($this->ada)->get("/stories/{$book->id}")->assertOk();
    $stranger = User::factory()->create();
    $admin = tap(User::factory()->create())->forceFill(['is_admin' => true]);
    $admin->save();
    foreach (["/stories/{$book->id}", "/stories/{$book->id}/print"] as $url) {
        $this->actingAs($stranger)->get($url)->assertNotFound();
        $this->actingAs($admin)->get($url)->assertNotFound();
    }
    Livewire::actingAs($stranger)->test(Storybooks::class)->assertDontSee("Dad's stories");
});

test('questions come weekly, after the first is answered, and stop when left waiting', function () {
    $book = stBook($this->ada);
    $asked = fn () => $book->stories()->whereNotNull('asked_at')->count();
    $after = function (int $days) {
        $this->travel($days)->days();
        $this->artisan('daystack:deliver');
    };

    $after(7);
    expect($asked())->toBe(1); // no answer yet: a stranger gets one email, not a stream

    $book->stories()->sole()->forceFill(['body_md' => 'x', 'answered_at' => now()])->save();
    $after(0);
    $after(0);
    expect($asked())->toBe(2); // once, not twice on the same day
    $after(6);
    expect($asked())->toBe(2);
    $after(1);
    expect($asked())->toBe(3);
    $after(7);
    $after(7);
    expect($asked())->toBe(4) // three left waiting is enough
        ->and($book->stories()->orderBy('id')->pluck('question')->all())->toBe(array_slice(StoryQuestions::LIST, 0, 4));
    Livewire::actingAs($this->ada)->test(StorybookPage::class, ['bookId' => $book->id])->call('askNow')->assertSee('questions waiting');
    expect($asked())->toBe(4);
});

test('the owner\'s own question is asked next, and pausing stops the weekly one', function () {
    $book = stBook($this->ada, '');
    Notification::assertSentOnDemandTimes(StoryQuestion::class, 0);
    $page = Livewire::actingAs($this->ada)->test(StorybookPage::class, ['bookId' => $book->id]);
    $page->assertSee('/story/', false)->set('question', 'What about the blue car?')->call('addQuestion')->call('askNow');
    expect(Story::latest('id')->value('question'))->toBe('What about the blue car?')->and(Story::whereNull('asked_at')->count())->toBe(0);

    $book->stories()->update(['answered_at' => now()]);
    $page->call('togglePause');
    $this->travel(8)->days();
    $this->artisan('daystack:deliver');
    expect($book->stories()->count())->toBe(2);
    $page->call('togglePause');
    $this->artisan('daystack:deliver');
    expect($book->stories()->count())->toBe(3);
});

test('the teller can stop the emails for good', function () {
    $book = stBook($this->ada);
    $path = stPath(Outbox::link('story.stop', $book));
    $this->get($path)->assertOk()->assertSee('Stop them');
    expect($book->fresh()->teller_email)->toBe('dad@example.test'); // a mail scanner opening the link changes nothing
    $this->post("/story-stop/{$book->id}")->assertForbidden();
    $this->post($path)->assertRedirect();
    $this->get($path)->assertSee('The emails have stopped');

    $book->stories()->update(['answered_at' => now()]);
    $this->travel(8)->days();
    $this->artisan('daystack:deliver');
    Notification::assertSentOnDemandTimes(StoryQuestion::class, 1);
});

test('the private links still work when the job runs on another address', function () {
    config(['app.url' => 'https://daystack.example']);
    $link = stBook($this->ada, '')->stories()->sole()->link();
    expect($link)->toStartWith('https://daystack.example/story/');
    $this->get(stPath($link))->assertOk();
});
