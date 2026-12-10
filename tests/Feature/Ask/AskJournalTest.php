<?php

// Asking your journal: only the asker's own posted entries leave the site, only after they agreed.

use App\Actions\AskJournal as Ask;
use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Livewire\AskJournal;
use App\Models\Circle;
use App\Models\CirclePage;
use App\Models\Letter;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    config(['services.anthropic.key' => 'test-key']);
    Http::preventStrayRequests();
    $this->reply = 'You slept badly.';
    Http::fake(['api.anthropic.com/*' => fn () => Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => $this->reply]]])]);
    $this->ada = User::factory()->create(['username' => 'ada', 'timezone' => 'UTC']);
    $this->ada->forceFill(['ask_enabled_at' => now()])->save();
});

function askAs(User $who, string $question = 'When was I last tired?')
{
    return Livewire::actingAs($who)->test(AskJournal::class)->set('question', $question)->call('ask');
}

test('only the asker\'s own posted entries are sent', function () {
    $grace = User::factory()->create();
    $grace->friends()->attach($this->ada); // Ada may read Grace's friends entries, but not send them
    foreach ([Visibility::Friends, Visibility::Public] as $v) {
        Post::factory()->for($grace, 'author')->create(['visibility' => $v, 'body_md' => 'GRACE-WORDS']);
    }
    Post::factory()->for($this->ada, 'author')->create(['visibility' => Visibility::Private, 'body_md' => 'MY-PRIVATE-WORDS']);
    Post::factory()->for($this->ada, 'author')->create(['status' => PostStatus::Draft, 'body_md' => 'MY-DRAFT']);
    (new Letter)->forceFill(['author_id' => $this->ada->id, 'title' => 't', 'body_md' => 'MY-SEALED-LETTER', 'opens_on' => '2099-01-01'])->save();
    $circle = Circle::create(['name' => 'c']);
    $circle->members()->attach([$this->ada->id => ['joined_on' => '2020-01-01'], $grace->id => ['joined_on' => '2020-01-01']]);
    foreach ([$this->ada, $grace] as $u) {
        (new CirclePage(['body_md' => 'SHARED-PAGE']))->forceFill(['circle_id' => $circle->id, 'author_id' => $u->id, 'day' => '2026-01-01'])->save();
    }

    askAs($this->ada)->assertSee('You slept badly.')->assertSee('Read all 1 of your entries');

    Http::assertSentCount(1);
    Http::assertSent(function (Request $r) {
        $sent = json_encode($r->data());

        return str_contains($sent, 'MY-PRIVATE-WORDS') && str_contains($sent, 'When was I last tired?')
            && ! preg_match('/GRACE-WORDS|MY-DRAFT|MY-SEALED-LETTER|SHARED-PAGE/', $sent);
    });
});

test('nothing is sent until the member agrees, and turning it off stops it', function () {
    Post::factory()->for($this->ada, 'author')->create();
    $page = Livewire::actingAs($this->ada)->test(AskJournal::class)->call('disable')->assertSee('Before you turn this on');
    $page->set('question', 'x')->call('ask')->assertForbidden();
    Http::assertNothingSent();
    expect($this->ada->fresh()->ask_enabled_at)->toBeNull();

    Livewire::actingAs($this->ada->fresh())->test(AskJournal::class)->call('enable')->set('question', 'x')->call('ask')->assertSee('You slept badly.');
});

test('without a key the page says so and refuses', function () {
    config(['services.anthropic.key' => null]);
    askAs($this->ada)->assertForbidden();
    $this->actingAs($this->ada)->get('/ask')->assertOk()->assertSee('switched on for the site yet');
});

test('citations link only to the asker\'s own entries, and the answer is plain text', function () {
    $mine = Post::factory()->for($this->ada, 'author')->create(['published_at' => '2026-03-03 12:00:00']);
    $theirs = Post::factory()->create(['visibility' => Visibility::Public]);
    $this->reply = "Tired [#{$mine->id}, #{$theirs->id}] and [#{$theirs->id}] <img src=x onerror=alert(1)> [#999999].";

    askAs($this->ada)->assertSee('/u/ada/'.$mine->slug, false)->assertSee('March 3, 2026')
        ->assertDontSee($theirs->slug)->assertDontSee('<img', false)->assertDontSee('[#', false)->assertDontSee('999999');
});

test('a failed or cut-off answer is not shown', function (array $body, int $status) {
    Post::factory()->for($this->ada, 'author')->create();
    Http::swap(new Factory);
    Http::fake(['*' => Http::response($body, $status)]);
    askAs($this->ada)->assertSee("Couldn't get an answer")->assertSet('answer', '')->assertSet('question', 'When was I last tired?');
})->with([
    'error' => [[], 500],
    'refused' => [['stop_reason' => 'refusal', 'content' => [['type' => 'text', 'text' => 'half']]], 200],
    'cut off' => [['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => 'half']]], 200],
]);

test('questions are limited per person and for the whole site', function () {
    Post::factory()->for($this->ada, 'author')->create();
    foreach (range(1, Ask::PER_DAY) as $_) {
        RateLimiter::hit('ask:'.$this->ada->id, 86400);
    }
    askAs($this->ada)->assertSee('enough questions for today');
    RateLimiter::clear('ask:'.$this->ada->id);
    askAs($this->ada)->assertSee('You slept badly.');
    foreach (range(1, Ask::SITE_PER_DAY) as $_) {
        RateLimiter::hit('ask', 86400);
    }
    askAs($this->ada)->assertSee('enough questions for today');
    Http::assertSentCount(1);
});

test('a journal too long to send keeps the entries closest to the question', function () {
    Post::factory()->for($this->ada, 'author')->create(['title' => null, 'body_md' => 'The lighthouse trip', 'published_at' => now()->subYears(5)]);
    foreach (range(1, 4) as $i) {
        Post::factory()->for($this->ada, 'author')->create(['body_md' => str_repeat('filler ', 10000), 'published_at' => now()->subDays($i)]);
    }
    askAs($this->ada, 'What happened at the lighthouse?')->assertSee('Read 3 of your 5 entries');
    Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()), 'The lighthouse trip'));
});
