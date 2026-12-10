<?php

use App\Livewire\EntryEditor;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

const TIDY_FAIL = "Couldn't tidy right now. Your words are unchanged.";

beforeEach(function () {
    $this->withoutVite();
    config(['services.anthropic.key' => 'test-key', 'services.anthropic.model' => 'claude-haiku-5-5']);
    Http::preventStrayRequests();
    Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Tidy.']]])]);
    $this->ada = User::factory()->create();
});

test('tidy shows the tidied text and leaves the entry unsaved', function () {
    $post = Post::factory()->create(['author_id' => $this->ada->id, 'body_md' => 'teh day']);

    Livewire::actingAs($this->ada)->test(EntryEditor::class, ['postId' => $post->id])
        ->set('body_md', 'teh day was gud')
        ->call('tidy')
        ->assertSet('tidied', 'Tidy.')
        ->assertSet('body_md', 'teh day was gud')
        ->assertSee('Yours')->assertSee('Tidied')->assertSee('Use this')->assertSee('Keep mine')
        ->call('useTidied')
        ->assertSet('body_md', 'Tidy.')
        ->assertSet('tidied', null);

    expect($post->fresh()->body_md)->toBe('teh day');
});

test('the request carries the key, model and text', function () {
    Livewire::actingAs($this->ada)->test(EntryEditor::class)
        ->set('body_md', 'my secret words')->call('tidy');

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.anthropic.com/v1/messages'
        && $r->header('x-api-key') === ['test-key']
        && $r->header('anthropic-version') === ['2023-06-01']
        && $r['model'] === 'claude-haiku-5-5'
        && $r['max_tokens'] === 16000
        && $r['output_config'] === ['effort' => 'low']
        && ! isset($r['thinking'])
        && str_contains(json_encode($r['messages']), 'my secret words'));
});

test('keep mine discards the suggestion', function () {
    Livewire::actingAs($this->ada)->test(EntryEditor::class)
        ->set('body_md', 'mine')->call('tidy')->assertSet('tidied', 'Tidy.')
        ->call('keepMine')->assertSet('tidied', null)->assertSet('body_md', 'mine');
});

test('a failed call leaves the text alone', function () {
    Http::swap(new Factory); // drop the success fake from beforeEach: the first matching stub wins
    Http::preventStrayRequests();
    Http::fake(['api.anthropic.com/*' => Http::response('boom', 500)]);

    Livewire::actingAs($this->ada)->test(EntryEditor::class)
        ->set('body_md', 'mine')->call('tidy')
        ->assertSet('tidied', null)->assertSet('body_md', 'mine')
        ->assertSee(TIDY_FAIL)->assertDispatched('sound', name: 'error');
});

test('a truncated answer is treated as a failure', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => 'Half of']]])]);

    Livewire::actingAs($this->ada)->test(EntryEditor::class)
        ->set('body_md', 'mine')->call('tidy')
        ->assertSet('tidied', null)->assertSet('body_md', 'mine')->assertSee(TIDY_FAIL);
});

test('a thinking block before the text is skipped', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'content' => [
        ['type' => 'thinking', 'thinking' => ''],
        ['type' => 'text', 'text' => 'The day was good.'],
    ]])]);

    Livewire::actingAs($this->ada)->test(EntryEditor::class)
        ->set('body_md', 'teh day was gud')->call('tidy')->assertSet('tidied', 'The day was good.');
});

test('a timeout leaves the text alone', function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.anthropic.com/*' => Http::failedConnection()]);

    Livewire::actingAs($this->ada)->test(EntryEditor::class)
        ->set('body_md', 'mine')->call('tidy')
        ->assertSet('tidied', null)->assertSet('body_md', 'mine')
        ->assertSee(TIDY_FAIL)->assertDispatched('sound', name: 'error');
});

test('the body is read-only while a suggestion is open and while the request runs', function () {
    $page = Livewire::actingAs($this->ada)->test(EntryEditor::class)->set('body_md', 'mine');
    $page->assertDontSeeHtml('autofocus readonly')->call('tidy')->assertSeeHtml('autofocus readonly')
        ->call('keepMine')->assertDontSeeHtml('autofocus readonly')
        ->assertSeeHtml('wire:loading.attr="readonly" wire:target="tidy"');
});

test('text over 20000 characters is refused without a call', function () {
    Livewire::actingAs($this->ada)->test(EntryEditor::class)
        ->set('body_md', str_repeat('a', 20001))->call('tidy')
        ->assertSet('tidied', null)->assertSee("That's too long to tidy at once.");

    Http::assertNothingSent();
});

test('the 31st tidy in an hour is refused', function () {
    RateLimiter::clear('tidy:'.$this->ada->id);
    $page = Livewire::actingAs($this->ada)->test(EntryEditor::class)->set('body_md', 'mine');

    foreach (range(1, 30) as $i) {
        $page->call('tidy')->assertSet('tidied', 'Tidy.');
    }
    $page->call('keepMine')->call('tidy')->assertSet('tidied', null)->assertSee('too many');

    Http::assertSentCount(30);
});

test('no key hides the button', function () {
    config(['services.anthropic.key' => null]);

    $this->actingAs($this->ada)->get(route('write'))->assertOk()->assertDontSee('Tidy it up');
    Livewire::actingAs($this->ada)->test(EntryEditor::class)->set('body_md', 'mine')->call('tidy')->assertForbidden();
    Http::assertNothingSent();
});

test('the button and the privacy note show when a key is set', function () {
    $this->actingAs($this->ada)->get(route('write'))->assertOk()->assertSee('Tidy it up')
        ->assertSee('Your text is sent to Claude to tidy it. It is not shown to anyone.');
});
