<?php

use App\Models\Comment;
use App\Models\Follow;
use App\Models\Post;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('rejects usernames that break the pattern or differ only by case', function () {
    User::factory()->create(['username' => 'ada']);
    expect(fn () => User::factory()->create(['username' => 'Ada']))->toThrow(Exception::class);
    expect(fn () => User::factory()->create(['username' => 'a!']))->toThrow(ValidationException::class);
});

it('stores usernames in lower case', function () {
    expect(User::factory()->create(['username' => 'Grace_1'])->fresh()->username)->toBe('grace_1');
});

it('caps profile links at five', function () {
    expect(fn () => User::factory()->create(['links' => array_fill(0, 6, 'https://example.com')]))
        ->toThrow(ValidationException::class);
});

it('keeps a reply in its parent\'s post', function () {
    $parent = Comment::factory()->create();
    $other = Post::factory()->create();
    expect(fn () => Comment::factory()->create(['post_id' => $other->id, 'parent_id' => $parent->id]))
        ->toThrow(ValidationException::class);
    expect(Comment::factory()->create(['post_id' => $parent->post_id, 'parent_id' => $parent->id])->parent->is($parent))->toBeTrue();
});

it('refuses adding yourself as a friend', function () {
    $user = User::factory()->create();
    expect(fn () => Follow::create(['follower_id' => $user->id, 'following_id' => $user->id]))
        ->toThrow(ValidationException::class);
});

it('links friends one way: the adder lists the friend, the friend is friended by the adder', function () {
    [$a, $b] = User::factory()->count(2)->create();
    Follow::create(['follower_id' => $a->id, 'following_id' => $b->id]); // a added b
    expect($a->friends->pluck('id')->all())->toBe([$b->id])
        ->and($b->friendedBy->pluck('id')->all())->toBe([$a->id])
        ->and($b->friends)->toBeEmpty()->and($a->friendedBy)->toBeEmpty();
});

it('requires a publish time on published posts', function () {
    $post = Post::factory()->create(['status' => 'published', 'published_at' => null]);
    expect($post->fresh()->published_at)->not->toBeNull();
});

it('ignores derived columns in mass assignment', function () {
    $post = Post::factory()->create();
    $post->fill(['comment_count' => 9, 'slug' => 'x'])->save();
    expect($post->fresh())->comment_count->toBe(0)->slug->not->toBe('x');
});

it('accepts a reply whose post_id arrives as a string', function () {
    $parent = Comment::factory()->create();
    $reply = Comment::factory()->create(['post_id' => (string) $parent->post_id, 'parent_id' => (string) $parent->id]);
    expect($reply->parent->is($parent))->toBeTrue();
});

it('defaults text columns to empty strings without a database default', function () {
    $post = new Post(['title' => 'x']);
    expect($post->body_md)->toBe('')->and((new User)->bio)->toBe('');
});

it('keeps publish times past 2038 as UTC', function () {
    $post = Post::factory()->create(['published_at' => '2045-06-01 12:00:00', 'edited_at' => '2046-01-01 00:00:00']);
    $post = $post->fresh();

    expect($post->published_at->utc()->toDateTimeString())->toBe('2045-06-01 12:00:00')
        ->and($post->edited_at->utc()->toDateTimeString())->toBe('2046-01-01 00:00:00')
        ->and($post->published_at->timezoneName)->toBe('UTC');
});
