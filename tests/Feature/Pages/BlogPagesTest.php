<?php

use App\Enums\Visibility;
use App\Livewire\FriendButton;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DemoSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->withoutVite());

function blogger(array $state = []): User
{
    $user = User::factory()->create();
    $user->forceFill($state)->save();

    return $user;
}

function entry(User $author, string $title, string $at = 'now', array $attrs = []): Post
{
    return Post::factory()->create($attrs + ['author_id' => $author->id, 'title' => $title, 'published_at' => Carbon::parse($at, 'UTC')]);
}

it('shows the welcome page with newest public posts to visitors', function () {
    $ann = blogger();
    entry($ann, 'Fresh public post');
    entry($ann, 'Hidden friends post', 'now', ['visibility' => Visibility::Friends]);
    entry($ann, 'Hidden private post', 'now', ['visibility' => Visibility::Private]);

    $this->get('/')->assertOk()
        ->assertSee('Write about your day')
        ->assertSee('Fresh public post')->assertSee('Sign in')->assertSee('Sounds off')
        ->assertDontSee('Hidden friends post')->assertDontSee('Hidden private post');
});

it('shows Ada\'s journal with date headers, comment links and the sidebar', function () {
    $this->seed(DemoSeeder::class);

    $this->get('/u/ada')->assertOk()
        ->assertSee('comments')->assertSee('Calendar')->assertSee('Archives')->assertSee('Sounds off')
        ->assertSee(now('Africa/Cairo')->format('l, F j, Y'))
        ->assertSee('I walked home along the Corniche')
        ->assertDontSee('Could not sleep again')->assertDontSee('Interview on Thursday');
});

it('opens /u/ADA as ada', function () {
    blogger(['username' => 'ada', 'name' => 'Ada Okafor']);

    $this->get('/u/ADA')->assertOk()->assertSee('Ada Okafor');
});

it('filters the blog by month and by day in the author\'s timezone', function () {
    $ann = blogger(['username' => 'ann', 'timezone' => 'Asia/Tokyo']);
    entry($ann, 'Late November UTC', '2026-11-30 16:00:00'); // 01:00 on Dec 1 in Tokyo
    entry($ann, 'Early November', '2026-11-05 10:00:00');
    entry($ann, 'December fifth', '2026-12-05 03:00:00');

    $this->get('/u/ann?month=2026-12')->assertOk()
        ->assertSee('Late November UTC')->assertSee('December fifth')->assertDontSee('Early November');
    $this->get('/u/ann?day=2026-12-01')->assertOk()
        ->assertSee('Late November UTC')->assertDontSee('December fifth')->assertDontSee('Early November');
    $this->get('/u/ann?day=nonsense')->assertOk()->assertSee('Early November');
});

it('adds and removes a friend from the sidebar, and refuses yourself, blocked accounts and guests', function () {
    $me = blogger();
    $ann = blogger(['username' => 'ann']);

    Livewire::test(FriendButton::class, ['userId' => $ann->id])->call('toggle')->assertRedirect(route('filament.member.auth.login'));
    expect($ann->friendedBy()->count())->toBe(0);

    $this->actingAs($me)->get('/u/ann')->assertOk()->assertSee('Add friend');

    Livewire::actingAs($me)->test(FriendButton::class, ['userId' => $ann->id])
        ->call('toggle')->assertDispatched('sound', name: 'like')->assertSee('Remove friend');
    expect($ann->friendedBy()->pluck('users.id')->all())->toBe([$me->id]);

    Livewire::actingAs($me)->test(FriendButton::class, ['userId' => $ann->id])->call('toggle')
        ->assertDispatched('sound', name: 'click')->assertSee('Add friend');
    expect($ann->friendedBy()->count())->toBe(0);

    Livewire::actingAs($me)->test(FriendButton::class, ['userId' => $me->id])->call('toggle')->assertDispatched('sound', name: 'error');
    expect($me->friends()->count())->toBe(0);

    $blocked = blogger(['blocked_at' => now()]);
    Livewire::actingAs($me)->test(FriendButton::class, ['userId' => $blocked->id])->call('toggle')->assertDispatched('sound', name: 'error');
    expect($blocked->friendedBy()->count())->toBe(0);

    Livewire::actingAs($me)->test(FriendButton::class, ['userId' => 999999])->call('toggle')->assertDispatched('sound', name: 'error');
    expect($me->friends()->count())->toBe(0);
});

it('lists recent comments under the activity tab, never ones on secret posts', function () {
    $ann = blogger(['username' => 'ann']);
    $other = blogger();
    $open = entry($other, 'Open thread');
    $secret = entry($other, 'Secret thread', 'now', ['visibility' => Visibility::Private]);
    foreach ([[$open, 'Visible remark'], [$secret, 'Hidden remark']] as [$post, $body]) {
        $c = new Comment(['post_id' => $post->id, 'body_md' => $body]);
        $c->author_id = $ann->id;
        $c->save();
    }

    $this->get('/u/ann?tab=activity')->assertOk()
        ->assertSee('Visible remark')->assertSee('Open thread')
        ->assertDontSee('Hidden remark')->assertDontSee('Secret thread');
});

it('returns 404 for an unknown or blocked username', function () {
    blogger(['username' => 'gone', 'blocked_at' => now()]);

    $unknown = $this->get('/u/nobody');
    $blocked = $this->get('/u/gone');
    $unknown->assertNotFound();
    $blocked->assertNotFound();
    expect($blocked->getContent())->toBe($unknown->getContent());
});

it('refuses friend toggles from a blocked account', function () {
    $ann = blogger();
    $blocked = blogger(['blocked_at' => now()]);

    Livewire::actingAs($blocked)->test(FriendButton::class, ['userId' => $ann->id])->call('toggle')->assertDispatched('sound', name: 'error');

    expect($blocked->friends()->count())->toBe(0)->and($ann->friendedBy()->count())->toBe(0);
});

it('ignores malformed month and day filters', function () {
    blogger(['username' => 'ann']);

    $this->get('/u/ann?month=abc')->assertOk();
    $this->get('/u/ann?day=2026-13-45')->assertOk();
});

it('refuses friend removals from a blocked account', function () {
    $ann = blogger();
    $blocked = blogger();
    $blocked->friends()->attach($ann);
    $blocked->forceFill(['blocked_at' => now()])->save();

    Livewire::actingAs($blocked)->test(FriendButton::class, ['userId' => $ann->id])->call('toggle')->assertDispatched('sound', name: 'error');

    expect($blocked->friends()->count())->toBe(1)->and($ann->friendedBy()->count())->toBe(1);
});
