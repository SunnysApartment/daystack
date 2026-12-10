<?php

use App\Enums\Visibility;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Notifications\NewComment;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\DatabaseNotifications;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('member');
    $this->withoutVite();
});

function note(User $author, Post $post, array $over = []): Comment
{
    $c = new Comment(['post_id' => $post->id, 'body_md' => 'Nice one'] + $over);
    $c->author_id = $author->id;
    $c->save();

    return $c;
}

it('gives each notification type a readable title and a link, only to the recipient', function () {
    [$ada, $grace] = User::factory()->count(2)->create(['name' => 'Someone']);
    $grace->forceFill(['name' => 'Grace Hopper'])->save();
    $post = Post::factory()->for($ada, 'author')->create(['title' => 'Secret plans']);

    $comment = note($grace, $post);
    note($ada, $post, ['parent_id' => $comment->id]); // a reply by Ada to Grace
    $grace->friends()->attach($ada);

    $titles = $ada->notifications->map(fn ($n) => $n->data['title'])->all();
    expect($titles)->toContain('Grace Hopper commented on your entry', 'Grace Hopper added you as a friend');
    expect($grace->notifications->map(fn ($n) => $n->data['title'])->all())->toBe(['Someone replied to your comment']);

    $url = route('post.show', [$ada->username, $post->slug], false);
    $commented = $ada->notifications->firstWhere('type', NewComment::class);
    expect($commented->data['actions'][0]['url'])->toBe($url.'#comment-'.$comment->id)->and($commented->data)->not->toHaveKey('body_md');
    foreach ($ada->notifications as $n) {
        expect(json_encode($n->data))->not->toContain('Secret plans');
    }

    Livewire::actingAs($ada)->test(DatabaseNotifications::class)->set('isOpen', true)
        ->assertSee('Grace Hopper commented on your entry')->assertSee($url, false);
    Livewire::actingAs($grace)->test(DatabaseNotifications::class)->set('isOpen', true)
        ->assertDontSee('commented on your entry')->assertDontSee('added you as a friend');
});

it('marks all notifications as read and shows the unread count in the top bar', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $grace->friends()->attach($ada);
    $post = Post::factory()->for($ada, 'author')->create();
    note($grace, $post);

    $this->actingAs($ada)->get('/')->assertOk()->assertSee('2 unread');
    $this->get('/')->assertSee('2 unread'); // still Ada
    auth()->logout();
    $this->actingAs($grace)->get('/')->assertOk()->assertDontSee('unread');

    Livewire::actingAs($ada)->test(DatabaseNotifications::class)->call('markAllNotificationsAsRead');
    expect($ada->unreadNotifications()->count())->toBe(0)->and($ada->notifications()->count())->toBe(2);
    $this->actingAs($ada)->get('/')->assertDontSee('unread');
});

it('links to a 404, not the title, once the recipient can no longer open the post', function () {
    [$ada, $grace] = User::factory()->count(2)->create();
    $post = Post::factory()->for($ada, 'author')->create(['title' => 'Now hidden']);
    note($grace, $post);
    $url = $ada->notifications->sole()->data['actions'][0]['url'];

    $this->actingAs($grace)->get($url)->assertOk();
    $post->update(['visibility' => Visibility::Private]);
    $this->actingAs($grace)->get($url)->assertNotFound()->assertDontSee('Now hidden');
});
