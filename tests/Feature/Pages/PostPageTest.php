<?php

use App\Livewire\CommentThread;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Support\Markdown;
use Database\Seeders\DemoSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->withoutVite());

/** A seeded entry by writer and kind (public, friends, private, draft or scheduled): the oldest one by id. */
function demoPost(string $username, string $kind): Post
{
    $q = Post::whereHas('author', fn ($a) => $a->where('username', $username))->orderBy('id');
    match ($kind) {
        'draft' => $q->where('status', 'draft'),
        'scheduled' => $q->where('status', 'published')->where('published_at', '>', now()),
        default => $q->live()->where('visibility', $kind),
    };

    return $q->firstOrFail();
}

function postUrl(Post $post): string
{
    return "/u/{$post->author->username}/{$post->slug}";
}

function someone(array $state = []): User
{
    $user = User::factory()->create();
    $user->forceFill($state)->save();

    return $user;
}

function talk(Post $post, User $by, string $body = 'A fine comment', ?Comment $parent = null): Comment
{
    $c = new Comment(['post_id' => $post->id, 'parent_id' => $parent?->id, 'body_md' => $body]);
    $c->author_id = $by->id;
    $c->save();

    return $c;
}

it('renders the post with highlighted code and comments', function () {
    $this->seed(DemoSeeder::class);
    $post = Post::factory()->for(User::firstWhere('username', 'ada'), 'author')->create(['title' => 'Notes with code',
        'body_md' => "Use `at time zone`.\n\n```sql\nselect count(*) from orders;\n```\n\n| Clause | Applies to |\n| --- | --- |\n| using | reads |"]);

    $this->get(postUrl($post))->assertOk()
        ->assertSee('<title>Notes with code | Daystack</title>', false)
        ->assertSee('<pre data-lang="sql"', false)->assertSee('hl-keyword', false)
        ->assertSee('<table>', false)->assertSee('<code>at time zone</code>', false)
        ->assertSee('Ada Okafor')
        ->assertDontSee('Could not sleep again')
        ->assertDontSee('<meta name="robots"', false);

    $corniche = demoPost('ada', 'public'); // untitled: the page is titled by its date
    $this->get(postUrl($corniche))->assertOk()
        ->assertSee('<title>'.$corniche->displayTitle().' | Daystack</title>', false)
        ->assertSee('Grilled corn by the river sounds perfect')->assertSee('Come in April and I will walk you along the whole Corniche');
});

it('puts description, Open Graph and Twitter tags in the head', function () {
    $this->seed(DemoSeeder::class);
    $post = demoPost('grace', 'public'); // titled

    $this->get(postUrl($post))->assertOk()
        ->assertSee('<meta name="description" content="'.e($post->excerpt).'">', false)
        ->assertSee('<meta property="og:type" content="article">', false)
        ->assertSee('<meta property="og:title" content="'.e($post->title).'">', false)
        ->assertSee('<meta property="article:published_time" content="'.$post->published_at->toIso8601String().'">', false)
        ->assertSee('<meta property="article:modified_time"', false)
        ->assertSee('<meta property="article:author" content="'.route('profile', 'grace').'">', false)
        ->assertSee('<meta name="twitter:card" content="summary">', false)
        ->assertSee('<link rel="canonical" href="'.route('post.show', ['grace', $post->slug]).'">', false);
});

it('returns a real 404 for private, draft, scheduled and missing posts', function () {
    $this->seed(DemoSeeder::class);
    $grace = User::firstWhere('username', 'grace');
    foreach (['private', 'draft', 'scheduled'] as $kind) {
        $post = demoPost('ada', $kind);
        $this->actingAs($grace)->get("/u/ada/{$post->slug}")->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->get("/u/ada/{$post->slug}")->assertNotFound();
    }
    $this->actingAs($grace)->get('/u/ada/no-such-post')->assertNotFound();
    // the real slug under the wrong author is also missing
    $this->get('/u/grace/'.demoPost('ada', 'public')->slug)->assertNotFound();
    // the author can still read their own private post
    $this->actingAs(User::firstWhere('username', 'ada'))->get(postUrl(demoPost('ada', 'private')))->assertOk()->assertSee('Could not sleep again');
});

it('opens the friends post and its comments for a friend, marked noindex, and 404s for a visitor', function () {
    $this->seed(DemoSeeder::class);
    $post = demoPost('ada', 'friends');

    $this->actingAs(User::firstWhere('username', 'grace'))->get(postUrl($post))->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('Interview on Thursday for the library job')->assertSee('Note to self: iron the blue shirt on Wednesday night.');
    auth()->logout();
    $this->get(postUrl($post))->assertNotFound()->assertDontSee('Interview on Thursday');
});

it('strips scripts, event handlers and javascript links from posts and comments', function () {
    $html = Markdown::toHtml("<script>x()</script>\n<img src=x onerror=alert(1)>\n[a](javascript:alert(1))");
    expect($html)->not->toContain('<script')->not->toContain('onerror')->not->toContain('javascript:');

    $html = Markdown::toHtml('[a](javascript:alert(1)) [b](JaVaScRiPt:x) <b onclick=x>hi</b> ![i](data:text/html,x)');
    expect($html)->not->toContain('javascript:')->not->toContain('JaVaScRiPt')->not->toContain('onclick')->not->toContain('data:');

    // in a rendered comment too
    $post = Post::factory()->create();
    talk($post, someone(), "<script>alert(1)</script>\n\n[x](javascript:alert(1)) **fine**");
    $this->get(postUrl($post))->assertOk()->assertDontSee('<script>alert', false)->assertDontSee('javascript:', false)->assertSee('<strong>fine</strong>', false);
});

it('shows removed comments as removed, without their text, and keeps replies in place', function () {
    $post = Post::factory()->create();
    $gone = talk($post, $author = someone(), 'SECRET WORDS');
    talk($post, someone(), 'a surviving reply', $gone);
    $gone->forceFill(['removed_at' => now()])->save();

    $this->get(postUrl($post))->assertOk()->assertSee('comment removed')->assertDontSee('SECRET WORDS')->assertSee('a surviving reply');
});

it('hides comments of a blocked account in the thread', function () {
    $post = Post::factory()->create();
    talk($post, someone(['blocked_at' => now()]), 'from a blocked account');
    talk($post, someone(), 'from a normal account');

    $this->get(postUrl($post))->assertOk()->assertDontSee('from a blocked account')->assertSee('from a normal account');
});

it('refuses comments on a post id the visitor cannot open', function () {
    $this->seed(DemoSeeder::class);
    $private = demoPost('ada', 'private');
    $grace = User::firstWhere('username', 'grace');
    $comments = Comment::count();

    Livewire::actingAs($grace)->test(CommentThread::class, ['postId' => $private->id])->assertForbidden();

    // a post that is openable when mounted, then hidden: every action re-loads and refuses
    $post = Post::factory()->create();
    $writer = Livewire::actingAs($grace)->test(CommentThread::class, ['postId' => $post->id])->set('body', 'sneaky comment');
    $post->update(['visibility' => 'private']);
    $writer->call('submit')->assertForbidden();

    expect(Comment::count())->toBe($comments);
});

it('locks the post id property of the comment thread', function () {
    $post = Post::factory()->create();
    expect(fn () => Livewire::actingAs(someone())->test(CommentThread::class, ['postId' => $post->id])->set('postId', $post->id + 1))
        ->toThrow('Cannot update locked property');
});

it('refuses every write from a signed-out visitor', function () {
    $post = Post::factory()->create();
    $parent = talk($post, someone());
    $comments = Comment::count();

    Livewire::test(CommentThread::class, ['postId' => $post->id])->set('body', 'anonymous words')->call('submit')->assertForbidden();
    Livewire::test(CommentThread::class, ['postId' => $post->id])->call('remove', $parent->id)->assertForbidden();

    expect(Comment::count())->toBe($comments)
        ->and($parent->fresh()->removed_at)->toBeNull();
    $this->get(postUrl($post))->assertOk()->assertSee('Sign in to');
});

it('needs a verified email for comments when the setting is on', function () {
    config(['daystack.require_verified_email' => true]);
    $post = Post::factory()->create();
    $unverified = someone(['email_verified_at' => null]);

    Livewire::actingAs($unverified)->test(CommentThread::class, ['postId' => $post->id])->set('body', 'hello there')->call('submit')->assertForbidden();
    expect(Comment::count())->toBe(0);

    Livewire::actingAs(someone(['email_verified_at' => now()]))->test(CommentThread::class, ['postId' => $post->id])->set('body', 'hello there')->call('submit')->assertOk();
    expect(Comment::count())->toBe(1);
});

it('refuses a blocked account', function () {
    $post = Post::factory()->create();
    $blocked = someone(['blocked_at' => now()]);
    Livewire::actingAs($blocked)->test(CommentThread::class, ['postId' => $post->id])->set('body', 'hello there')->call('submit')->assertForbidden();
    expect(Comment::count())->toBe(0);
});

it('posts a comment and a reply, 2 to 10 000 characters', function () {
    $post = Post::factory()->create();
    $me = someone();
    $t = Livewire::actingAs($me)->test(CommentThread::class, ['postId' => $post->id]);

    $t->set('body', 'x')->call('submit')->assertHasErrors('body');
    $t->set('body', str_repeat('x', 10001))->call('submit')->assertHasErrors('body');
    expect(Comment::count())->toBe(0);

    $t->set('body', 'First **comment**')->call('submit')->assertHasNoErrors()->assertDispatched('sound', name: 'comment')->assertSet('body', '');
    $first = Comment::sole();
    expect($first->author_id)->toBe($me->id)->and($post->fresh()->comment_count)->toBe(1);

    $t->call('startReply', $first->id)->set('body', 'A reply')->call('submit')->assertHasNoErrors()->assertSet('replyTo', null);
    expect(Comment::where('parent_id', $first->id)->count())->toBe(1);
    $t->assertSeeHtml('<strong>comment</strong>');
    $t->set('body', str_repeat('x', 10000))->call('submit')->assertHasNoErrors();
});

it('refuses a reply to a forged parent id', function () {
    $post = Post::factory()->create();
    $elsewhere = talk(Post::factory()->create(), someone());
    $private = talk($pp = Post::factory()->create(), $author = someone());
    $pp->update(['visibility' => 'private']);
    $me = someone();
    $before = Comment::count();

    foreach ([$elsewhere->id, $private->id, 99999] as $id) {
        Livewire::actingAs($me)->test(CommentThread::class, ['postId' => $post->id])
            ->set('replyTo', $id)->set('body', 'forged reply')->call('submit')->assertForbidden();
    }
    expect(Comment::count())->toBe($before);
});

it('lets only the allowed people remove a comment', function () {
    $author = someone();
    $post = Post::factory()->create();
    $comment = talk($post, $commenter = someone());
    $stranger = someone();
    $admin = someone(['is_admin' => true]);

    Livewire::actingAs($stranger)->test(CommentThread::class, ['postId' => $post->id])->call('remove', $comment->id)->assertForbidden();
    expect($comment->fresh()->removed_at)->toBeNull();

    foreach ([$commenter, $post->author, $admin] as $who) {
        $c = talk($post, $commenter);
        Livewire::actingAs($who)->test(CommentThread::class, ['postId' => $post->id])->call('remove', $c->id)->assertDispatched('sound');
        expect($c->fresh()->removed_at)->not->toBeNull();
    }

    // a comment id from another post is refused
    $other = talk(Post::factory()->create(), $commenter);
    Livewire::actingAs($commenter)->test(CommentThread::class, ['postId' => $post->id])->call('remove', $other->id)->assertForbidden();
    expect($other->fresh()->removed_at)->toBeNull();
});

const HOSTILE_FENCE = "```php\n{:a:{:b:\"><img src=x onerror=alert(1)><script>alert(2)</script>:}:} {+{-\"><img src=x onerror=alert(1)><script>alert(2)</script>-}+}\n```";

it('renders tempest injection markers safely and never breaks the page', function () {
    $html = Markdown::toHtml(HOSTILE_FENCE);
    expect($html)->not->toContain('<script')->not->toContain('<img'); // an "onerror=" left as escaped text is harmless

    $post = Post::factory()->create(['body_md' => HOSTILE_FENCE]); // saving builds the excerpt
    talk($post, someone(), HOSTILE_FENCE);
    $this->get(postUrl($post))->assertOk()->assertDontSee('<script>alert', false)->assertDontSee('<img src=x', false);
});

it('renders plain and highlighted fences without any highlighter marker taking effect', function () {
    $markers = '{:evil:x:} {:class:evil:} {~b~} {*s*} {_e_} {+a+} {-d-}';
    foreach (['', 'foo', 'txt', 'text', 'php', 'sql'] as $lang) {
        $html = Markdown::toHtml("```$lang\n$markers\n```");
        foreach (['class="evil"', 'class="class"', 'hl-blur', 'hl-addition', 'hl-deletion', 'hl-strong', 'hl-em', 'display: none', '<script'] as $bad) {
            expect($html)->not->toContain($bad, "fence '$lang' contains $bad");
        }
        if (in_array($lang, ['', 'foo', 'txt', 'text'], true)) {
            expect($html)->toContain('{:class:evil:}')->toContain('{~b~}')->toContain('<pre><code>');
        }
    }
});

it('keeps the text of inline code that starts with a brace', function () {
    $html = Markdown::toHtml('Use `{id}` and `{slug}/edit` and `plain`');
    expect($html)->toContain('<code>{id}</code>')->toContain('<code>{slug}/edit</code>')->toContain('<code>plain</code>');
});

it('lets the author open their own draft, and nobody else', function () {
    $author = someone();
    $draft = Post::factory()->create(['author_id' => $author->id, 'status' => 'draft', 'published_at' => null, 'title' => 'My unfinished thoughts']);

    $this->actingAs($author)->get(postUrl($draft))->assertOk()->assertSee('Draft — not published')->assertSee('My unfinished thoughts')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    $this->actingAs(someone())->get(postUrl($draft))->assertNotFound();
});

it('stops replies at the depth the Reply button stops at', function () {
    $post = Post::factory()->create();
    $me = someone();
    $c = talk($post, $me);
    for ($i = 1; $i < CommentThread::MAX_DEPTH; $i++) {
        $c = talk($post, $me, 'deeper', $c); // depth i+1
    }
    expect(Comment::count())->toBe(CommentThread::MAX_DEPTH);
    Livewire::actingAs($me)->test(CommentThread::class, ['postId' => $post->id])
        ->call('startReply', $c->id)->set('body', 'too deep')->call('submit')->assertHasErrors('body');
    expect(Comment::count())->toBe(CommentThread::MAX_DEPTH);
});

it('tells a blocked account neutrally instead of asking for email verification', function () {
    $post = Post::factory()->create();
    $blocked = someone(['blocked_at' => now()]);
    Livewire::actingAs($blocked)->test(CommentThread::class, ['postId' => $post->id])->assertSee("You can't do that with this account.")->assertDontSee('Verify your email');
});

it('survives invalid UTF-8', function () {
    $html = Markdown::toHtml("bad \xC3\x28 bytes\n\n```\n\xC3\x28\n```");
    expect($html)->toContain('bad')->and(mb_check_encoding($html, 'UTF-8'))->toBeTrue();
});
