<?php

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Notifications\NewComment;
use App\Notifications\NewFriend;
use App\Notifications\NewReply;

function reply(Post $post, User $by, ?Comment $parent = null): Comment
{
    $c = new Comment(['post_id' => $post->id, 'parent_id' => $parent?->id, 'body_md' => 'hi']);
    $c->author_id = $by->id;
    $c->save();

    return $c;
}

it('sets slug, excerpt and reading time on create', function () {
    $post = Post::factory()->create(['title' => 'Hello World', 'body_md' => "- one\n- two **bold**"]);
    expect($post->slug)->toMatch('/^hello-world-[a-z0-9]{10}$/')
        ->and($post->excerpt)->toBe('one two bold')
        ->and($post->reading_minutes)->toBe(1);
});

it('separates headings, paragraphs and list items in the excerpt', function () {
    $post = Post::factory()->create(['body_md' => '# Title

Body

- one
- two

> quote

```
code
```

A & B']);
    expect($post->excerpt)->toBe('Title Body one two quote code A & B');
});

it('cuts the excerpt at 280 and rounds reading time up', function () {
    $post = Post::factory()->create(['body_md' => str_repeat('word ', 221)]);
    expect(mb_strlen($post->excerpt))->toBe(280)->and($post->reading_minutes)->toBe(2);
    $post->update(['body_md' => null]);
    expect($post->fresh()->excerpt)->toBe('')->and($post->fresh()->reading_minutes)->toBe(1);
});

it('keeps the slug when the title changes', function () {
    $post = Post::factory()->create(['title' => 'First']);
    $slug = $post->slug;
    $post->update(['title' => 'Second']);
    expect($post->fresh()->slug)->toBe($slug);
});

it('saves the previous title and text when the text changes', function () {
    $post = Post::factory()->create(['title' => 'Old', 'body_md' => 'old text']);
    $post->update(['title' => 'New', 'body_md' => 'new text']);
    $rev = $post->revisions()->sole();
    expect($rev->title)->toBe('Old')->and($rev->body_md)->toBe('old text')
        ->and($post->fresh()->edited_at)->not->toBeNull()
        ->and($post->fresh()->excerpt)->toBe('new text');
    $post->update(['visibility' => 'friends']);
    expect($post->revisions()->count())->toBe(1);
});

it('does not save revisions for drafts', function () {
    $post = Post::factory()->create(['status' => 'draft', 'published_at' => null]);
    $post->update(['body_md' => 'changed']);
    expect($post->revisions()->count())->toBe(0)->and($post->fresh()->edited_at)->toBeNull();
});

it('keeps comment counts in step', function () {
    $post = Post::factory()->create();
    $c = reply($post, User::factory()->create());
    reply($post, User::factory()->create(), $c);
    expect($post->fresh()->comment_count)->toBe(2);
    $c->delete();
    expect($post->fresh()->comment_count)->toBe(0);
});

it('notifies on comment, reply and adding a friend, never the actor themself', function () {
    $post = Post::factory()->create();
    $author = $post->author;
    $grace = User::factory()->create();
    reply($post, $author);
    expect($author->notifications()->count())->toBe(0);
    $c = reply($post, $grace);
    expect($author->notifications()->where('type', NewComment::class)->count())->toBe(1);
    reply($post, $author, $c);
    expect($grace->notifications()->where('type', NewReply::class)->count())->toBe(1);
    reply($post, $grace, $c);
    expect($grace->notifications()->count())->toBe(1);

    $grace->friends()->attach($author);
    $n = $author->notifications()->where('type', NewFriend::class)->sole();
    expect($n->data)->toHaveKeys(['title', 'body', 'actor_id'])
        ->and($n->data['actor_id'])->toBe($grace->id);
});

it('keeps counters right when a user is deleted', function () {
    [$a, $b, $gone] = User::factory()->count(3)->create();
    $gone->friends()->attach($a);
    $b->friends()->attach($gone);
    $post = Post::factory()->create();
    reply($post, $gone);
    expect($a->friendedBy()->count())->toBe(1)->and($post->fresh()->comment_count)->toBe(1);

    $gone->delete();

    expect($a->friendedBy()->count())->toBe(0)->and($b->friends()->count())->toBe(0)
        ->and($post->fresh()->comment_count)->toBe(0);
});
