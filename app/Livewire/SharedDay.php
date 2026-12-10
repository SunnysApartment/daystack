<?php

namespace App\Livewire;

use App\Models\Circle;
use App\Models\CircleInvite;
use App\Models\CirclePage;
use App\Notifications\CircleInvitation;
use App\Notifications\NewSharedPage;
use App\Support\Outbox;
use Carbon\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One day of a shared journal: everyone's page side by side, once you have written yours. */
class SharedDay extends Component
{
    #[Locked]
    public int $circleId;

    /** Y-m-d, checked when the page opens and again on every save. */
    #[Locked]
    public ?string $day = null;

    public string $body_md = '';

    public string $email = '';

    public ?string $inviteLink = null;

    public string $inviteNote = '';

    public function mount(int $circleId, ?string $day = null): void
    {
        $this->circleId = $circleId;
        $this->circle();
        $this->day = $day ?? $this->today();
        abort_unless($this->writable(), 404);
        $this->body_md = (string) $this->mine()?->body_md;
    }

    /** Loaded through the member's own circles on every call, so a stranger and a removed member both get a 404. */
    private function circle(): Circle
    {
        return Circle::joinedBy(auth()->user())->with('members')->findOrFail($this->circleId);
    }

    private function today(): string
    {
        // Never before the join day, which a move to a later time zone could cause.
        return max(now(auth()->user()->timezone)->toDateString(), $this->joinedOn());
    }

    private function joinedOn(): string
    {
        return $this->circle()->members->firstWhere('id', auth()->id())->pivot->joined_on;
    }

    /** From the day you joined up to today. */
    private function writable(): bool
    {
        return preg_match('/^\d{4}-\d\d-\d\d$/', $this->day) && strtotime($this->day) !== false
            && date('Y-m-d', strtotime($this->day)) === $this->day
            && $this->day >= $this->joinedOn() && $this->day <= $this->today();
    }

    private function mine(): ?CirclePage
    {
        return CirclePage::where('circle_id', $this->circleId)->where('day', $this->day)->where('author_id', auth()->id())->first();
    }

    public function save(): void
    {
        $circle = $this->circle();
        abort_unless($this->writable(), 404);
        $this->validate(['body_md' => 'required|string|max:50000']);

        $page = $this->mine() ?? (new CirclePage)->forceFill(['circle_id' => $circle->id, 'author_id' => auth()->id(), 'day' => $this->day]);
        $page->fill(['body_md' => $this->body_md])->save();

        if ($page->wasRecentlyCreated) {
            $circle->members->where('id', '!=', auth()->id())
                ->filter(fn ($m) => $m->pivot->joined_on <= $this->day)
                ->each(fn ($m) => $m->notify(new NewSharedPage(auth()->user(), $page)));
        }
        $this->dispatch('words-saved');
        $this->dispatch('sound', name: 'publish');
    }

    public function invite(): void
    {
        $circle = $this->circle();
        $this->email = trim($this->email);
        $this->validate(['email' => 'nullable|email|max:255']);
        $this->inviteLink = null;

        if ($circle->members->count() >= Circle::MAX_MEMBERS) {
            $this->inviteNote = 'This journal is full: '.Circle::MAX_MEMBERS.' people is the most.';

            return;
        }
        if (! Outbox::allow(auth()->id())) {
            $this->inviteNote = 'That is enough invitations for today. Try again tomorrow.';

            return;
        }

        $this->inviteLink = route('shared.join', CircleInvite::issue($circle, auth()->user()));
        $sent = filled($this->email) && Outbox::send($this->email, new CircleInvitation(auth()->user(), $circle, $this->inviteLink));
        $this->inviteNote = match (true) {
            $sent => 'Emailed to '.$this->email.'. You can also send them this link yourself:',
            filled($this->email) => 'The email could not be sent. Send them this link yourself:',
            default => 'Send this link to one person. It works once and lasts 14 days:',
        };
        $this->reset('email');
    }

    public function remove(int $userId): void
    {
        $circle = $this->circle();
        abort_unless($circle->keeper()?->is(auth()->user()) && $userId !== auth()->id(), 403);
        $circle->leave($circle->members->firstWhere('id', $userId) ?? abort(404));
    }

    public function leave()
    {
        $this->circle()->leave(auth()->user());

        return $this->redirectRoute('shared', navigate: true);
    }

    public function end()
    {
        $circle = $this->circle();
        abort_unless($circle->keeper()?->is(auth()->user()), 403);
        $circle->end();

        return $this->redirectRoute('shared', navigate: true);
    }

    public function render()
    {
        $circle = $this->circle();
        $day = Carbon::parse($this->day);
        $days = $circle->pages()->where('day', '>=', $this->joinedOn())->whereIn('author_id', $circle->members->pluck('id'));

        return view('livewire.shared-day', [
            'circle' => $circle,
            'isKeeper' => $circle->keeper()?->is(auth()->user()),
            'date' => $day,
            'isToday' => $this->day === $this->today(),
            'before' => $this->day > $this->joinedOn() ? $day->copy()->subDay()->toDateString() : null,
            'after' => $this->day < $this->today() ? $day->copy()->addDay()->toDateString() : null,
            'pages' => CirclePage::readableBy(auth()->user())->where('circle_id', $circle->id)->where('day', $this->day)->get()->keyBy('author_id'),
            // Who has written, never what: this is what "write yours to read it" may give away.
            'wrote' => (clone $days)->where('day', $this->day)->pluck('author_id')->flip(),
            'days' => (clone $days)->selectRaw('day, count(*) as n')->groupBy('day')->orderByDesc('day')->limit(31)->pluck('n', 'day'),
            'mailReady' => Outbox::ready(),
        ]);
    }
}
