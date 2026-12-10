<div>
    @foreach ($books as $book)
        <section class="panel" wire:key="book-{{ $book->id }}">
            <h2 class="entry-title"><a href="{{ route('stories.show', $book) }}">{{ $book->teller_name }}'s stories</a></h2>
            <p class="muted">{{ $book->told_count }} {{ \Illuminate\Support\Str::plural('story', $book->told_count) }} so far{{ $book->paused_at ? ', paused' : '' }}</p>
        </section>
    @endforeach

    <form wire:submit="start" class="entry-editor">
        <h2 class="page-title">Whose stories do you want to keep?</h2>
        <p>They get a private link with the question and type their answer. No account, nothing to install.</p>
        <label for="teller-name">What do you call them?</label>
        <input id="teller-name" type="text" wire:model="teller_name" maxlength="80" dir="auto" autocomplete="off" placeholder="Grandma">
        @error('teller_name') <p class="error" role="alert">{{ $message }}</p> @enderror
        @if ($mailReady)
            <label for="teller-email">Their email (optional)</label>
            <input id="teller-email" type="email" wire:model="teller_email" maxlength="255" autocomplete="off">
            @error('teller_email') <p class="error" role="alert">{{ $message }}</p> @enderror
            <p class="muted">Leave it empty to send the links yourself, on WhatsApp for example.</p>
        @else
            <p class="muted">You'll get a new link here each week to send them, on WhatsApp for example.</p>
        @endif
        <div class="actions"><button type="submit" class="button go">Ask the first question</button></div>
    </form>
</div>
