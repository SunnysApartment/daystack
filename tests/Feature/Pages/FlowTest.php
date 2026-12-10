<?php

use App\Livewire\CommentThread;
use App\Livewire\EntryEditor;
use App\Livewire\FriendButton;
use App\Livewire\TaskList;
use App\Models\Post;
use App\Models\User;
use App\Notifications\NewComment;
use Database\Seeders\DemoSeeder;
use Livewire\Livewire;

// The main flows, end to end: Ada writes for friends, Grace reads and answers, Ada removes Grace.
test('the diary flow: write for friends, read, comment, notify, remove', function () {
    $this->withoutVite();
    config(['services.anthropic.key' => null]);
    $this->seed(DemoSeeder::class);
    $ada = User::firstWhere('username', 'ada');
    $grace = User::firstWhere('username', 'grace');

    // 1 and 2. Ada publishes a Friends entry with a mood; with no key there is no Tidy button, and writing still works.
    Livewire::actingAs($ada)->test(EntryEditor::class)->assertDontSee('Tidy it up')
        ->set('title', 'Flow entry')->set('body_md', 'Hello friends')->set('mood', 'Happy')->set('visibility', 'friends')
        ->call('save', 'publish')->assertRedirect();
    Livewire::actingAs($ada)->test(EntryEditor::class)->set('body_md', 'my words')->call('tidy')->assertForbidden();
    $entry = Post::firstWhere('title', 'Flow entry');
    expect($entry->mood)->toBe('Happy');

    // 3. Ada ticks a task.
    $task = $ada->tasks()->whereNull('done_at')->orderBy('id')->firstOrFail();
    Livewire::actingAs($ada)->test(TaskList::class)->call('toggle', $task->id);
    expect($task->fresh()->done_at)->not->toBeNull();

    // 4. Grace sees it on her friends page and comments on it.
    $this->actingAs($grace)->get('/friends')->assertOk()->assertSee('Flow entry');
    $before = $ada->notifications()->where('type', NewComment::class)->count();
    Livewire::actingAs($grace)->test(CommentThread::class, ['postId' => $entry->id])->set('body', 'Nice one')->call('submit');
    expect($entry->comments()->where('author_id', $grace->id)->count())->toBe(1);

    // 5. Ada is notified.
    expect($ada->notifications()->where('type', NewComment::class)->count())->toBe($before + 1);
    $this->actingAs($ada)->get('/dashboard')->assertOk()->assertSee('Back to my journal')->assertSee('/u/ada');

    // 6. Ada removes Grace, and Grace's link is a 404.
    $url = route('post.show', ['ada', $entry->slug]);
    $this->actingAs($grace)->get($url)->assertOk();
    Livewire::actingAs($ada)->test(FriendButton::class, ['userId' => $grace->id])->call('toggle');
    $this->actingAs($grace)->get($url)->assertNotFound();
});
