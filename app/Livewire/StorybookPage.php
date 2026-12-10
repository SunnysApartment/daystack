<?php

namespace App\Livewire;

use App\Models\Storybook;
use App\Support\Outbox;
use Livewire\Attributes\Locked;
use Livewire\Component;

class StorybookPage extends Component
{
    #[Locked]
    public int $bookId;

    public string $question = '';

    public string $notice = '';

    public function mount(int $bookId): void
    {
        $this->bookId = $bookId;
        $this->book();
    }

    /** Only ever the signed-in member's own book; anyone else's is a 404. */
    private function book(): Storybook
    {
        return Storybook::where('owner_id', auth()->id() ?? 0)->with('owner')->findOrFail($this->bookId);
    }

    public function addQuestion(): void
    {
        $this->question = trim($this->question);
        $this->validate(['question' => 'required|string|max:300']);
        $this->book()->stories()->create(['question' => $this->question]);
        $this->reset('question');
        $this->notice = 'Saved. It will be asked next.';
    }

    public function askNow(): void
    {
        $book = $this->book();
        if ($book->waiting() >= Storybook::PATIENCE) {
            $this->notice = "{$book->teller_name} has ".Storybook::PATIENCE.' questions waiting. Give them time, or take one back.';

            return;
        }
        if (! Outbox::allow(auth()->id())) {
            $this->notice = 'That is enough questions for today.';

            return;
        }
        $story = $book->askNext();
        $this->notice = match (true) {
            ! $story => 'Every question has been asked. Add one of your own.',
            (bool) $story->emailed_at => "Emailed to {$book->teller_name}.",
            default => "Here's the next one. Send {$book->teller_name} the link.",
        };
    }

    public function togglePause(): void
    {
        $book = $this->book();
        $book->forceFill(['paused_at' => $book->paused_at ? null : now()])->save();
    }

    public function removeQuestion(int $id): void
    {
        $this->book()->stories()->whereNull('answered_at')->findOrFail($id)->delete();
    }

    public function delete()
    {
        $this->book()->delete();

        return $this->redirectRoute('stories', navigate: true);
    }

    public function render()
    {
        $book = $this->book();
        $stories = $book->stories()->orderBy('asked_at')->orderBy('id')->get();

        return view('livewire.storybook-page', [
            'book' => $book,
            'told' => $stories->whereNotNull('answered_at')->sortBy('answered_at'),
            'waiting' => $stories->whereNotNull('asked_at')->whereNull('answered_at')->sortByDesc('asked_at'),
            'queued' => $stories->whereNull('asked_at'),
            'mailReady' => Outbox::ready(),
        ]);
    }
}
