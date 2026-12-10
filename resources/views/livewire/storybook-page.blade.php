<div>
    <h1 class="page-title">{{ $book->teller_name }}'s stories</h1>
    <p class="tagline">{{ match (true) {
        (bool) $book->paused_at => 'Paused. No new questions until you start again.',
        $book->teller_email && $mailReady => 'A new question is emailed every week, once the first is answered.',
        default => 'A new question appears here every week for you to send, once the first is answered.',
    } }}</p>
    <div aria-live="polite">@if ($notice)<p class="notice">{{ $notice }}</p>@endif</div>

    @if ($waiting->isNotEmpty())
        <section class="panel">
            <h2 class="entry-title">Waiting for an answer</h2>
            @foreach ($waiting as $story)
                <div class="waiting" wire:key="waiting-{{ $story->id }}">
                    <p dir="auto"><b>{{ $story->question }}</b><br>
                        <span class="muted">{{ $story->emailed_at ? 'Emailed '.$story->emailed_at->format('F j') : 'Send '.$book->teller_name.' this link' }}</span></p>
                    <x-copy-link :url="$story->link()" :label="'Link for: '.$story->question" />
                    <button type="button" class="linkish" wire:click="removeQuestion({{ $story->id }})" wire:confirm="Take this question back? Its link will stop working.">Take it back</button>
                </div>
            @endforeach
        </section>
    @endif

    @foreach ($told as $story)
        <article class="entry" wire:key="told-{{ $story->id }}">
            <header class="entry-head"><span>{{ $book->teller_name }}</span><span>{{ $story->answered_at->format('F j, Y') }}</span></header>
            <div class="entry-box">
                <h2 class="entry-title" dir="auto">{{ $story->question }}</h2>
                <div class="told" dir="auto">{{ $story->body_md }}</div>
            </div>
        </article>
    @endforeach

    @if ($told->isNotEmpty())
        <p class="cta"><a class="button go" href="{{ route('stories.print', $book) }}">Make the book</a></p>
    @endif

    <form wire:submit="addQuestion" class="entry-editor">
        <h2 class="page-title">Ask your own question</h2>
        <label for="own-question">Your question</label>
        <input id="own-question" type="text" wire:model="question" maxlength="300" dir="auto" autocomplete="off" placeholder="What happened to the blue car?">
        @error('question') <p class="error" role="alert">{{ $message }}</p> @enderror
        @if ($queued->isNotEmpty())
            <ul class="rows">
                @foreach ($queued as $story)
                    <li wire:key="queued-{{ $story->id }}"><span dir="auto">{{ $story->question }}</span>
                        <button type="button" class="button" wire:click="removeQuestion({{ $story->id }})" aria-label="Remove: {{ $story->question }}">Remove</button></li>
                @endforeach
            </ul>
        @endif
        <div class="actions">
            <button type="submit" class="button">Save for next time</button>
            <button type="button" class="button" wire:click="askNow">Ask the next one now</button>
        </div>
    </form>

    <details class="panel">
        <summary>Pause or delete</summary>
        <div class="actions">
            <button type="button" class="button" wire:click="togglePause">{{ $book->paused_at ? 'Start again' : 'Pause the questions' }}</button>
            <button type="button" class="button" wire:click="delete" wire:confirm="Delete {{ $book->teller_name }}'s stories for good? Every answer goes with them.">Delete these stories</button>
        </div>
    </details>
</div>
