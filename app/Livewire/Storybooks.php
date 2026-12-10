<?php

namespace App\Livewire;

use App\Models\Storybook;
use App\Support\Outbox;
use Livewire\Component;

class Storybooks extends Component
{
    public string $teller_name = '';

    public string $teller_email = '';

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function start()
    {
        abort_unless($me = auth()->user(), 403);
        $this->teller_name = trim($this->teller_name);
        $this->teller_email = trim($this->teller_email);
        $this->validate(['teller_name' => 'required|string|max:80', 'teller_email' => 'nullable|email|max:255']);
        if (! Outbox::allow($me->id)) {
            $this->addError('teller_name', 'That is enough for today. Try again tomorrow.');

            return;
        }

        $book = (new Storybook)->forceFill(['owner_id' => $me->id, 'next_on' => now($me->timezone)->toDateString()]);
        $book->fill(['teller_name' => $this->teller_name, 'teller_email' => $this->teller_email ?: null])->save();
        $book->askNext();

        return $this->redirectRoute('stories.show', $book, navigate: true);
    }

    public function render()
    {
        return view('livewire.storybooks', [
            'books' => Storybook::where('owner_id', auth()->id())
                ->withCount(['stories as told_count' => fn ($q) => $q->whereNotNull('answered_at')])->oldest('id')->get(),
            'mailReady' => Outbox::ready(),
        ]);
    }
}
