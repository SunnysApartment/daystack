<?php

use App\Livewire\TaskList;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
});

afterEach(fn () => Carbon::setTestNow());

test('a member adds, ticks, renames and deletes a task', function () {
    $ada = User::factory()->create();

    $list = Livewire::actingAs($ada)->test(TaskList::class)
        ->set('newBody', 'Buy milk')->call('add')
        ->assertHasNoErrors()->assertSet('newBody', '')->assertDispatched('sound', name: 'click')
        ->assertSee('Buy milk');
    $task = Task::firstOrFail();
    expect($task->user_id)->toBe($ada->id)->and($task->done_at)->toBeNull();

    $list->call('toggle', $task->id)->assertDispatched('sound', name: 'like');
    expect($task->fresh()->done_at)->not->toBeNull();
    $list->call('toggle', $task->id)->assertDispatched('sound', name: 'click');
    expect($task->fresh()->done_at)->toBeNull();

    $list->call('rename', $task->id, 'Buy oat milk')->assertHasNoErrors();
    expect($task->fresh()->body)->toBe('Buy oat milk');
    $list->call('rename', $task->id, '   ')->assertHasErrors();
    $list->call('rename', $task->id, str_repeat('x', 201))->assertHasErrors();
    expect($task->fresh()->body)->toBe('Buy oat milk');

    $list->call('delete', $task->id);
    expect(Task::count())->toBe(0);
});

test('a new task needs text of at most 200 characters', function () {
    Livewire::actingAs(User::factory()->create())->test(TaskList::class)
        ->set('newBody', '')->call('add')->assertHasErrors(['newBody'])
        ->set('newBody', str_repeat('x', 201))->call('add')->assertHasErrors(['newBody']);
    expect(Task::count())->toBe(0);
});

test('the list refuses guests', function () {
    Livewire::test(TaskList::class)->assertForbidden();
});

test('tasks are invisible to everyone else', function () {
    $ada = User::factory()->create(['username' => 'ada']);
    $grace = User::factory()->create();
    $task = $ada->tasks()->create(['body' => 'Secret errand zebra']);

    foreach (['toggle' => [$task->id], 'delete' => [$task->id], 'rename' => [$task->id, 'Hacked']] as $method => $args) {
        Livewire::actingAs($grace)->test(TaskList::class)->call($method, ...$args)->assertNotFound();
    }
    expect($task->fresh()->body)->toBe('Secret errand zebra')->and($task->fresh()->done_at)->toBeNull();

    $this->actingAs($grace)->get('/tasks')->assertOk()->assertDontSee('Secret errand zebra');
    $this->actingAs($grace)->get('/write')->assertOk()->assertDontSee('Secret errand zebra');
    $this->actingAs($grace)->get(route('profile', 'ada'))->assertDontSee('Secret errand zebra');
    $this->actingAs($ada)->get(route('profile', 'ada'))->assertDontSee('Secret errand zebra');
    $this->actingAs($ada)->get('/tasks')->assertSee('Secret errand zebra');

    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->forceFill(['is_admin' => true])->save();
    foreach (['/admin', '/admin/users', '/admin/posts', '/admin/comments'] as $path) {
        $this->actingAs($admin)->get($path)->assertOk()->assertDontSee('Secret errand zebra');
    }
});

test('done tasks drop off after the owner\'s local midnight', function () {
    $ada = User::factory()->create(['timezone' => 'Asia/Riyadh']);
    $task = $ada->tasks()->create(['body' => 'Late one']);
    $task->forceFill(['done_at' => '2026-12-09 20:50:00'])->save(); // 23:50 local

    Carbon::setTestNow('2026-12-09 20:55:00');
    expect(Task::showingFor($ada)->pluck('id')->all())->toBe([$task->id]);

    Carbon::setTestNow('2026-12-09 21:05:00'); // 00:05 local
    expect(Task::showingFor($ada)->count())->toBe(0);
});

test('unfinished tasks stay on the list', function () {
    $ada = User::factory()->create();
    $old = $ada->tasks()->create(['body' => 'Old one']);
    $old->forceFill(['created_at' => now()->subDays(10)])->save();

    expect(Task::showingFor($ada)->count())->toBe(1);
    Livewire::actingAs($ada)->test(TaskList::class)->assertSee('Old one');
});

test('open tasks come first, oldest first, then done ones', function () {
    $ada = User::factory()->create();
    $done = $ada->tasks()->create(['body' => 'Done']);
    $done->forceFill(['done_at' => now(), 'created_at' => now()->subDays(3)])->save();
    $second = $ada->tasks()->create(['body' => 'Second']);
    $second->forceFill(['created_at' => now()->subDay()])->save();
    $first = $ada->tasks()->create(['body' => 'First']);
    $first->forceFill(['created_at' => now()->subDays(2)])->save();

    expect(Task::showingFor($ada)->pluck('body')->all())->toBe(['First', 'Second', 'Done']);
});

test('the tasks page needs sign in', function () {
    $this->get('/tasks')->assertRedirect();
    $this->actingAs(User::factory()->create())->get('/tasks')->assertOk()->assertSee('Tasks');
});

test('after a delete focus goes to the next task, else the previous one, else the new-task field', function () {
    $ada = User::factory()->create();
    [$a, $b, $c] = collect(['A', 'B', 'C'])->map(fn ($body, $i) => tap($ada->tasks()->create(['body' => $body]),
        fn ($t) => $t->forceFill(['created_at' => now()->addSeconds($i)])->save()));

    $list = Livewire::actingAs($ada)->test(TaskList::class);
    $list->call('delete', $b->id)->assertDispatched('task-focus', id: $c->id);
    $list->call('delete', $c->id)->assertDispatched('task-focus', id: $a->id);
    $list->call('delete', $a->id)->assertDispatched('task-focus', id: null);
});

test('the write page puts the writing area first and the task list beside it in the side column', function () {
    $html = $this->actingAs(User::factory()->create())->get('/write')->assertOk()->getContent();

    expect(strpos($html, 'id="entry-body"'))->toBeLessThan(strpos($html, 'id="tasks-heading"'))
        ->and(strpos($html, 'class="side"'))->toBeLessThan(strpos($html, 'id="tasks-heading"'));
});
