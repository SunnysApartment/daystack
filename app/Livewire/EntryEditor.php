<?php

namespace App\Livewire;

use App\Actions\StoreEntryImage;
use App\Actions\TidyText;
use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Models\Post;
use App\Support\Moods;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use RuntimeException;

class EntryEditor extends Component
{
    use WithFileUploads;

    /** Null while writing a new entry; set by the server after the first save. */
    #[Locked]
    public ?int $postId = null;

    public string $title = '';

    public string $body_md = '';

    public string $mood = '';

    public string $music = '';

    public string $visibility = 'private';

    /** Y-m-d\TH:i in the writer's time zone, or null to post now. */
    public ?string $publishAt = null;

    public $picture;

    public string $notice = '';

    /** Claude's suggestion, held for review; never written to body_md until the writer says so. */
    public ?string $tidied = null;

    public string $tidyMessage = '';

    public function mount(?int $postId = null): void
    {
        $this->postId = $postId;
        $this->visibility = auth()->user()?->default_visibility?->value ?? Visibility::Private->value;

        if ($post = $this->entry()) {
            $this->title = (string) $post->title;
            $this->body_md = (string) $post->body_md;
            $this->mood = (string) $post->mood;
            $this->music = (string) $post->music;
            $this->visibility = $post->visibility->value;
            // Only a time that has not come yet is a schedule worth showing.
            $this->publishAt = $post->status === PostStatus::Published && $post->published_at?->isFuture()
                ? $post->published_at->copy()->timezone($this->timezone())->format('Y-m-d\TH:i') : null;
        } else {
            $this->authorizeWrite();
        }
    }

    private function timezone(): string
    {
        return auth()->user()->timezone ?: config('app.timezone');
    }

    /** Never trust the prop: the entry is loaded again, through the writer's own entries, on every call. */
    private function entry(): ?Post
    {
        if ($this->postId === null) {
            return null;
        }

        $post = Post::query()->where('author_id', auth()->id())->find($this->postId) ?? abort(403);
        Gate::authorize('update', $post);

        return $post;
    }

    private function authorizeWrite(): ?Post
    {
        abort_unless(auth()->check(), 403);
        $post = $this->entry();
        if (! $post) {
            Gate::authorize('create', Post::class);
        }

        return $post;
    }

    public function save(string $as)
    {
        abort_unless(in_array($as, ['publish', 'draft'], true), 422);
        $post = $this->authorizeWrite();

        $this->title = trim($this->title);
        $rules = [
            'title' => ['nullable', 'string', 'max:200'],
            'body_md' => ['required', 'string', 'max:100000'],
            'mood' => ['nullable', 'string', 'max:40'],
            'music' => ['nullable', 'string', 'max:120'],
            'visibility' => ['required', Rule::enum(Visibility::class)],
        ];
        if ($as === 'publish' && filled($this->publishAt)) {
            // Both sides are plain local clock times, so the comparison needs no time zone maths.
            $rules['publishAt'] = ['date_format:Y-m-d\TH:i', 'after:'.now($this->timezone())->format('Y-m-d\TH:i')];
        }
        $this->validate($rules);

        $post ??= (new Post)->forceFill(['author_id' => auth()->id()]);
        $post->fill([
            'title' => filled($this->title) ? $this->title : null,
            'body_md' => $this->body_md,
            'mood' => filled($this->mood) ? trim($this->mood) : null,
            'music' => filled($this->music) ? trim($this->music) : null,
            'visibility' => Visibility::from($this->visibility),
            'status' => $as === 'publish' ? PostStatus::Published : PostStatus::Draft,
        ]);
        if ($as === 'publish') {
            if (filled($this->publishAt)) {
                $post->published_at = Carbon::createFromFormat('Y-m-d\TH:i', $this->publishAt, $this->timezone())->utc();
            } elseif ($post->published_at?->isFuture()) {
                $post->published_at = null; // a scheduled entry posted now: the model stamps "now"
            } // an entry that was live before keeps its date (moved to drafts and back); a first publish gets "now"
        }
        $post->save();
        app(StoreEntryImage::class)->link($post);

        $this->postId = $post->id;

        if ($as === 'publish') {
            $this->dispatch('sound', name: 'publish');

            return $this->redirect(route('post.show', [auth()->user()->username, $post->slug]), navigate: true); // in place, so the chime is not cut off
        }

        $this->notice = 'Draft saved';
        $this->dispatch('entry-saved'); // the page drops its unsaved-text backup
        $this->dispatch('sound', name: 'click');
    }

    public function delete()
    {
        $post = $this->entry() ?? abort(403);
        Gate::authorize('delete', $post);
        $post->delete();

        return $this->redirect(route('profile', auth()->user()->username), navigate: true);
    }

    public function updatedPicture(): void
    {
        $this->authorizeWrite();
        try {
            $attachment = app(StoreEntryImage::class)->store($this->picture, auth()->user());
        } finally {
            $this->reset('picture'); // the temporary upload is not kept in the component
        }

        $this->body_md .= "\n\n![](".route('media', $attachment, false).')';
    }

    public function tidy(): void
    {
        $this->authorizeWrite();
        abort_unless(filled(config('services.anthropic.key')), 403);
        $this->tidied = null;
        $this->tidyMessage = '';

        if (mb_strlen($this->body_md) > TidyText::MAX_CHARS) {
            $this->tidyMessage = "That's too long to tidy at once.";

            return;
        }
        if (trim($this->body_md) === '') {
            return;
        }

        $key = 'tidy:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, TidyText::PER_HOUR)) {
            $this->tidyMessage = 'You have tidied too many times this hour. Try again later.';

            return;
        }
        RateLimiter::hit($key, 3600);

        try {
            $this->tidied = app(TidyText::class)->handle($this->body_md);
        } catch (RuntimeException) {
            $this->tidyMessage = "Couldn't tidy right now. Your words are unchanged.";
            $this->dispatch('sound', name: 'error');
        }
    }

    public function useTidied(): void
    {
        $this->authorizeWrite();
        if ($this->tidied !== null) {
            $this->body_md = $this->tidied;
        }
        $this->tidied = null;
        $this->dispatch('focus-body');
    }

    public function keepMine(): void
    {
        $this->tidied = null;
        $this->dispatch('focus-body');
    }

    public function render()
    {
        return view('livewire.entry-editor', ['moods' => Moods::LIST, 'canTidy' => filled(config('services.anthropic.key')),
            // On a live entry "Save draft" takes it off the journal, so the button says so.
            'isLive' => $this->postId && Post::query()->where('author_id', auth()->id())->whereKey($this->postId)->live()->exists()]);
    }
}
