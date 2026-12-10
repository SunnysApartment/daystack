<?php

// Shared journals: who may read whose page, when, and what happens to the pages when someone goes.
// Every "cannot see" check has a positive control beside it.

use App\Enums\Visibility;
use App\Livewire\SharedDay;
use App\Livewire\SharedJournals;
use App\Models\Circle;
use App\Models\CircleInvite;
use App\Models\CirclePage;
use App\Models\Post;
use App\Models\User;
use App\Notifications\CircleInvitation;
use App\Notifications\NewSharedPage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-10 15:00:00');
    [$this->ada, $this->grace, $this->linus] = User::factory()->count(3)->sequence(['name' => 'Ada'], ['name' => 'Grace'], ['name' => 'Linus'])->create(['timezone' => 'UTC']);
    $this->circle = Circle::create(['name' => 'The yellow house']);
    sdJoin($this->circle, $this->ada, '2026-12-01');
    sdJoin($this->circle, $this->grace, '2026-12-05');
});

function sdJoin(Circle $circle, User $user, string $on): void
{
    $circle->members()->attach($user->id, ['joined_on' => $on]);
}

function sdPage(Circle $circle, User $by, string $day, string $body): CirclePage
{
    $page = (new CirclePage(['body_md' => $body]))->forceFill(['circle_id' => $circle->id, 'author_id' => $by->id, 'day' => $day]);
    $page->save();

    return $page;
}

function sdOpen(User $who, Circle $circle, ?string $day = null)
{
    Auth::forgetGuards();

    return Livewire::actingAs($who)->test(SharedDay::class, ['circleId' => $circle->id, 'day' => $day]);
}

test('a page shows once you have written yours, and not before', function () {
    Notification::fake();
    sdPage($this->circle, $this->grace, '2026-12-10', 'Grace ate the cake');

    sdOpen($this->ada, $this->circle)
        ->assertSee('Grace has written')->assertDontSee('ate the cake')
        ->set('body_md', 'Ada blames the cat')->call('save')->assertHasNoErrors()
        ->assertSee('ate the cake')->assertDispatched('words-saved');

    Notification::assertSentTo($this->grace, NewSharedPage::class, fn ($n) => ! str_contains(json_encode($n->toArray($this->grace)), 'blames the cat'));
    Notification::assertNotSentTo($this->ada, NewSharedPage::class);

    // Writing on another day does not open this one, and saving again tells nobody again.
    sdPage($this->circle, $this->grace, '2026-12-09', 'Grace lost her keys');
    sdOpen($this->ada, $this->circle, '2026-12-09')->assertDontSee('lost her keys');
    sdOpen($this->ada, $this->circle)->set('body_md', 'Still the cat')->call('save');
    Notification::assertSentToTimes($this->grace, NewSharedPage::class, 1);
    expect(CirclePage::where('author_id', $this->ada->id)->count())->toBe(1);
});

test('strangers, admins, blocked and removed members read nothing', function () {
    foreach ([$this->ada, $this->grace, $this->linus] as $who) {
        sdPage($this->circle, $who, '2026-12-10', "words of {$who->name}");
    }
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    $readable = fn (?User $who) => CirclePage::readableBy($who)->where('circle_id', $this->circle->id)->count();

    expect($readable($this->ada))->toBe(3) // the positive control
        ->and($readable($this->linus))->toBe(0) // even with a page row, he is not in the circle
        ->and($readable($admin))->toBe(0)->and($readable(null))->toBe(0);

    foreach ([$this->linus, $admin] as $who) {
        $hidden = $this->actingAs($who)->get("/shared/{$this->circle->id}")->assertNotFound();
        expect($hidden->getContent())->toBe($this->get('/shared/999999')->assertNotFound()->getContent());
    }
    $this->actingAs($this->ada)->get("/shared/{$this->circle->id}")->assertOk()->assertSee('words of Grace');

    $this->grace->forceFill(['blocked_at' => now()])->save();
    expect($readable($this->grace->fresh()))->toBe(0)->and($readable($this->ada))->toBe(2);
    sdOpen($this->ada, $this->circle)->assertDontSee('Grace');
});

test('someone who joins later does not see the days before', function () {
    sdPage($this->circle, $this->ada, '2026-12-04', 'before Grace came');
    sdPage($this->circle, $this->ada, '2026-12-05', 'the day she came');
    sdPage($this->circle, $this->grace, '2026-12-04', 'x'); // even with a row of her own for that day
    sdPage($this->circle, $this->grace, '2026-12-05', 'hello');

    sdOpen($this->grace, $this->circle, '2026-12-05')->assertSee('the day she came')->assertDontSee('December 4');
    sdOpen($this->grace, $this->circle, '2026-12-04')->assertNotFound();
    expect(CirclePage::readableBy($this->grace)->where('day', '2026-12-04')->count())->toBe(0);
});

test('only real days up to today can be written', function (string $day) {
    sdOpen($this->ada, $this->circle, $day)->assertNotFound();
})->with(['tomorrow' => '2026-12-11', 'before joining' => '2026-11-30', 'not a date' => '2026-02-31', 'nonsense' => 'hello']);

test('an invitation lets one person in, once', function () {
    $token = CircleInvite::issue($this->circle, $this->ada);
    expect(CircleInvite::first()->getAttributes())->not->toContain($token);

    $this->get("/shared/join/$token")->assertOk()->assertSee('The yellow house')->assertSee('Sign up and join')->assertDontSee('Grace');
    expect(session('url.intended'))->toContain($token);
    $this->post("/shared/join/$token")->assertRedirect('/dashboard/login');

    $this->actingAs($this->grace)->post("/shared/join/$token")->assertRedirect(); // already in: the link stays good
    $this->actingAs($this->linus)->post("/shared/join/$token")->assertRedirect("/shared/{$this->circle->id}");
    expect(Circle::joinedBy($this->linus)->count())->toBe(1)
        ->and(DB::table('circle_user')->where('user_id', $this->linus->id)->value('joined_on'))->toBe('2026-12-10');

    $late = User::factory()->create();
    $this->actingAs($late)->post("/shared/join/$token")->assertNotFound();
    expect(Circle::joinedBy($late)->count())->toBe(0);
});

test('an invitation dies with its date, its sender and a full journal', function () {
    $old = CircleInvite::issue($this->circle, $this->ada);
    $this->travel(15)->days();
    $this->get("/shared/join/$old")->assertNotFound();

    $token = CircleInvite::issue($this->circle, $this->grace);
    $this->get("/shared/join/$token")->assertOk();
    $this->circle->leave($this->grace);
    $this->get("/shared/join/$token")->assertNotFound();

    $token = CircleInvite::issue($this->circle, $this->ada);
    User::factory()->count(Circle::MAX_MEMBERS - 1)->create()->each(fn ($u) => sdJoin($this->circle, $u, '2026-12-10'));
    $this->actingAs($this->linus)->from('/')->post("/shared/join/$token")->assertSessionHasErrors('join');
    expect(Circle::joinedBy($this->linus)->count())->toBe(0);
});

test('invitations are emailed when the site can, and the link is always shown', function () {
    Notification::fake();
    sdOpen($this->ada, $this->circle)->set('email', 'mum@example.test')->call('invite')->assertSee('/shared/join/', false)->assertSee('Emailed to');
    Notification::assertSentOnDemand(CircleInvitation::class, fn ($n, $c, $to) => $to->routes['mail'] === 'mum@example.test');

    config(['mail.default' => 'log']);
    sdOpen($this->ada, $this->circle)->call('invite')->assertSee('/shared/join/', false);
    Notification::assertSentOnDemandTimes(CircleInvitation::class, 1);

    // Ten a day, so nobody can use the site to pester strangers.
    foreach (range(1, 8) as $_) {
        sdOpen($this->ada, $this->circle)->call('invite');
    }
    sdOpen($this->ada, $this->circle)->call('invite')->assertSee('enough invitations for today')->assertSet('inviteLink', null);
    expect(CircleInvite::count())->toBe(10);
});

test('leaving takes your pages home as private entries', function () {
    sdPage($this->circle, $this->ada, '2026-12-10', 'stays');
    sdPage($this->circle, $this->grace, '2026-12-09', 'comes home');
    sdPage($this->circle, $this->grace, '2026-12-10', 'too');

    sdOpen($this->grace, $this->circle)->call('leave')->assertRedirect('/shared');

    $posts = Post::where('author_id', $this->grace->id)->orderBy('published_at')->get();
    expect($posts->pluck('body_md')->all())->toBe(['comes home', 'too'])
        ->and($posts->pluck('visibility')->unique()->all())->toBe([Visibility::Private])
        ->and($posts[0]->published_at->toDateString())->toBe('2026-12-09')
        ->and(CirclePage::pluck('body_md')->all())->toBe(['stays'])
        ->and(Post::openableBy($this->ada)->count())->toBe(0);

    $this->circle->leave($this->ada);
    expect(Circle::count())->toBe(0)->and(Post::where('author_id', $this->ada->id)->value('body_md'))->toBe('stays');
});

test('only the longest-standing member may remove people or end it', function () {
    sdPage($this->circle, $this->grace, '2026-12-10', 'mine');
    sdOpen($this->grace, $this->circle)->call('remove', $this->ada->id)->assertForbidden();
    sdOpen($this->grace, $this->circle)->call('end')->assertForbidden();

    sdOpen($this->ada, $this->circle)->call('remove', $this->grace->id)->assertOk();
    expect(Circle::joinedBy($this->grace)->count())->toBe(0)->and(Post::where('author_id', $this->grace->id)->count())->toBe(1);

    sdJoin($this->circle, $this->linus, '2026-12-10');
    sdPage($this->circle, $this->linus, '2026-12-10', 'his');
    sdOpen($this->ada, $this->circle)->call('end')->assertRedirect('/shared');
    expect(Circle::count())->toBe(0)->and(Post::where('author_id', $this->linus->id)->count())->toBe(1);
});

test('anyone can start a shared journal', function () {
    Livewire::actingAs($this->linus)->test(SharedJournals::class)->assertDontSee('The yellow house')
        ->set('name', ' ')->call('create')->assertHasErrors('name')
        ->set('name', 'Old friends')->call('create')->assertRedirect();
    expect(Circle::joinedBy($this->linus)->value('name'))->toBe('Old friends');
});
