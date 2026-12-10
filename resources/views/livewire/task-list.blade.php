<section class="tasks" aria-labelledby="tasks-heading"
    x-on:task-focus.window="setTimeout(() => (document.getElementById($event.detail.id ? 'task-' + $event.detail.id : 'new-task'))?.focus())">
    <h2 id="tasks-heading" class="tasks-title">Tasks</h2>
    <p class="tasks-note">Only you can see these.</p>

    <form wire:submit="add" class="tasks-add">
        <label for="new-task">New task</label>
        <input id="new-task" type="text" wire:model="newBody" maxlength="200" autocomplete="off">
        <button type="submit" class="button">Add</button>
    </form>
    @error('newBody') <p class="error" role="alert">{{ $message }}</p> @enderror
    @error('body') <p class="error" role="alert">{{ $message }}</p> @enderror

    <ul class="tasks-list">
        @foreach ($tasks as $task)
            <li wire:key="task-{{ $task->id }}" x-data="{ editing: false, focusWhenShown(el, tries = 30) { if (el.offsetParent) el.focus(); else if (tries) setTimeout(() => this.focusWhenShown(el, tries - 1), 16); } }" @class(['done' => $task->done_at])>
                {{-- Both rows stay in the page (x-show) so focus can go back to the Edit button. --}}
                <span class="task-row" x-show="! editing">
                    <input id="task-{{ $task->id }}" type="checkbox" wire:click="toggle({{ $task->id }})" @checked($task->done_at)>
                    <label for="task-{{ $task->id }}">{{ $task->body }}</label>
                    <button type="button" class="button" x-ref="edit" aria-label="Edit task: {{ $task->body }}"
                        x-on:click="editing = true; focusWhenShown($refs.rename)">Edit</button>
                    <button type="button" class="button" wire:click="delete({{ $task->id }})" wire:confirm="Delete this task?" aria-label="Delete task: {{ $task->body }}">Delete</button>
                </span>
                <span class="task-row" x-show="editing" x-cloak>
                    <label class="sr-only" for="rename-{{ $task->id }}">Rename task</label>
                    <input id="rename-{{ $task->id }}" type="text" maxlength="200" value="{{ $task->body }}" x-ref="rename"
                        x-on:keydown.enter.prevent="$wire.rename({{ $task->id }}, $event.target.value).then(() => { editing = false; focusWhenShown($refs.edit) })"
                        x-on:keydown.escape="editing = false; $refs.rename.value = $refs.rename.defaultValue; focusWhenShown($refs.edit)">
                    <button type="button" class="button"
                        x-on:click="$wire.rename({{ $task->id }}, $refs.rename.value).then(() => { editing = false; focusWhenShown($refs.edit) })">Save</button>
                    <button type="button" class="button"
                        x-on:click="editing = false; $refs.rename.value = $refs.rename.defaultValue; focusWhenShown($refs.edit)">Cancel</button>
                </span>
            </li>
        @endforeach
    </ul>
    @if ($tasks->isEmpty())
        <p class="tasks-empty">Nothing to do.</p>
    @endif
</section>
