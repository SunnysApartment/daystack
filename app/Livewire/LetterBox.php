<?php

namespace App\Livewire;

use App\Models\Letter;
use App\Support\Outbox;
use Carbon\Carbon;
use Livewire\Component;

class LetterBox extends Component
{
    public string $to = 'me';

    public string $recipient_name = '';

    public string $recipient_email = '';

    public string $title = '';

    public string $body_md = '';

    public string $opens_on = '';

    public string $notice = '';

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    private function today(): Carbon
    {
        return now(auth()->user()->timezone)->startOfDay();
    }

    public function seal(): void
    {
        abort_unless($me = auth()->user(), 403);
        $this->notice = '';
        $other = $this->to !== 'me';
        $this->title = trim($this->title);
        $this->validate([
            'to' => 'required|in:me,other',
            'recipient_name' => $other ? 'required|string|max:80' : 'nullable',
            'recipient_email' => $other ? 'required|email|max:255' : 'nullable',
            'title' => 'required|string|max:200',
            'body_md' => 'required|string|max:100000',
            'opens_on' => ['required', 'date_format:Y-m-d', 'after:'.$this->today()->toDateString(), 'before:'.$this->today()->addYears(60)->toDateString()],
        ], ['opens_on.after' => 'Pick a day after today.', 'opens_on.before' => 'Sixty years is the furthest.']);
        if ($other && ! Outbox::allow($me->id)) {
            $this->addError('recipient_email', 'That is enough letters to other people for today. Try again tomorrow.');

            return;
        }

        (new Letter)->forceFill(['author_id' => $me->id])->fill([
            'recipient_name' => $other ? trim($this->recipient_name) : null,
            'recipient_email' => $other ? trim($this->recipient_email) : null,
            'title' => $this->title, 'body_md' => $this->body_md, 'opens_on' => $this->opens_on,
        ])->save();

        $this->notice = 'Sealed until '.Carbon::parse($this->opens_on)->format('F j, Y').'.';
        $this->reset('to', 'recipient_name', 'recipient_email', 'title', 'body_md', 'opens_on');
        $this->dispatch('words-saved');
        $this->dispatch('sound', name: 'publish');
    }

    public function delete(int $id): void
    {
        Letter::where('author_id', auth()->id() ?? 0)->findOrFail($id)->delete();
    }

    public function render()
    {
        // The words are not even loaded here: a sealed letter's text never leaves the database.
        $letters = Letter::where('author_id', auth()->id())->with('author')->orderBy('opens_on')->orderBy('id')
            ->get(['id', 'author_id', 'recipient_name', 'recipient_email', 'title', 'opens_on', 'created_at', 'delivered_at']);
        [$open, $sealed] = $letters->partition(fn (Letter $l) => $l->isOpen());

        return view('livewire.letter-box', [
            'open' => $open->reverse(), 'sealed' => $sealed, 'mailReady' => Outbox::ready(),
            'first' => $this->today()->addDay()->toDateString(),
        ]);
    }
}
