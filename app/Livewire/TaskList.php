<?php

namespace App\Livewire;

use App\Models\Task;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

class TaskList extends Component
{
    public string $newBody = '';

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    /** Every task is loaded through the signed-in member's own tasks, so someone else's id is a 404. */
    private function mine(int $id): Task
    {
        abort_unless(auth()->check(), 403);

        return auth()->user()->tasks()->findOrFail($id);
    }

    public function add(): void
    {
        abort_unless(auth()->check(), 403);
        $this->validate(['newBody' => 'required|string|max:200']);

        auth()->user()->tasks()->create(['body' => trim($this->newBody)]);
        $this->reset('newBody');
        $this->dispatch('sound', name: 'click');
    }

    public function toggle(int $id): void
    {
        $task = $this->mine($id);
        $task->done_at = $task->done_at ? null : now();
        $task->save();
        $this->dispatch('sound', name: $task->done_at ? 'like' : 'click');
    }

    public function rename(int $id, string $body): void
    {
        $task = $this->mine($id);
        $data = Validator::make(['body' => $body], ['body' => 'required|string|max:200'])->validate();

        $task->update(['body' => trim($data['body'])]);
    }

    public function delete(int $id): void
    {
        $task = $this->mine($id);
        $ids = Task::showingFor(auth()->user())->pluck('id')->all();
        $at = array_search($task->id, $ids, true);
        $task->delete();

        // Focus moves to the next task's checkbox, else the previous one, else the new-task field.
        $this->dispatch('task-focus', id: $ids[$at + 1] ?? $ids[$at - 1] ?? null);
    }

    public function render()
    {
        return view('livewire.task-list', ['tasks' => Task::showingFor(auth()->user())->get()]);
    }
}
