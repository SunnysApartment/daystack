<?php

use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Task;
use App\Models\User;
use App\Support\Moods;
use Database\Seeders\DemoSeeder;

it('seeds the demo content', function () {
    $this->seed(DemoSeeder::class);

    expect(User::count())->toBe(2);
    $ada = User::where('username', 'ada')->firstOrFail();
    expect($ada->timezone)->toBe('Africa/Cairo')->and($ada->email_verified_at)->not->toBeNull()
        ->and($ada->is_admin)->toBeFalse();

    $scheduled = Post::where('status', PostStatus::Published->value)->where('published_at', '>', now())->sole();
    expect($scheduled->author_id)->toBe($ada->id);

    $friends = $ada->posts()->where('visibility', Visibility::Friends->value)->orderBy('id')->firstOrFail();
    expect($friends->comments()->count())->toBe(2);
    $private = Post::has('revisions')->sole(); // the one entry edited after it was published
    expect($private->visibility)->toBe(Visibility::Private)->and($private->author_id)->toBe($ada->id)
        ->and($private->revisions)->toHaveCount(1);

    $listable = Post::listable()->pluck('id');
    expect($listable)->not->toContain($friends->id, $private->id, $scheduled->id);
});

test('the demo seeds two friends with entries at every level and tasks', function () {
    $this->seed(DemoSeeder::class);
    $ada = User::where('username', 'ada')->firstOrFail();
    $grace = User::where('username', 'grace')->firstOrFail();

    expect($ada->friends->pluck('id')->all())->toBe([$grace->id])
        ->and($grace->friends->pluck('id')->all())->toBe([$ada->id]);

    foreach ([$ada, $grace] as $who) {
        $live = $who->posts()->live()->get();
        expect($live->count())->toBeGreaterThanOrEqual(7)->toBeLessThanOrEqual(10);
        foreach (Visibility::cases() as $level) {
            expect($live->where('visibility', $level)->count())->toBeGreaterThan(0);
        }
        expect($live->whereNotNull('mood')->count())->toBeGreaterThan(0)->and($live->whereNotNull('music')->count())->toBeGreaterThan(0);
        expect($who->posts()->where('status', PostStatus::Draft)->count())->toBe(1);

        expect($who->tasks)->toHaveCount(3);
        $doneToday = $who->tasks->filter(fn (Task $t) => $t->done_at && $t->done_at->setTimezone($who->timezone)->isToday());
        expect($doneToday)->toHaveCount(1);
    }

    // A diary, not a blog: moods come from the list, most entries have no title, and each has her own tasks.
    expect(Post::whereNotNull('mood')->pluck('mood')->diff(Moods::LIST))->toBeEmpty()
        ->and(Post::whereNull('title')->count())->toBeGreaterThan(Post::whereNotNull('title')->count() * 3)
        ->and($ada->tasks->pluck('body')->intersect($grace->tasks->pluck('body')))->toBeEmpty()
        ->and(Post::where('body_md', 'like', '%```%')->exists())->toBeFalse();

    $onAdasFriends = Comment::where('author_id', $grace->id)
        ->whereHas('post', fn ($p) => $p->where('author_id', $ada->id)->where('visibility', Visibility::Friends->value))->count();
    expect($onAdasFriends)->toBe(2);
});

it('refuses to run outside local and testing', function () {
    app()->detectEnvironment(fn () => 'production');

    // Called directly: db:seed would stop at its own "are you sure?" prompt in production before reaching the seeder's check.
    expect(fn () => app(DemoSeeder::class)->run())->toThrow(RuntimeException::class);
    expect(User::count())->toBe(0);
});
