<?php

use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Filament\Panel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

function userWith(array $state = []): User
{
    $user = User::factory()->create();
    $user->forceFill($state)->save();

    return $user;
}

function postBy(User $author, array $attrs = []): Post
{
    return Post::factory()->create($attrs + ['author_id' => $author->id]);
}

function admin(): User
{
    return userWith(['is_admin' => true]);
}

it('lists only live public posts of unblocked writers', function () {
    $author = User::factory()->create();
    $blocked = userWith(['blocked_at' => now()]);

    $shown = postBy($author);
    postBy($author, ['visibility' => Visibility::Friends]);
    postBy($author, ['visibility' => Visibility::Private]);
    postBy($author, ['status' => PostStatus::Draft, 'published_at' => null]);
    postBy($author, ['published_at' => now()->addHour()]);
    postBy($blocked);

    expect(Post::listable()->pluck('id')->all())->toBe([$shown->id]);
});

it('lists a scheduled post once its time has come', function () {
    $post = postBy(User::factory()->create(), ['published_at' => now()->addMinute()]);
    expect(Post::listable()->count())->toBe(0);

    $this->travel(2)->minutes();
    expect(Post::listable()->pluck('id')->all())->toBe([$post->id]);
});

it('opens public posts by link but never private, friends, draft or scheduled ones for strangers', function () {
    $author = User::factory()->create();
    $stranger = User::factory()->create();
    $public = postBy($author);
    $hidden = [
        postBy($author, ['visibility' => Visibility::Private]),
        postBy($author, ['visibility' => Visibility::Friends]),
        postBy($author, ['status' => PostStatus::Draft, 'published_at' => null]),
        postBy($author, ['published_at' => now()->addDay()]),
    ];

    foreach ([null, $stranger, admin()] as $viewer) {
        expect(Post::findByLink($author->username, $public->slug, $viewer)->is($public))->toBeTrue();
        foreach ($hidden as $post) {
            expect(fn () => Post::findByLink($author->username, $post->slug, $viewer))->toThrow(ModelNotFoundException::class);
            expect(Gate::forUser($viewer)->allows('view', $post))->toBeFalse();
        }
    }
});

it('answers a hidden post exactly like a missing one', function () {
    $author = User::factory()->create();
    $private = postBy($author, ['visibility' => Visibility::Private]);

    $catch = function (string $username, string $slug) {
        try {
            Post::findByLink($username, $slug, null);
        } catch (ModelNotFoundException $e) {
            return [$e::class, $e->getModel(), $e->getMessage()];
        }
    };

    expect($catch($author->username, $private->slug))->toBe($catch($author->username, 'no-such-post'));
});

it('matches the username without regard to case and not the wrong author', function () {
    $author = User::factory()->create();
    $other = User::factory()->create();
    $post = postBy($author);

    expect(Post::findByLink(strtoupper($author->username), $post->slug, null)->is($post))->toBeTrue();
    expect(fn () => Post::findByLink($other->username, $post->slug, null))->toThrow(ModelNotFoundException::class);
});

it('hides everything of a blocked account and refuses its sign-in', function () {
    $author = User::factory()->create();
    $post = postBy($author);
    $author->forceFill(['blocked_at' => now()])->save();

    expect(Post::listable()->count())->toBe(0);
    expect(fn () => Post::findByLink($author->username, $post->slug, null))->toThrow(ModelNotFoundException::class);
    // not even to the blocked author
    expect(fn () => Post::findByLink($author->username, $post->slug, $author))->toThrow(ModelNotFoundException::class);
    expect(Gate::forUser($author)->allows('view', $post))->toBeFalse();
    expect(Gate::forUser($author)->allows('update', $post))->toBeFalse();

    Route::middleware('web')->get('/_probe', fn () => 'ok');
    $this->actingAs($author)->get('/_probe')->assertForbidden();
    $this->assertGuest();

    expect($author->canAccessPanel(Filament\Facades\Filament::getDefaultPanel()))->toBeFalse();
    expect(User::factory()->create()->canAccessPanel(Filament\Facades\Filament::getDefaultPanel()))->toBeTrue();
});

it('lets a signed-in, unblocked user through the middleware', function () {
    Route::middleware('web')->get('/_probe', fn () => 'ok');
    $this->actingAs(User::factory()->create())->get('/_probe')->assertOk();
    $this->get('/_probe')->assertOk();
});

it('lets the author open all of their own posts', function () {
    $author = User::factory()->create();
    $posts = [
        postBy($author, ['visibility' => Visibility::Private]),
        postBy($author, ['status' => PostStatus::Draft, 'published_at' => null]),
        postBy($author, ['published_at' => now()->addDay()]),
        postBy($author),
    ];

    foreach ($posts as $post) {
        expect(Post::findByLink($author->username, $post->slug, $author)->is($post))->toBeTrue();
        expect($author->can('view', $post))->toBeTrue();
        expect($author->can('update', $post))->toBeTrue();
        expect($author->can('delete', $post))->toBeTrue();
    }
});

it('lets only the author update or delete a post', function () {
    $post = postBy(User::factory()->create());

    foreach ([User::factory()->create(), admin()] as $other) {
        expect($other->can('update', $post))->toBeFalse();
        expect($other->can('delete', $post))->toBeFalse();
    }
    expect(Gate::forUser(null)->allows('update', $post))->toBeFalse();
});

it('lets an admin remove only public posts, and nobody else', function () {
    $author = User::factory()->create();
    $admin = admin();

    expect($admin->can('remove', postBy($author)))->toBeTrue();
    foreach ([
        postBy($author, ['visibility' => Visibility::Private]),
        postBy($author, ['visibility' => Visibility::Friends]),
        postBy($author, ['status' => PostStatus::Draft, 'published_at' => null]),
        postBy($author, ['published_at' => now()->addDay()]),
    ] as $hidden) {
        expect($admin->can('remove', $hidden))->toBeFalse();
    }

    // A blocked writer does not shield a live public post from moderation.
    expect($admin->can('remove', postBy(userWith(['blocked_at' => now()]))))->toBeTrue();

    $post = postBy($author);
    expect(User::factory()->create()->can('remove', $post))->toBeFalse();
    expect(Gate::forUser(null)->allows('remove', $post))->toBeFalse();
    expect($admin->can('delete', $post))->toBeFalse();
    expect(userWith(['is_admin' => true, 'blocked_at' => now()])->can('remove', $post))->toBeFalse();
});

it('gives the admin panel to unblocked admins only', function () {
    $admin = Panel::make()->id('admin');
    $member = Filament\Facades\Filament::getPanel('member');

    expect(User::factory()->create()->canAccessPanel($admin))->toBeFalse();
    expect(admin()->canAccessPanel($admin))->toBeTrue();
    expect(userWith(['is_admin' => true, 'blocked_at' => now()])->canAccessPanel($admin))->toBeFalse();
    expect(User::factory()->create()->canAccessPanel($member))->toBeTrue();
});

it('hides comments of a blocked account from everyone else', function () {
    $post = postBy(User::factory()->create());
    $blocked = userWith(['blocked_at' => now()]);
    $ok = Comment::factory()->create(['post_id' => $post->id]);
    Comment::factory()->create(['post_id' => $post->id, 'author_id' => $blocked->id]);

    foreach ([null, User::factory()->create(), admin()] as $viewer) {
        expect(Comment::visibleTo($viewer)->pluck('id')->all())->toBe([$ok->id]);
    }
    expect(Comment::listable()->pluck('id')->all())->toBe([$ok->id]);
});

it('lists comments only on listable posts', function () {
    $public = postBy(User::factory()->create());
    $friends = postBy(User::factory()->create(), ['visibility' => Visibility::Friends]);
    $private = postBy(User::factory()->create(), ['visibility' => Visibility::Private]);
    $kept = Comment::factory()->create(['post_id' => $public->id]);
    Comment::factory()->create(['post_id' => $friends->id]);
    Comment::factory()->create(['post_id' => $private->id]);

    expect(Comment::listable()->pluck('id')->all())->toBe([$kept->id]);
});

it('allows comment only to signed-in, unblocked users who can open the post', function () {
    $post = postBy(User::factory()->create());
    $private = postBy(User::factory()->create(), ['visibility' => Visibility::Private]);
    $user = User::factory()->create();

    foreach (['comment'] as $ability) {
        expect($user->can($ability, $post))->toBeTrue();
        expect(Gate::forUser(null)->allows($ability, $post))->toBeFalse();
        expect($user->can($ability, $private))->toBeFalse();
        expect(admin()->can($ability, $private))->toBeFalse();
        expect(userWith(['blocked_at' => now()])->can($ability, $post))->toBeFalse();
    }
});

it('requires a verified email for interactions only when configured', function () {
    $post = postBy(User::factory()->create());
    $unverified = User::factory()->unverified()->create();

    expect($unverified->can('comment', $post))->toBeTrue();

    config(['daystack.require_verified_email' => true]);
    foreach (['comment'] as $ability) {
        expect($unverified->can($ability, $post))->toBeFalse();
        expect($unverified->can('view', $post))->toBeTrue(); // viewing stays open
        expect(User::factory()->create()->can($ability, $post))->toBeTrue();
    }
});

it('allows comment removal only by the comment author, the post author or an admin', function () {
    $postAuthor = User::factory()->create();
    $commenter = User::factory()->create();

    $post = postBy($postAuthor);
    $comment = Comment::factory()->create(['post_id' => $post->id, 'author_id' => $commenter->id]);

    foreach ([$commenter, $postAuthor, admin()] as $allowed) {
        expect($allowed->can('remove', $comment))->toBeTrue();
    }
    expect(User::factory()->create()->can('remove', $comment))->toBeFalse();
    expect(Gate::forUser(null)->allows('remove', $comment))->toBeFalse();
    expect(userWith(['blocked_at' => now()])->can('remove', $comment))->toBeFalse();
});

it('never lets anyone act on a comment of a post they cannot open', function () {
    $postAuthor = User::factory()->create();
    $commenter = User::factory()->create();
    $post = postBy($postAuthor, ['visibility' => Visibility::Private]);
    $comment = Comment::factory()->create(['post_id' => $post->id, 'author_id' => $commenter->id]);

    expect($postAuthor->can('remove', $comment))->toBeTrue();
    foreach ([$commenter, admin()] as $user) {
        expect($user->can('remove', $comment))->toBeFalse();
    }
});

it('shows comments exactly when their post is viewable', function () {
    $author = User::factory()->create();
    $stranger = User::factory()->create();
    $open = postBy($author);
    $private = postBy($author, ['visibility' => Visibility::Private]);
    $draft = postBy($author, ['status' => PostStatus::Draft, 'published_at' => null]);
    $visible = Comment::factory()->create(['post_id' => $open->id]);
    $inPrivate = Comment::factory()->create(['post_id' => $private->id]);
    Comment::factory()->create(['post_id' => $draft->id]);

    foreach ([null, $stranger, admin()] as $viewer) {
        expect(Comment::visibleTo($viewer)->pluck('id')->all())->toBe([$visible->id]);
    }
    expect(Comment::visibleTo($author)->count())->toBe(3);
    expect($inPrivate->post->is($private))->toBeTrue();
});

it('never lets an admin open someone else\'s private post or draft', function () {
    $author = User::factory()->create();
    $admin = admin();
    $private = postBy($author, ['visibility' => Visibility::Private]);
    $draft = postBy($author, ['status' => PostStatus::Draft, 'published_at' => null]);

    foreach ([$private, $draft] as $post) {
        expect(Post::query()->openableBy($admin)->whereKey($post->id)->exists())->toBeFalse();
        expect($admin->can('view', $post))->toBeFalse();
        expect(fn () => Post::findByLink($author->username, $post->slug, $admin))->toThrow(ModelNotFoundException::class);
    }
});
