<?php

// The diary's privacy rules: Private, Friends and Public entries, friends added one way, blocking, drafts,
// scheduled entries and the admin's reach. Every "cannot see" check sits next to a positive control in the same
// test, so an empty page or a broken route cannot make it pass. The second half runs on the demo seed.

use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Filament\Member\Pages\Auth\EditProfile;
use App\Livewire\CommentThread;
use App\Livewire\EntryEditor;
use App\Livewire\FriendButton;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\Follow;
use App\Models\Post;
use App\Models\User;
use App\Notifications\NewFriend;
use App\Notifications\NewReply;
use Database\Seeders\DemoSeeder;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\DatabaseNotifications;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

beforeEach(function () {
    $this->withoutVite();
    Filament::setCurrentPanel('member');
});

/** @return array{0: User, 1: User, 2: User} Ada, Grace and Linus, none of them friends yet. */
function dpPeople(): array
{
    return [
        User::factory()->create(['name' => 'Ada', 'username' => 'ada']),
        User::factory()->create(['name' => 'Grace', 'username' => 'grace']),
        User::factory()->create(['name' => 'Linus', 'username' => 'linus']),
    ];
}

function dpAdmin(): User
{
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();

    return $admin;
}

function dpEntry(User $author, Visibility $visibility, array $attrs = []): Post
{
    return Post::factory()->create($attrs + ['author_id' => $author->id, 'visibility' => $visibility]);
}

/** Signs a plain HTTP test in as that person (or leaves it signed out). */
function dpAs(TestCase $test, ?User $who): TestCase
{
    Auth::forgetGuards();
    $test->flushSession(); // else the session still remembers the previous person

    return $who ? $test->actingAs($who) : $test;
}

/** Starts a Livewire component as that person (or signed out). */
function dpLive(?User $who, string $component, array $params = [])
{
    Auth::forgetGuards();
    if ($who) {
        Livewire::actingAs($who);
    }

    return Livewire::test($component, $params);
}

function dpUrl(Post $post): string
{
    return "/u/{$post->author->username}/{$post->slug}";
}

/** Hidden must look exactly like missing: same status, same body. */
function dpAssertHidden(TestCase $test, ?User $who, Post $post): void
{
    $missing = dpAs($test, $who)->get('/u/'.$post->author->username.'/no-such-entry-abcdefghij');
    $hidden = dpAs($test, $who)->get(dpUrl($post));
    $hidden->assertNotFound()->assertDontSee($post->title);
    expect($hidden->getContent())->toBe($missing->getContent());
}

function dpTalk(Post $post, User $by, string $body = 'A fine comment', ?Comment $parent = null): Comment
{
    $comment = new Comment(['post_id' => $post->id, 'parent_id' => $parent?->id, 'body_md' => $body]);
    $comment->author_id = $by->id;
    $comment->save();

    return $comment;
}

// ---------------------------------------------------------------- reading rules

test('a private entry opens only for its writer', function () {
    [$ada, $grace] = dpPeople();
    $ada->friends()->attach($grace); // even a friend may not read it
    $entry = dpEntry($ada, Visibility::Private);

    dpAs($this, $ada)->get(dpUrl($entry))->assertOk()->assertSee($entry->title);
    foreach ([$grace, null, dpAdmin()] as $who) {
        dpAssertHidden($this, $who, $entry);
    }
});

test('a friends entry opens for people the writer added', function () {
    [$ada, $grace, $linus] = dpPeople();
    $entry = dpEntry($ada, Visibility::Friends);
    $ada->friends()->attach($grace);

    dpAs($this, $ada)->get(dpUrl($entry))->assertOk()->assertSee($entry->title);
    dpAs($this, $grace)->get(dpUrl($entry))->assertOk()->assertSee($entry->title);
    foreach ([$linus, null, dpAdmin()] as $who) {
        dpAssertHidden($this, $who, $entry);
    }
});

test('adding someone does not let you read their friends entries', function () {
    [$ada, $grace] = dpPeople();
    $entry = dpEntry($ada, Visibility::Friends);

    $grace->friends()->attach($ada); // Grace added Ada, not the other way round
    dpAssertHidden($this, $grace, $entry);

    $ada->friends()->attach($grace);
    dpAs($this, $grace)->get(dpUrl($entry))->assertOk()->assertSee($entry->title);
});

test('removing a friend hides friends entries at once', function () {
    [$ada, $grace] = dpPeople();
    $entry = dpEntry($ada, Visibility::Friends);

    dpLive($ada, FriendButton::class, ['userId' => $grace->id])->call('toggle')->assertDispatched('sound', name: 'like');
    dpAs($this, $grace)->get(dpUrl($entry))->assertOk()->assertSee($entry->title);

    dpLive($ada, FriendButton::class, ['userId' => $grace->id])->call('toggle')->assertDispatched('sound', name: 'click');
    expect(Follow::count())->toBe(0);
    dpAssertHidden($this, $grace, $entry);
});

test('drafts and scheduled entries open only for the writer', function () {
    [$ada, $grace] = dpPeople();
    $ada->friends()->attach($grace);
    $admin = dpAdmin();

    foreach ([Visibility::Friends, Visibility::Public] as $visibility) {
        $live = dpEntry($ada, $visibility);
        $hidden = [
            dpEntry($ada, $visibility, ['status' => PostStatus::Draft, 'published_at' => null]),
            dpEntry($ada, $visibility, ['published_at' => now()->addWeek()]),
        ];

        // The control: the same kind of entry, once live, opens for the friend (and a Public one for anybody).
        dpAs($this, $grace)->get(dpUrl($live))->assertOk();
        if ($visibility === Visibility::Public) {
            dpAs($this, null)->get(dpUrl($live))->assertOk();
        }

        foreach ($hidden as $entry) {
            dpAs($this, $ada)->get(dpUrl($entry))->assertOk()->assertSee($entry->title);
            foreach ([$grace, null, $admin] as $who) {
                dpAssertHidden($this, $who, $entry);
            }
        }
    }
});

test('a blocked writer\'s entries are hidden from everyone, friends included', function () {
    [$ada, $grace] = dpPeople();
    $ada->friends()->attach($grace);
    $public = dpEntry($ada, Visibility::Public);
    $friends = dpEntry($ada, Visibility::Friends);

    dpAs($this, $grace)->get(dpUrl($friends))->assertOk();
    dpAs($this, $grace)->get(dpUrl($public))->assertOk();
    dpAs($this, null)->get(dpUrl($public))->assertOk();

    $ada->forceFill(['blocked_at' => now()])->save();

    foreach ([$grace, null, dpAdmin()] as $who) {
        dpAssertHidden($this, $who, $friends);
        dpAssertHidden($this, $who, $public);
    }
    expect(Post::openableBy($ada->fresh())->count())->toBe(0); // not even to herself
});

test('a blocked reader counts as a stranger', function () {
    [$ada, $grace] = dpPeople();
    $ada->friends()->attach($grace);
    $friends = dpEntry($ada, Visibility::Friends);
    $public = dpEntry($ada, Visibility::Public);

    expect(Post::openableBy($grace)->pluck('id')->sort()->values()->all())->toBe([$friends->id, $public->id]);

    $grace->forceFill(['blocked_at' => now()])->save();
    expect(Post::openableBy($grace)->pluck('id')->all())->toBe([$public->id]);
});

// ---------------------------------------------------------------- admin

test('moderatable is only live public entries', function () {
    [$ada, $grace] = dpPeople();
    $ada->friends()->attach($grace);
    $public = dpEntry($ada, Visibility::Public);
    dpEntry($ada, Visibility::Private);
    dpEntry($ada, Visibility::Friends);
    dpEntry($ada, Visibility::Public, ['status' => PostStatus::Draft, 'published_at' => null]);
    dpEntry($ada, Visibility::Public, ['published_at' => now()->addWeek()]);

    expect(Post::moderatable()->pluck('id')->all())->toBe([$public->id]);
});

test('an admin who is a friend reads friends entries as a friend, never as a moderator', function () {
    [$ada, $grace] = dpPeople();
    $admin = dpAdmin();
    $ada->friends()->attach([$grace->id, $admin->id]);
    $friends = dpEntry($ada, Visibility::Friends);
    $public = dpEntry($ada, Visibility::Public);
    $onFriends = dpTalk($friends, $grace, 'Friendly words');
    $onPublic = dpTalk($public, $grace, 'Public words');

    // The control: on a Public entry the admin moderates.
    dpLive($admin, CommentThread::class, ['postId' => $public->id])->call('remove', $onPublic->id)->assertOk();
    expect($onPublic->fresh()->removed_at)->not->toBeNull();

    // On the Friends entry the thread opens (as for any friend), but remove is refused.
    dpLive($admin, CommentThread::class, ['postId' => $friends->id])->assertSee('Friendly words')->call('remove', $onFriends->id)->assertForbidden();
    expect($onFriends->fresh()->removed_at)->toBeNull();
});

// ---------------------------------------------------------------- comments and notifications

test('a friend can comment on a friends entry and a stranger cannot', function () {
    [$ada, $grace, $linus] = dpPeople();
    $ada->friends()->attach($grace);
    $entry = dpEntry($ada, Visibility::Friends);

    dpLive($grace, CommentThread::class, ['postId' => $entry->id])->set('body', 'Hi')->call('submit')->assertHasNoErrors();
    expect(Comment::where('post_id', $entry->id)->pluck('author_id')->all())->toBe([$grace->id]);

    dpLive($linus, CommentThread::class, ['postId' => $entry->id])->assertForbidden();
    expect(Comment::count())->toBe(1);
});

test('reply notifications skip people who can no longer read the entry', function () {
    [$ada, $grace] = dpPeople();
    $ada->friends()->attach($grace);
    $friends = dpEntry($ada, Visibility::Friends);
    $public = dpEntry($ada, Visibility::Public); // the control: Grace can still read this one

    $onFriends = dpTalk($friends, $grace, 'From a friend');
    $onPublic = dpTalk($public, $grace, 'From a reader');
    $ada->friends()->detach($grace);
    $before = $grace->notifications()->count();

    dpLive($ada, CommentThread::class, ['postId' => $friends->id])->set('replyTo', $onFriends->id)->set('body', 'Thanks')->call('submit')->assertHasNoErrors();
    expect($grace->notifications()->count())->toBe($before)
        ->and($friends->fresh()->comment_count)->toBe(2);

    dpLive($ada, CommentThread::class, ['postId' => $public->id])->set('replyTo', $onPublic->id)->set('body', 'Thanks')->call('submit')->assertHasNoErrors();
    expect($grace->notifications()->where('type', NewReply::class)->count())->toBe(1)
        ->and($grace->notifications()->count())->toBe($before + 1);
});

test('adding a friend notifies them', function () {
    [$ada, $grace] = dpPeople();
    expect($grace->notifications()->count())->toBe(0);

    dpLive($ada, FriendButton::class, ['userId' => $grace->id])->call('toggle')->assertSee('Remove friend');

    $n = $grace->notifications()->latest()->first();
    expect($n->type)->toBe(NewFriend::class)
        ->and($n->data['title'])->toBe('Ada added you as a friend')
        ->and(json_encode($n->data, JSON_UNESCAPED_SLASHES))->toContain('"url":"/u/ada"')
        ->and($ada->friends()->pluck('users.id')->all())->toBe([$grace->id])
        ->and($grace->friendedBy()->pluck('users.id')->all())->toBe([$ada->id]);

    // Removing sends nothing.
    dpLive($ada, FriendButton::class, ['userId' => $grace->id])->call('toggle')->assertSee('Add friend');
    expect($grace->notifications()->count())->toBe(1);
});

test('a blocked member cannot add friends', function () {
    [$ada, $grace, $linus] = dpPeople();
    $linus->forceFill(['blocked_at' => now()])->save();

    dpLive($linus, FriendButton::class, ['userId' => $ada->id])->call('toggle')->assertDispatched('sound', name: 'error');
    expect(Follow::count())->toBe(0)->and($ada->notifications()->count())->toBe(0);

    // The control: the same tap from an unblocked member adds the friend.
    dpLive($grace, FriendButton::class, ['userId' => $ada->id])->call('toggle')->assertDispatched('sound', name: 'like');
    expect(Follow::count())->toBe(1);
});

test('a picture is served only to its owner and to people who may open its entry', function () {
    Storage::fake('local');
    [$ada, $grace, $linus] = dpPeople();
    $ada->friends()->attach($grace->id); // Ada added Grace: Grace may read Ada's Friends entries
    $picture = function (?Post $post) use ($ada) {
        $row = Attachment::factory()->create(['owner_id' => $ada->id, 'post_id' => $post?->id, 'path' => 'media/'.$ada->id.'/'.fake()->uuid().'.png']);
        Storage::disk('local')->put($row->path, 'PNG BYTES');

        return route('media', $row);
    };

    $friends = $picture($friendsEntry = dpEntry($ada, Visibility::Friends));
    $private = $picture(dpEntry($ada, Visibility::Private));
    $public = $picture(dpEntry($ada, Visibility::Public));
    $loose = $picture(null); // uploaded, not saved into an entry yet

    foreach ([$friends, $private, $public, $loose] as $url) {
        dpAs($this, $ada)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    }
    expect(dpAs($this, $ada)->get($private)->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
    dpAs($this, $grace)->get($friends)->assertOk();
    dpAs($this, null)->get($public)->assertOk();

    foreach ([$grace, $linus, dpAdmin(), null] as $who) {
        dpAs($this, $who)->get($private)->assertNotFound();
        dpAs($this, $who)->get($loose)->assertNotFound();
    }
    foreach ([$linus, null] as $who) {
        dpAs($this, $who)->get($friends)->assertNotFound();
    }

    // A removed friend loses the picture with the entry.
    $ada->friends()->detach($grace->id);
    dpAs($this, $grace)->get($friends)->assertNotFound();

    // A deleted entry takes its pictures with it, for everyone but the owner (until the daily prune).
    $ada->friends()->attach($grace->id);
    dpAs($this, $grace)->get($friends)->assertOk();
    $friendsEntry->delete();
    dpAs($this, $grace)->get($friends)->assertNotFound();
    dpAs($this, null)->get('/media/999999')->assertNotFound();
});

test('an admin who is also a friend is offered Remove only where an admin may remove', function () {
    [$ada, $grace] = dpPeople();
    $grace->forceFill(['is_admin' => true])->save();
    $ada->friends()->attach($grace->id);
    $friends = dpEntry($ada, Visibility::Friends);
    $public = dpEntry($ada, Visibility::Public);
    dpTalk($friends, $ada, 'Ada among friends');
    dpTalk($public, $ada, 'Ada in public');

    dpLive($grace, CommentThread::class, ['postId' => $friends->id])->assertSee('Ada among friends')->assertDontSee('Remove');
    dpLive($grace, CommentThread::class, ['postId' => $public->id])->assertSee('Ada in public')->assertSee('Remove');
});

/** null is a signed-out visitor, 'admin' a fresh administrator, 'linus' a member nobody added, else a seeded username. */
function dpUser(?string $who): ?User
{
    return match ($who) {
        null => null,
        'admin' => User::where('is_admin', true)->orderBy('id')->first() ?? dpAdmin(),
        'linus' => User::where('username', 'linus')->first() ?? User::factory()->create(['name' => 'Linus', 'username' => 'linus']),
        default => User::where('username', $who)->firstOrFail(),
    };
}

/** Ada's comment on her own first Friends entry: no listing ever shows a comment's text. */
const DP_NOTE = 'Note to self: iron the blue shirt';

/** A seeded entry, picked by writer and kind (public, friends, private, draft or scheduled): the oldest one by id. */
function dpSeeded(string $username, string $kind): Post
{
    $q = Post::whereHas('author', fn ($a) => $a->where('username', $username))->orderBy('id');
    match ($kind) {
        'draft' => $q->where('status', PostStatus::Draft->value),
        'scheduled' => $q->where('status', PostStatus::Published->value)->where('published_at', '>', now()),
        default => $q->live()->where('visibility', $kind),
    };

    return $q->firstOrFail();
}

/** @return array{private: Post, friends: Post, draft: Post, scheduled: Post} Ada's first entry of each hidden kind. */
function dpSecrets(): array
{
    return collect(['private', 'friends', 'draft', 'scheduled'])->mapWithKeys(fn ($kind) => [$kind => dpSeeded('ada', $kind)])->all();
}

/** An entry's first run of plain letters and spaces: the same on the page whatever the escaping, so a leak cannot hide. */
function dpPhrase(Post $post): string
{
    preg_match('/[\p{L} ]{15,}/u', $post->body_md, $m);

    return trim($m[0] ?? throw new RuntimeException("Entry {$post->id} has no plain phrase"));
}

/**
 * Whether the seed lets the viewer read an entry in a listing, written out by hand rather than with openableBy: Ada and
 * Grace added each other and nobody else; drafts and scheduled entries are never listed, not even for their writer.
 */
function dpMayRead(?string $who, Post $post): bool
{
    if ($post->status === PostStatus::Draft || $post->published_at->isFuture()) {
        return false;
    }

    return match ($post->visibility) {
        Visibility::Public => true,
        Visibility::Friends => in_array($who, ['ada', 'grace'], true),
        Visibility::Private => $who === $post->author->username,
    };
}

/**
 * The words and link of every seeded entry the viewer must never find in a listing (all of Ada's and Grace's Private,
 * Friends, draft and scheduled entries they may not read), plus DP_NOTE. Null means nobody may read any of them.
 */
function dpLeaks(?string $who = null): array
{
    $leaks = [DP_NOTE];
    $seeded = Post::with('author')->whereHas('author', fn ($a) => $a->whereIn('username', ['ada', 'grace']))->orderBy('id')->get();
    foreach ($seeded->reject(fn (Post $p) => dpMayRead($who, $p)) as $post) {
        array_push($leaks, dpPhrase($post), $post->slug);
        if (filled($post->title) && $who !== $post->author->username) {
            $leaks[] = $post->title; // the writer alone sees it, in her Drafts box
        }
    }

    return $leaks;
}

// ---------------------------------------------------------------- on the demo seed

describe('on the demo seed', function () {
    beforeEach(function () {
        $this->seed(DemoSeeder::class);
    });

    // Strangers to Ada: a visitor, a member she never added, and an admin. Grace is her friend in the seed.
    $strangers = ['a signed-out visitor' => null, 'a member Ada never added' => 'linus', 'an admin' => 'admin'];
    $everyone = $strangers + ['Grace, a friend' => 'grace', 'Ada' => 'ada'];

    // This also proves every leak phrase used below really shows on a page that has the entry.
    test('the author sees all of their own entries', function () {
        foreach (['ada' => 10, 'grace' => 9] as $who => $count) {
            $writer = dpUser($who);
            $mine = Post::where('author_id', $writer->id)->orderBy('id')->get();
            expect($mine)->toHaveCount($count);

            foreach ($mine as $post) {
                dpAs($this, $writer)->get(dpUrl($post))->assertOk()->assertSee($post->displayTitle())
                    ->assertSee(dpPhrase($post), false)->assertSee($post->slug, false);
            }
        }
    });

    // The journal and the feed show what openableBy(viewer)->live() allows: a friend sees Friends entries, the writer
    // sees all her live entries, and drafts and scheduled entries show only by title in the writer's own Drafts box.
    // Strangers, a member nobody added, the visitor and the admin still only ever see Public entries.
    foreach ($everyone as $label => $who) {
        test("$label never finds a secret entry in a listing", function () use ($who) {
            $viewer = dpUser($who);
            $ada = dpUser('ada');
            $grace = dpUser('grace');
            $public = dpSeeded('ada', 'public');
            // Members put Ada and Grace in their feed (one way), so the feed has a positive control. Adding someone
            // never lets you read their Friends entries: only being added does.
            if ($viewer && ! in_array($who, ['ada', 'grace'], true)) {
                $viewer->friends()->syncWithoutDetaching([$ada->id, $grace->id]);
            }
            $readable = match ($who) {
                'ada' => ['private', 'friends'],
                'grace' => ['friends'], // Ada added Grace in the seed
                default => [],
            };
            $pages = $viewer ? ['/', '/friends', '/u/ada', '/u/ada?tab=activity', '/u/grace?tab=activity'] : ['/', '/u/ada', '/u/ada?tab=activity', '/u/grace?tab=activity'];

            // The public entry is there, so an empty page cannot make this pass.
            dpAs($this, $viewer)->get('/u/ada')->assertOk()->assertSee(dpPhrase($public), false)->assertSee($public->slug, false);
            dpAs($this, $viewer)->get('/')->assertOk()->assertSee(dpPhrase($public), false)->assertSee($public->slug, false);
            foreach ($readable as $kind) {
                foreach (['/u/ada', '/'] as $page) {
                    dpAs($this, $viewer)->get($page)->assertOk()->assertSee(dpPhrase(dpSecrets()[$kind]), false)->assertSee(dpSecrets()[$kind]->slug, false);
                }
            }

            foreach ($pages as $page) {
                $response = dpAs($this, $viewer)->get($page)->assertOk();
                if ($who === 'ada' && str_starts_with($page, '/u/ada')) {
                    // Her own draft and scheduled entry sit in her Drafts box by title, linked to the editor, never as entries.
                    foreach (['draft', 'scheduled'] as $kind) {
                        $response->assertSeeInOrder(['Drafts', route('write.edit', dpSecrets()[$kind]), dpSecrets()[$kind]->title], false);
                    }
                }
                foreach (dpLeaks($who) as $leak) {
                    $response->assertDontSee($leak, false);
                }
            }

            // Another writer's entries: Grace's own page and Ada's feed show what each may read, and nothing more.
            $control = dpEntry($grace, Visibility::Public, ['title' => 'Zebra control public']);
            $zebra = [
                'private' => dpEntry($grace, Visibility::Private, ['title' => 'Zebra hidden private']),
                'friends' => dpEntry($grace, Visibility::Friends, ['title' => 'Zebra hidden friends']),
                'draft' => dpEntry($grace, Visibility::Public, ['title' => 'Zebra hidden draft', 'status' => PostStatus::Draft, 'published_at' => null]),
                'scheduled' => dpEntry($grace, Visibility::Public, ['title' => 'Zebra hidden scheduled', 'published_at' => now()->addWeek()]),
            ];
            $readable = match ($who) {
                'grace' => ['private', 'friends'],
                'ada' => ['friends'], // Grace added Ada in the seed
                default => [],
            };
            foreach (['/', '/u/grace'] as $page) {
                $response = dpAs($this, $viewer)->get($page)->assertOk()->assertSee($control->title)->assertSee($control->slug, false);
                foreach ($zebra as $kind => $post) {
                    if (in_array($kind, $readable, true)) {
                        $response->assertSee($post->title)->assertSee($post->slug, false);
                    } elseif ($who === 'grace' && $page === '/u/grace') {
                        $response->assertSee($post->title)->assertDontSee($post->slug, false); // in her Drafts box
                    } else {
                        $response->assertDontSee($post->title)->assertDontSee($post->slug, false);
                    }
                }
            }
        });
    }

    foreach ($strangers + ['Grace, a friend' => 'grace'] as $label => $who) {
        test("$label opens only what they may read, and a hidden entry looks missing", function () use ($who) {
            $secrets = dpSecrets();
            $viewer = dpUser($who);
            dpAs($this, $viewer)->get(dpUrl(dpSeeded('ada', 'public')))->assertOk();

            $closed = ['private', 'draft', 'scheduled'];
            if ($who === 'grace') {
                dpAs($this, $viewer)->get(dpUrl($secrets['friends']))->assertOk()->assertSee(dpPhrase($secrets['friends']), false)
                    ->assertSee(DP_NOTE);
            } else {
                $closed[] = 'friends';
            }
            foreach ($closed as $kind) {
                dpAssertHidden($this, $viewer, $secrets[$kind]);
                $response = dpAs($this, $viewer)->get(dpUrl($secrets[$kind]));
                foreach (dpLeaks() as $leak) {
                    $response->assertDontSee($leak, false);
                }
            }
        });
    }

    foreach ($strangers as $label => $who) {
        test("$label cannot comment on a hidden entry", function () use ($who) {
            $secrets = dpSecrets();
            $before = Comment::count();

            foreach (['private', 'friends', 'draft', 'scheduled'] as $kind) {
                dpLive(dpUser($who), CommentThread::class, ['postId' => $secrets[$kind]->id])->assertForbidden();
            }

            // A page that was open while the entry was Public cannot replay its buttons once it turns Private or Friends.
            foreach ([Visibility::Private, Visibility::Friends] as $visibility) {
                $post = dpEntry(dpUser('ada'), Visibility::Public);
                $thread = dpLive(dpUser($who), CommentThread::class, ['postId' => $post->id])->set('body', 'let me in please');
                $post->forceFill(['visibility' => $visibility])->save();
                $thread->call('submit')->assertForbidden();
            }

            expect(Comment::count())->toBe($before);
        });
    }

    foreach ($everyone as $label => $who) {
        test("$label comments never reveal a private or friends entry", function () use ($who) {
            $secrets = dpSecrets();
            $note = DP_NOTE;
            $viewer = dpUser($who);

            // The writer sees her own comment; the public comment thread is on show for everyone as the control.
            dpAs($this, dpUser('ada'))->get(dpUrl($secrets['friends']))->assertOk()->assertSee($note);
            dpAs($this, $viewer)->get(dpUrl(dpSeeded('ada', 'public')))->assertOk()->assertSee('Grilled corn by the river sounds perfect');

            foreach (['/', '/u/ada', '/u/ada?tab=activity', '/u/grace?tab=activity'] as $page) {
                dpAs($this, $viewer)->get($page)->assertOk()->assertDontSee($note, false);
            }
            if ($who !== 'ada') {
                dpAs($this, $viewer)->get(dpUrl($secrets['private']))->assertNotFound();
                dpLive($viewer, CommentThread::class, ['postId' => $secrets['private']->id])->assertForbidden();
            }

            // The thread under the Friends entry opens for a friend, and for nobody else but the writer.
            if ($who === 'grace') {
                dpAs($this, $viewer)->get(dpUrl($secrets['friends']))->assertOk()->assertSee($note);
                dpLive($viewer, CommentThread::class, ['postId' => $secrets['friends']->id])->assertSee($note);
            } elseif ($who !== 'ada') {
                dpAs($this, $viewer)->get(dpUrl($secrets['friends']))->assertNotFound()->assertDontSee($note);
                dpLive($viewer, CommentThread::class, ['postId' => $secrets['friends']->id])->assertForbidden();
            }
        });
    }

    test('a signed-out visitor cannot write anything', function () {
        $post = dpSeeded('ada', 'public');
        $comment = Comment::where('post_id', $post->id)->orderBy('id')->first() ?? dpTalk($post, dpUser('grace'));
        $ada = dpUser('ada');
        $before = [Post::count(), Comment::count(), Follow::count(), Attachment::count(), $comment->fresh()->removed_at];

        $page = fn (string $class) => dpLive(null, $class, ['postId' => $post->id]);
        $page(CommentThread::class)->set('body', 'anonymous hello')->call('submit')->assertForbidden();
        $page(CommentThread::class)->call('remove', $comment->id)->assertForbidden();
        dpLive(null, FriendButton::class, ['userId' => $ada->id])->call('toggle')->assertRedirect(route('filament.member.auth.login'));

        dpLive(null, EntryEditor::class)->assertForbidden(); // Livewire::test skips the sign-in middleware: refused, never someone's rows
        dpLive(null, EntryEditor::class, ['postId' => $post->id])->assertForbidden();

        Auth::forgetGuards();
        foreach (['/dashboard', '/write', '/write/'.$post->id] as $page) {
            $this->get($page)->assertRedirect(route('filament.member.auth.login'));
        }

        expect([Post::count(), Comment::count(), Follow::count(), Attachment::count(), $comment->fresh()->removed_at])->toBe($before);

        // The control: the same actions do work once signed in.
        Livewire::actingAs(dpUser('grace'))->test(CommentThread::class, ['postId' => $post->id])->set('body', 'signed-in hello')->call('submit')->assertHasNoErrors();
        expect(Comment::count())->toBe($before[1] + 1);
    });

    foreach ($strangers as $label => $who) {
        test("nobody can edit, delete or impersonate someone else ($label)", function () use ($who) {
            $ada = dpUser('ada');
            $theirs = dpSeeded('ada', 'public');
            $body = $theirs->body_md;
            $before = Post::count();
            $actor = dpUser($who);

            $edit = route('write.edit', $theirs);
            if ($actor) {
                dpAs($this, $actor)->get($edit)->assertNotFound();
                // The editor refuses someone else's entry, for opening, saving and deleting alike, and its id cannot be swapped.
                dpLive($actor, EntryEditor::class, ['postId' => $theirs->id])->assertForbidden();
                $mine = dpLive($actor, EntryEditor::class, ['postId' => dpEntry($actor, Visibility::Public)->id]);
                expect(fn () => $mine->set('postId', $theirs->id))->toThrow(CannotUpdateLockedPropertyException::class);
                // ...while the writer's own entry does delete, so the check is not vacuous.
                $own = dpEntry($actor, Visibility::Public);
                dpLive($actor, EntryEditor::class, ['postId' => $own->id])->call('delete')->assertRedirect();
                expect(Post::find($own->id))->toBeNull();

                // The entry belongs to the person who sent it; there is no field to name another author.
                dpLive($actor, EntryEditor::class)->set('title', 'Forged on purpose')->set('body_md', 'Hello')->call('save', 'publish')->assertHasNoErrors();
                $forged = Post::where('title', 'Forged on purpose')->firstOrFail();
                expect($forged->author_id)->toBe($actor->id)->and($forged->author_id)->not->toBe($ada->id);
            } else {
                Auth::forgetGuards();
                $this->get($edit)->assertRedirect(route('filament.member.auth.login'));
                dpLive(null, EntryEditor::class, ['postId' => $theirs->id])->assertForbidden();
            }

            // A comment is written as the signed-in person; a reply cannot hook into another entry's thread.
            $other = dpEntry($ada, Visibility::Public);
            $elsewhere = dpTalk($other, $ada, 'a comment somewhere else');
            if ($actor) {
                dpLive($actor, CommentThread::class, ['postId' => $theirs->id])->set('replyTo', $elsewhere->id)->set('body', 'sneaky reply')->call('submit')->assertForbidden();
                expect(Comment::where('body_md', 'sneaky reply')->exists())->toBeFalse();
                dpLive($actor, CommentThread::class, ['postId' => $theirs->id])->set('body', 'my own words')->call('submit');
                expect(Comment::where('body_md', 'my own words')->value('author_id'))->toBe($actor->id);
            }
            // The entry the component is about cannot be swapped from the browser.
            expect(fn () => dpLive($actor, CommentThread::class, ['postId' => $theirs->id])->set('postId', $other->id))->toThrow(CannotUpdateLockedPropertyException::class);

            // The profile form only ever edits the signed-in person, whatever id is sent along.
            if ($actor) {
                Filament::setCurrentPanel('member');
                $bio = $ada->bio;
                dpLive($actor, EditProfile::class)->set('data.id', $ada->id)->set('data.bio', 'my own new bio')->call('save')->assertHasNoFormErrors();
                expect($actor->fresh()->bio)->toBe('my own new bio')->and($ada->fresh()->bio)->toBe($bio)->and($ada->fresh()->name)->toBe('Ada Okafor');
            }

            expect($theirs->fresh()->body_md)->toBe($body)->and(Post::find($theirs->id))->not->toBeNull()
                ->and(Post::count())->toBe($before + 1 + ($actor ? 2 : 0)); // the fresh entry made above, the actor's own kept one, and the forged-author one
        });
    }

    test('counters and flags cannot be set by hand', function () {
        $grace = dpUser('grace');
        $mine = dpSeeded('grace', 'public');

        foreach (['comment_count', 'author_id', 'slug'] as $column) {
            expect((new Post)->isFillable($column))->toBeFalse();
        }
        foreach (['is_admin', 'blocked_at'] as $column) {
            expect((new User)->isFillable($column))->toBeFalse();
        }

        Livewire::actingAs($grace)->test(EntryEditor::class)->set('title', 'Boost me')->set('body_md', 'Please')->call('save', 'publish');
        $boost = Post::where('title', 'Boost me')->firstOrFail();
        expect($boost->comment_count)->toBe(0)->and($boost->slug)->not->toBe('chosen-slug');

        Livewire::actingAs($grace)->test(EntryEditor::class, ['postId' => $mine->id])
            ->set('title', 'Line length, edited')->call('save', 'publish')->assertHasNoErrors();
        expect($mine->fresh()->title)->toBe('Line length, edited')
            ->and($mine->fresh()->comment_count)->toBe($mine->comment_count);

        Livewire::actingAs($grace)->test(EditProfile::class)->set('data.bio', 'flags bio')->set('data.is_admin', true)->set('data.blocked_at', now())->call('save')->assertHasNoFormErrors();
        expect($grace->fresh()->bio)->toBe('flags bio')->and($grace->fresh()->is_admin)->toBeFalse()->and($grace->fresh()->blocked_at)->toBeNull();
    });

    test('notifications and edit history are visible only to their owner', function () {
        [$ada, $grace] = [dpUser('ada'), dpUser('grace')];
        $private = dpSecrets()['private'];

        // 1. Each thing is there for its owner.
        Livewire::actingAs($ada)->test(DatabaseNotifications::class)->set('isOpen', true)->assertSee('commented on your entry');
        Livewire::actingAs($grace)->test(DatabaseNotifications::class)->set('isOpen', true)->assertSee('replied to your comment');
        Livewire::actingAs($ada)->test(EntryEditor::class, ['postId' => $private->id])->assertOk();
        expect($private->revisions)->toHaveCount(1);

        // 2. Nobody else gets them.
        foreach (['grace', 'admin', null] as $who) {
            if ($who === null) {
                dpAs($this, null)->get(route('write.edit', $private))->assertRedirect(route('filament.member.auth.login'));

                continue;
            }
            dpAs($this, dpUser($who))->get(route('write.edit', $private))->assertNotFound();
            dpLive(dpUser($who), DatabaseNotifications::class)->set('isOpen', true)->assertDontSee('commented on your entry');
        }
        dpLive(dpUser('admin'), DatabaseNotifications::class)->set('isOpen', true)->assertDontSee('replied to your comment');
        dpLive(dpUser('ada'), DatabaseNotifications::class)->set('isOpen', true)->assertDontSee('replied to your comment');
    });

    test('pictures can only be uploaded into your own folder', function () {
        Storage::fake('local');
        Storage::fake(FileUploadConfiguration::disk());
        [$ada, $grace] = [dpUser('ada'), dpUser('grace')];

        $upload = fn (User $who, UploadedFile $file) => dpLive($who, EntryEditor::class)->set('picture', $file);

        $editor = $upload($grace, UploadedFile::fake()->image('mine.png'))->assertHasNoErrors();
        $row = Attachment::firstOrFail();
        expect($row->path)->toStartWith('media/'.$grace->id.'/')->and($row->owner_id)->toBe($grace->id);
        Storage::disk('local')->assertExists($row->path);
        expect(Storage::disk('local')->allFiles('media/'.$ada->id))->toBe([]);

        foreach ([UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
            UploadedFile::fake()->createWithContent('x.html', '<script>1</script>')] as $bad) {
            $upload($grace, $bad)->assertHasErrors(['picture']);
        }

        dpLive(null, EntryEditor::class)->assertForbidden();
        expect(Attachment::count())->toBe(1)->and(count(Storage::disk('local')->allFiles('media')))->toBe(1);
    });

    test('a comment can only be removed by its author, the entry\'s writer or an admin on a public entry', function () {
        [$ada, $grace] = [dpUser('ada'), dpUser('grace')];
        $eve = User::factory()->create();
        $post = dpSeeded('ada', 'public'); // Ada's public entry with Grace's comment and her reply
        $gone = fn (Comment $c) => $c->fresh()->removed_at !== null;
        $removeAs = fn (?User $u, Post $p, Comment $c) => dpLive($u, CommentThread::class, ['postId' => $p->id])->call('remove', $c->id);

        $theirs = Comment::where('author_id', $grace->id)->where('post_id', $post->id)->firstOrFail();
        $reply = Comment::where('author_id', $ada->id)->where('post_id', $post->id)->firstOrFail();

        $removeAs(null, $post, $theirs)->assertForbidden();
        $removeAs($eve, $post, $theirs)->assertForbidden();
        $removeAs($eve, $post, $reply)->assertForbidden();
        $removeAs($grace, $post, $reply)->assertForbidden();
        expect($gone($theirs))->toBeFalse()->and($gone($reply))->toBeFalse();

        $removeAs($ada, $post, $reply)->assertOk();
        expect($gone($reply))->toBeTrue();
        $removeAs($ada, $post, $theirs)->assertOk();
        expect($gone($theirs))->toBeTrue();
        $mine = dpTalk($post, $grace, 'Grace removes her own words');
        $removeAs($grace, $post, $mine)->assertOk();
        expect($gone($mine))->toBeTrue();
        dpAs($this, null)->get(dpUrl($post))->assertDontSee('Grace removes her own words');

        // An admin may remove on a Public entry...
        $admin = dpUser('admin');
        $publicRemark = dpTalk($post, $eve, 'Needs a moderator');
        $removeAs($admin, $post, $publicRemark)->assertOk();
        expect($gone($publicRemark))->toBeTrue();

        // ...but never reaches a Private, Friends, draft or scheduled entry: the page cannot even open, and a page that
        // was open while the entry was still Public cannot replay "remove" after it was hidden.
        $makeHidden = [
            'private' => fn (Post $p) => $p->forceFill(['visibility' => Visibility::Private])->save(),
            'friends' => fn (Post $p) => $p->forceFill(['visibility' => Visibility::Friends])->save(),
            'draft' => fn (Post $p) => $p->forceFill(['status' => PostStatus::Draft])->save(),
            'scheduled' => fn (Post $p) => $p->forceFill(['published_at' => now()->addWeek()])->save(),
        ];
        foreach ($makeHidden as $kind => $hide) {
            $secret = dpSecrets()[$kind];
            $inside = dpTalk($secret, $ada, 'Ada talking to herself');
            // Grace is Ada's friend, so she is a stranger only to the non-Friends kinds.
            foreach ([$admin, $kind === 'friends' ? $eve : $grace, null] as $actor) {
                dpLive($actor, CommentThread::class, ['postId' => $secret->id])->assertForbidden();
                $live = dpEntry($ada, Visibility::Public);
                $talk = dpTalk($live, $ada, 'Ada, soon to be hidden');
                $page = dpLive($actor, CommentThread::class, ['postId' => $live->id]);
                $hide($live);
                $page->call('remove', $talk->id)->assertForbidden();
                expect($gone($talk))->toBeFalse()->and($gone($inside))->toBeFalse();
            }
            $removeAs($ada, $secret, $inside)->assertOk(); // the writer can
            expect($gone($inside))->toBeTrue();
        }
    });
});
