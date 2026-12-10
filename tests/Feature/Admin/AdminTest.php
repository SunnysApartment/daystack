<?php

use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Filament\Admin\Resources\Comments\CommentResource as AdminCommentResource;
use App\Filament\Admin\Resources\Comments\Pages\ListComments;
use App\Filament\Admin\Resources\Posts\Pages\ListPosts;
use App\Filament\Admin\Resources\Posts\Pages\ViewPost;
use App\Filament\Admin\Resources\Posts\PostResource as AdminPostResource;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Member\Pages\Auth\EditProfile;
use App\Filament\Member\Pages\Auth\Register;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->withoutVite();
});

function adminUser(array $state = []): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_admin' => true] + $state)->save();

    return $user;
}

function livePost(?User $author = null, array $attrs = []): Post
{
    return Post::factory()->create($attrs + ['author_id' => ($author ?? User::factory()->create())->id]);
}

it('lets only admins into /admin', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
    $this->actingAs(User::factory()->create())->get(AdminPostResource::getUrl('index'))->assertForbidden();
    $this->actingAs(adminUser(['blocked_at' => now()]))->get('/admin')->assertForbidden();
    $this->actingAs(adminUser())->get('/admin')->assertOk();
    foreach (['users', 'posts', 'comments'] as $page) {
        $this->actingAs(adminUser())->get("/admin/$page")->assertOk();
    }
});

it('has only the users, entries and comments pages', function () {
    $resources = collect(Filament::getPanel('admin')->getResources());
    expect($resources->map(fn ($r) => class_basename($r))->sort()->values()->all())
        ->toBe(['CommentResource', 'PostResource', 'UserResource']);
    expect($resources->every(fn ($r) => $r::canGloballySearch() === false))->toBeTrue();
});

it('makes admins only from the console', function () {
    $user = User::factory()->create(['username' => 'ada']);

    $this->artisan('daystack:make-admin', ['username' => 'Ada'])->expectsOutputToContain('ada is now an admin')->assertExitCode(0);
    expect($user->fresh()->is_admin)->toBeTrue();

    $this->artisan('daystack:make-admin', ['username' => 'ada', '--revoke' => true])->assertExitCode(0);
    expect($user->fresh()->is_admin)->toBeFalse();

    $this->artisan('daystack:make-admin', ['username' => 'nobody'])->expectsOutputToContain('No account with the username "nobody"')->assertExitCode(1);

    // A forged is_admin through the register and profile forms changes nothing.
    Filament::setCurrentPanel('member');
    Livewire::test(Register::class)->fillForm([
        'name' => 'Eve', 'username' => 'eve', 'email' => 'eve@daystack.test', 'password' => 'password-123', 'passwordConfirmation' => 'password-123', 'timezone' => 'UTC',
    ])->set('data.is_admin', true)->call('register');
    expect(User::where('username', 'eve')->value('is_admin'))->toBeFalsy();

    Livewire::actingAs($user)->test(EditProfile::class)->set('data.is_admin', true)->call('save');
    expect($user->fresh()->is_admin)->toBeFalse();

    expect(User::make(['is_admin' => true, 'blocked_at' => now()])->is_admin)->toBeFalsy();
    $forms = collect(File::allFiles(app_path('Filament')))->filter(fn ($f) => preg_match("/(Toggle|Checkbox|Select|TextInput|Hidden|Radio|ToggleButtons)::make\('is_admin'/", $f->getContents()));
    expect($forms)->toHaveCount(0);
});

it('blocks and unblocks an account, hiding its posts and comments', function () {
    $admin = adminUser();
    $target = User::factory()->create();
    $post = livePost($target);
    $other = livePost();
    $comment = Comment::factory()->create(['post_id' => $other->id, 'author_id' => $target->id]);
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => $target->id, 'payload' => '', 'last_activity' => time()]);
    config(['session.driver' => 'database']);

    Livewire::actingAs($admin)->test(ListUsers::class)->callTableAction('block', $target);

    expect($target->fresh()->blocked_at)->not->toBeNull();
    expect(DB::table('sessions')->where('user_id', $target->id)->count())->toBe(0);
    expect(Post::listable()->pluck('id')->all())->toBe([$other->id]);
    expect(Comment::visibleTo(null)->whereKey($comment->id)->exists())->toBeFalse();

    // Their existing session is refused on the next request, on the blog panel and the admin panel.
    $this->actingAs($target->fresh())->get('/dashboard')->assertForbidden();
    Filament::setCurrentPanel('admin');

    Livewire::actingAs($admin)->test(ListUsers::class)->callTableAction('unblock', $target);
    expect($target->fresh()->blocked_at)->toBeNull();
    expect(Post::listable()->count())->toBe(2);
});

it('never blocks yourself or another admin', function () {
    $admin = adminUser();
    $peer = adminUser();

    Livewire::actingAs($admin)->test(ListUsers::class)
        ->assertTableActionHidden('block', $admin)
        ->assertTableActionHidden('block', $peer)
        ->assertTableActionVisible('block', User::factory()->create());
    expect($admin->fresh()->blocked_at)->toBeNull();
});

it('lists users with their name and email', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'email' => 'ada@daystack.test']);

    Livewire::actingAs(adminUser())->test(ListUsers::class)->assertSee('Ada Lovelace')->assertSee('ada@daystack.test');
});

it('never shows or opens private posts, drafts, scheduled posts or journals', function () {
    $this->seed(DemoSeeder::class);
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    // Every seeded entry that is not a live Public one: Private, Friends, the drafts and the scheduled entry.
    $hidden = Post::where(fn ($q) => $q->where('visibility', '!=', 'public')->orWhere('status', 'draft')->orWhere('published_at', '>', now()))
        ->orderBy('id')->get();
    expect($hidden->count())->toBe(12);

    $this->actingAs($admin)->get(AdminPostResource::getUrl('index'))->assertOk()->assertSee('Friday lunch with the whole family')
        ->assertDontSee('Letter to Samir')->assertDontSee('For my birthday');
    foreach ($hidden as $post) {
        $this->actingAs($admin)->get(AdminPostResource::getUrl('view', ['record' => $post]))->assertNotFound();
    }
    Livewire::actingAs($admin)->test(ListPosts::class)->assertCanNotSeeTableRecords($hidden);

    foreach ([
        livePost(null, ['visibility' => Visibility::Private]),
        livePost(null, ['visibility' => Visibility::Friends]),
        livePost(null, ['status' => PostStatus::Draft, 'published_at' => null]),
        livePost(null, ['published_at' => now()->addDay()]),
    ] as $hidden) {
        $this->actingAs($admin)->get(AdminPostResource::getUrl('view', ['record' => $hidden]))->assertNotFound();
        Livewire::actingAs($admin)->test(ListPosts::class)->assertCanNotSeeTableRecords([$hidden]);
    }
});

it('moderates public posts of any author, blocked ones included, never friends posts, read-only and sanitised', function () {
    $admin = adminUser();
    $writer = User::factory()->create();
    $blocked = User::factory()->create();
    $blocked->forceFill(['blocked_at' => now()])->save();
    $public = livePost(User::factory()->create());
    $posts = [livePost($writer), livePost($blocked), $public];
    $friends = livePost($writer, ['visibility' => Visibility::Friends]);

    Livewire::actingAs($admin)->test(ListPosts::class)->assertCanSeeTableRecords($posts)->assertCanNotSeeTableRecords([$friends]);
    $this->actingAs($admin)->get(AdminPostResource::getUrl('view', ['record' => $friends]))->assertNotFound();

    $evil = livePost(null, ['body_md' => "Hello <script>alert(1)</script> [x](javascript:alert(2))\n\n**bold**"]);
    $this->actingAs($admin)->get(AdminPostResource::getUrl('view', ['record' => $evil]))->assertOk()
        ->assertDontSee('<script>alert(1)', false)->assertDontSee('javascript:alert', false)->assertSee('<strong>bold</strong>', false);
    expect(AdminPostResource::canEdit($evil))->toBeFalse();

    Livewire::actingAs($admin)->test(ListPosts::class)->callTableAction('delete', $blocked->posts()->first());
    expect(Post::count())->toBe(4);

    Livewire::actingAs($admin)->test(ViewPost::class, ['record' => $public->getRouteKey()])->callAction('delete');
    expect(Post::find($public->id))->toBeNull();
});

it('refuses deletes from non-admins', function () {
    $post = livePost();
    expect(User::factory()->create()->can('remove', $post))->toBeFalse();
    Livewire::actingAs(User::factory()->create())->test(ListPosts::class)->assertForbidden();
});

it('removes comments on moderatable posts only, keeping the thread', function () {
    $admin = adminUser();
    $blocked = User::factory()->create();
    $blocked->forceFill(['blocked_at' => now()])->save();
    $post = livePost($blocked);
    $parent = Comment::factory()->create(['post_id' => $post->id]);
    $reply = Comment::factory()->create(['post_id' => $post->id, 'parent_id' => $parent->id]);
    $hidden = Comment::factory()->create(['post_id' => livePost(null, ['visibility' => Visibility::Private])->id]);

    Livewire::actingAs($admin)->test(ListComments::class)
        ->assertCanSeeTableRecords([$parent, $reply])->assertCanNotSeeTableRecords([$hidden])
        ->callTableAction('remove', $parent)->assertTableActionHidden('remove', $parent);

    expect($parent->fresh()->removed_at)->not->toBeNull();
    expect(Comment::find($reply->id))->not->toBeNull();
    expect(AdminCommentResource::getEloquentQuery()->whereKey($hidden->id)->exists())->toBeFalse();
    expect($admin->can('remove', $hidden))->toBeFalse();
});

it('refuses the Block action on a peer admin and on yourself', function () {
    $admin = adminUser();
    $peer = adminUser();

    foreach ([$peer, $admin] as $target) {
        try {
            Livewire::actingAs($admin)->test(ListUsers::class)->callTableAction('block', $target);
        } catch (Throwable) {
        }
        expect($target->fresh()->blocked_at)->toBeNull();
    }
});

test('the admin lists and removes only live public entries', function () {
    $ada = User::factory()->create();
    $public = livePost($ada, ['visibility' => Visibility::Public]);
    $friends = livePost($ada, ['visibility' => Visibility::Friends]);
    $private = livePost($ada, ['visibility' => Visibility::Private]);
    $admin = adminUser();

    Livewire::actingAs($admin)->test(ListPosts::class)
        ->assertCanSeeTableRecords([$public])->assertCanNotSeeTableRecords([$friends, $private])
        ->callTableAction('delete', $public);

    expect(Post::find($public->id))->toBeNull()->and(Post::find($friends->id))->not->toBeNull();
    $this->actingAs($admin)->get(AdminPostResource::getUrl('view', ['record' => $friends]))->assertNotFound();
    $this->actingAs($admin)->get(AdminPostResource::getUrl('view', ['record' => $private]))->assertNotFound();
});

test('the admin sees comments only on public entries', function () {
    $ada = User::factory()->create();
    $onPublic = Comment::factory()->create(['post_id' => livePost($ada)->id]);
    $onFriends = Comment::factory()->create(['post_id' => livePost($ada, ['visibility' => Visibility::Friends])->id]);
    $onPrivate = Comment::factory()->create(['post_id' => livePost($ada, ['visibility' => Visibility::Private])->id]);

    Livewire::actingAs(adminUser())->test(ListComments::class)
        ->assertCanSeeTableRecords([$onPublic])->assertCanNotSeeTableRecords([$onFriends, $onPrivate]);
});

test('if an entry turns friends-only it leaves the admin view', function () {
    $post = livePost();
    $comment = Comment::factory()->create(['post_id' => $post->id]);
    $admin = adminUser();

    Livewire::actingAs($admin)->test(ListPosts::class)->assertCanSeeTableRecords([$post]);
    Livewire::actingAs($admin)->test(ListComments::class)->assertCanSeeTableRecords([$comment]);

    $post->update(['visibility' => Visibility::Friends]);

    Livewire::actingAs($admin)->test(ListPosts::class)->assertCanNotSeeTableRecords([$post]);
    Livewire::actingAs($admin)->test(ListComments::class)->assertCanNotSeeTableRecords([$comment]);
    $this->actingAs($admin)->get(AdminPostResource::getUrl('view', ['record' => $post]))->assertNotFound();
});

test('the admin never sees tasks', function () {
    $this->seed(DemoSeeder::class);
    $bodies = \App\Models\Task::pluck('body');
    expect($bodies)->not->toBeEmpty();
    $admin = adminUser();

    foreach (['/admin', '/admin/users', '/admin/posts', '/admin/comments'] as $page) {
        $html = $this->actingAs($admin)->get($page)->assertOk()->getContent();
        foreach ($bodies as $body) {
            expect($html)->not->toContain(e($body));
        }
    }
    expect(collect(Filament::getPanel('admin')->getResources())->map(fn ($r) => $r::getModel())->all())->not->toContain(\App\Models\Task::class);
});

test('robots.txt allows journals and blocks private areas', function () {
    $response = $this->get('/robots.txt')->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('text/plain');
    $body = $response->getContent();

    foreach (['/dashboard', '/admin', '/write', '/tasks', '/friends'] as $path) {
        expect($body)->toContain("Disallow: $path");
    }
    expect($body)->toContain('User-agent: *')->not->toContain('Disallow: /u')->not->toContain('Disallow: /'."\n");
});

