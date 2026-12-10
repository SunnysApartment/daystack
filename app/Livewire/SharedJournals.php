<?php

namespace App\Livewire;

use App\Models\Circle;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class SharedJournals extends Component
{
    private const MAX = 10;

    public string $name = '';

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function create()
    {
        abort_unless($me = auth()->user(), 403);
        $this->name = trim($this->name);
        $this->validate(['name' => 'required|string|max:80']);
        if (Circle::joinedBy($me)->count() >= self::MAX) {
            $this->addError('name', 'You are already in '.self::MAX.' shared journals.');

            return;
        }

        $circle = DB::transaction(function () use ($me) {
            $circle = Circle::create(['name' => $this->name]);
            $circle->members()->attach($me->id, ['joined_on' => now($me->timezone)->toDateString()]);

            return $circle;
        });

        return $this->redirectRoute('shared.show', $circle, navigate: true);
    }

    public function render()
    {
        return view('livewire.shared-journals', ['circles' => Circle::joinedBy(auth()->user())->with('members')->orderBy('name')->get()]);
    }
}
