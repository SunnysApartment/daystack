<?php

namespace App\Livewire;

use App\Actions\AskJournal as Ask;
use App\Models\Post;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

class AskJournal extends Component
{
    public string $question = '';

    /** The question the answer on the page belongs to. */
    #[Locked]
    public string $asked = '';

    #[Locked]
    public string $answer = '';

    #[Locked]
    public string $scope = '';

    public string $problem = '';

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);
    }

    public function enable(): void
    {
        abort_unless($me = auth()->user(), 403);
        $me->forceFill(['ask_enabled_at' => now()])->save();
    }

    public function disable(): void
    {
        abort_unless($me = auth()->user(), 403);
        $me->forceFill(['ask_enabled_at' => null])->save();
        $this->reset();
    }

    public function ask(): void
    {
        abort_unless(($me = auth()->user()) && $me->ask_enabled_at && filled(config('services.anthropic.key')), 403);
        $this->question = trim($this->question);
        $this->validate(['question' => 'required|string|max:500']);
        $this->reset('answer', 'asked', 'scope', 'problem');

        if (! Post::where('author_id', $me->id)->live()->exists()) {
            $this->problem = 'Your journal is empty. Write a few entries first.';

            return;
        }
        if (RateLimiter::tooManyAttempts('ask:'.$me->id, Ask::PER_DAY) || RateLimiter::tooManyAttempts('ask', Ask::SITE_PER_DAY)) {
            $this->problem = 'That is enough questions for today. Try again tomorrow.';

            return;
        }
        RateLimiter::hit('ask:'.$me->id, 86400);
        RateLimiter::hit('ask', 86400);

        try {
            $result = app(Ask::class)->handle($me, $this->question);
        } catch (RuntimeException) {
            $this->problem = "Couldn't get an answer right now. Try again in a minute.";
            $this->dispatch('sound', name: 'error');

            return;
        }
        $this->asked = $this->question;
        $this->answer = $result['answer'];
        $this->scope = $result['read'] === $result['total'] ? "Read all {$result['total']} of your entries."
            : "Read {$result['read']} of your {$result['total']} entries, the closest to your question first.";
        $this->question = '';
        $this->dispatch('sound', name: 'comment');
    }

    /** Plain text with each [#12] turned into a link, but only for the member's own entries; other numbers are dropped. */
    private function linked(): HtmlString
    {
        preg_match_all('/#(\d{1,18})/', $this->answer, $m);
        $posts = Post::where('author_id', auth()->id())->whereIn('id', $m[1])->with('author')->get()->keyBy('id');
        $link = fn (string $id) => ($p = $posts[(int) $id] ?? null)
            ? '<a href="'.e(route('post.show', [$p->author->username, $p->slug])).'">'.e($p->published_at->copy()->timezone($p->author->timezone)->format('F j, Y')).'</a>' : '';

        return new HtmlString(preg_replace_callback('/\s*\[((?:#\d{1,18}[,;\s]*)+)\]/', function (array $hit) use ($link) {
            preg_match_all('/\d+/', $hit[1], $ids);
            $links = array_filter(array_map($link, array_unique($ids[0])));

            return $links ? ' ('.implode(', ', $links).')' : '';
        }, e($this->answer)));
    }

    public function render()
    {
        return view('livewire.ask-journal', [
            'ready' => filled(config('services.anthropic.key')),
            'enabled' => (bool) auth()->user()->ask_enabled_at,
            'linked' => $this->answer === '' ? null : $this->linked(),
        ]);
    }
}
