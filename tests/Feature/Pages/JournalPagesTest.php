<?php

// The diary pages: the welcome page, the friends feed, a journal, its calendar and the top bar.

use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Models\Post;
use App\Models\User;
use Carbon\Carbon;

beforeEach(fn () => $this->withoutVite());

function jpPerson(string $username, array $state = []): User
{
    $user = User::factory()->create(['username' => $username, 'name' => ucfirst($username).' Zed']);
    $user->forceFill($state)->save();

    return $user;
}

function jpEntry(User $author, string $title, Visibility $visibility = Visibility::Public, array $attrs = []): Post
{
    return Post::factory()->create($attrs + ['author_id' => $author->id, 'title' => $title, 'visibility' => $visibility]);
}

test('the home page welcomes visitors and lists only public entries', function () {
    $ada = jpPerson('ada');
    jpEntry($ada, 'Oldest public entry', attrs: ['published_at' => now()->subDays(30)]);
    foreach (range(1, 10) as $n) {
        jpEntry($ada, "Recent public entry $n", attrs: ['published_at' => now()->subDays($n)]);
    }
    jpEntry($ada, 'Hidden friends entry', Visibility::Friends);
    jpEntry($ada, 'Hidden private entry', Visibility::Private);
    jpEntry($ada, 'Hidden draft entry', attrs: ['status' => PostStatus::Draft, 'published_at' => null]);
    jpEntry($ada, 'Hidden scheduled entry', attrs: ['published_at' => now()->addDay()]);

    $this->get('/')->assertOk()
        ->assertSee('Write about your day. Keep it to yourself, or share it with friends.')
        ->assertSee('Sign up')->assertSee('Sign in')
        ->assertSee('Recent public entry 1')->assertSee('Recent public entry 10')
        ->assertDontSee('Oldest public entry') // only the 10 newest
        ->assertDontSee('Hidden friends entry')->assertDontSee('Hidden private entry')
        ->assertDontSee('Hidden draft entry')->assertDontSee('Hidden scheduled entry');
});

test('the home page shows a member their friends feed', function () {
    [$ada, $grace, $linus, $hopper, $mallory] = array_map('jpPerson', ['ada', 'grace', 'linus', 'hopper', 'mallory']);
    $ada->friends()->attach($grace); // Grace is in Ada's feed
    $grace->friends()->attach($ada); // and Grace's Friends entries are readable by Ada
    $ada->friends()->attach($hopper); // Ada added Hopper, Hopper never added Ada
    $mallory->friends()->attach($ada); // Mallory added Ada, Ada never added Mallory

    jpEntry($ada, 'Ada own private entry', Visibility::Private);
    jpEntry($grace, 'Grace friends entry', Visibility::Friends);
    jpEntry($grace, 'Grace private entry', Visibility::Private);
    jpEntry($grace, 'Grace draft entry', Visibility::Friends, ['status' => PostStatus::Draft, 'published_at' => null]);
    jpEntry($hopper, 'Hopper public entry');
    jpEntry($hopper, 'Hopper friends entry', Visibility::Friends);
    jpEntry($linus, 'Linus public entry');
    jpEntry($mallory, 'Mallory public entry');

    foreach (['/', '/friends'] as $page) {
        $this->actingAs($ada)->get($page)->assertOk()
            ->assertSee('Ada own private entry')->assertSee('Grace friends entry')->assertSee('Hopper public entry')
            ->assertDontSee('Grace private entry')->assertDontSee('Grace draft entry')
            ->assertDontSee('Hopper friends entry') // Hopper never added Ada
            ->assertDontSee('Linus public entry') // Ada has not added Linus
            ->assertDontSee('Mallory public entry') // adding Ada does not put Mallory in her feed
            ->assertDontSee('Write about your day');
    }
});

test('the friends page needs sign in', function () {
    $this->get('/friends')->assertRedirect(route('filament.member.auth.login'));
    $this->actingAs(jpPerson('ada'))->get('/friends')->assertOk();
});

test('a journal shows only what the viewer may read', function () {
    [$ada, $grace, $linus] = array_map('jpPerson', ['ada', 'grace', 'linus']);
    $ada->friends()->attach($grace);
    jpEntry($ada, 'Ada public entry');
    jpEntry($ada, 'Ada friends entry', Visibility::Friends);
    jpEntry($ada, 'Ada private entry', Visibility::Private);
    $draft = jpEntry($ada, 'Ada draft entry', Visibility::Private, ['status' => PostStatus::Draft, 'published_at' => null]);
    $scheduled = jpEntry($ada, 'Ada scheduled entry', attrs: ['published_at' => now()->addDay()]);
    // Untitled is the usual case: the Drafts box and the entry page fall back to the date.
    $untitledDraft = jpEntry($ada, '', Visibility::Private, ['title' => null, 'status' => PostStatus::Draft, 'published_at' => null]);
    $untitledLater = jpEntry($ada, '', attrs: ['title' => null, 'published_at' => Carbon::parse('2030-01-02 09:00', 'UTC')]);
    $untitled = jpEntry($ada, '', attrs: ['title' => null, 'published_at' => Carbon::parse('2026-12-01 09:00', 'UTC')]);

    foreach ([null, $linus] as $stranger) {
        $response = $stranger ? $this->actingAs($stranger)->get('/u/ada') : $this->get('/u/ada');
        $response->assertOk()->assertSee('Ada public entry')
            ->assertDontSee('Ada friends entry')->assertDontSee('Ada private entry')
            ->assertDontSee('Ada draft entry')->assertDontSee('Ada scheduled entry')->assertDontSee('Drafts');
    }

    $this->actingAs($grace)->get('/u/ada')->assertOk()
        ->assertSee('Ada public entry')->assertSee('Ada friends entry')->assertSee('👥 Friends')
        ->assertDontSee('Ada private entry')->assertDontSee('Ada draft entry')->assertDontSee('Ada scheduled entry')
        ->assertDontSee('Drafts');

    $this->actingAs($ada)->get('/u/ada')->assertOk()
        ->assertSee('Ada public entry')->assertSee('Ada friends entry')->assertSee('Ada private entry')->assertSee('🔒 Private')
        ->assertSeeInOrder(['Drafts', 'Ada draft entry'])->assertSeeInOrder(['Drafts', 'Ada scheduled entry'])
        ->assertSee(route('write.edit', $draft), false)->assertSee(route('write.edit', $scheduled), false)
        ->assertDontSee($draft->slug, false)->assertDontSee($scheduled->slug, false)
        ->assertSee(route('write.edit', $untitledDraft), false)->assertSee(route('write.edit', $untitledLater), false)
        ->assertSee('Wednesday, January 2, 2030');

    $this->get(route('post.show', ['ada', $untitled->slug]))->assertOk()
        ->assertSee('<h1 class="entry-title">Tuesday, December 1, 2026</h1>', false);
});

test('entries group under the writer\'s local day', function () {
    $this->travelTo(Carbon::parse('2026-12-11 12:00', 'UTC'));
    $ada = jpPerson('ada', ['timezone' => 'Asia/Riyadh']);
    jpEntry($ada, 'Evening entry', attrs: ['published_at' => Carbon::parse('2026-12-09 20:30', 'UTC')]); // 23:30 local
    jpEntry($ada, 'After midnight entry', attrs: ['published_at' => Carbon::parse('2026-12-09 21:30', 'UTC')]); // 00:30 on the 10th

    $this->get('/u/ada')->assertOk()
        ->assertSeeInOrder(['Thursday, December 10, 2026', 'After midnight entry', 'Wednesday, December 9, 2026', 'Evening entry']);
});

test('the calendar never marks a day with only unreadable entries', function () {
    $this->travelTo(Carbon::parse('2026-12-15 12:00', 'UTC'));
    [$ada, $grace] = array_map('jpPerson', ['ada', 'grace']);
    $ada->friends()->attach($grace);
    jpEntry($ada, 'Public day', attrs: ['published_at' => Carbon::parse('2026-12-03 10:00', 'UTC')]);
    jpEntry($ada, 'Friends day', Visibility::Friends, ['published_at' => Carbon::parse('2026-12-05 10:00', 'UTC')]);
    jpEntry($ada, 'Private day', Visibility::Private, ['published_at' => Carbon::parse('2026-12-07 10:00', 'UTC')]);
    jpEntry($ada, 'Scheduled day', attrs: ['published_at' => Carbon::parse('2026-12-20 10:00', 'UTC')]);

    $this->get('/u/ada?month=2026-12')->assertOk()->assertSee('day=2026-12-03', false)
        ->assertDontSee('day=2026-12-05', false)->assertDontSee('day=2026-12-07', false)->assertDontSee('day=2026-12-20', false);
    $this->actingAs($grace)->get('/u/ada?month=2026-12')->assertOk()->assertSee('day=2026-12-03', false)->assertSee('day=2026-12-05', false)
        ->assertDontSee('day=2026-12-07', false)->assertDontSee('day=2026-12-20', false);
    $this->actingAs($ada)->get('/u/ada?month=2026-12')->assertOk()
        ->assertSee('day=2026-12-03', false)->assertSee('day=2026-12-05', false)->assertSee('day=2026-12-07', false)
        ->assertDontSee('day=2026-12-20', false);
});

test('the friends list shows only to its owner', function () {
    [$ada, $hopper, $linus] = array_map('jpPerson', ['ada', 'hopper', 'linus']);
    $gone = jpPerson('gone', ['blocked_at' => now()]);
    $ada->friends()->attach([$hopper->id, $gone->id]);

    // Signed out first: actingAs() lasts for the rest of the test.
    $this->get('/u/ada')->assertOk()->assertDontSee('Hopper Zed')->assertDontSee('Add friend');
    $this->actingAs($linus)->get('/u/ada')->assertOk()->assertSee('Add friend')->assertDontSee('Hopper Zed');
    $this->actingAs($ada)->get('/u/ada')->assertOk()
        ->assertSee('Hopper Zed')->assertSee(route('profile', 'hopper'), false)
        ->assertDontSee('Gone Zed') // a blocked account looks missing
        ->assertDontSee('Add friend');
});

test('every page has the top bar', function () {
    [$ada, $grace] = array_map('jpPerson', ['ada', 'grace']);
    $entry = jpEntry($grace, 'Grace public entry');
    $entryUrl = route('post.show', ['grace', $entry->slug]);

    // Signed out first: actingAs() lasts for the rest of the test.
    foreach (['/', '/u/grace', $entryUrl] as $page) {
        $this->get($page)->assertOk()->assertSee('Sign in')->assertSee('Sign up')
            ->assertSee(route('filament.member.auth.register'), false)
            ->assertDontSee('Sign out')->assertDontSee('My journal');
    }
    foreach (['/', '/friends', '/u/grace', $entryUrl, '/write'] as $page) {
        $this->actingAs($ada)->get($page)->assertOk()
            ->assertSee(route('write'), false)->assertSee(route('profile', 'ada'), false)->assertSee(route('friends'), false)
            ->assertSee('Write')->assertSee('My journal')->assertSee('Tasks')->assertSee('Settings')->assertSee('Sign out')
            ->assertSee('<form method="POST" action="'.route('filament.member.auth.logout').'">', false)
            ->assertDontSee('Sign up');
    }
});
