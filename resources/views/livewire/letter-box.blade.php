<div>
    @if ($open->isNotEmpty())
        <section class="panel">
            <h2 class="entry-title">Open</h2>
            <ul class="plain">
                @foreach ($open as $letter)
                    <li wire:key="open-{{ $letter->id }}"><a href="{{ route('letters.show', $letter) }}" dir="auto">{{ $letter->title }}</a>
                        <span class="muted">{{ $letter->toSelf() ? 'to yourself' : 'to '.$letter->recipient_name }}, opened {{ \Carbon\Carbon::parse($letter->opens_on)->format('F j, Y') }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    <form wire:submit="seal" class="entry-editor" x-data="{ dirty: false }" x-on:input="dirty = true"
        x-on:words-saved.window="dirty = false" x-on:beforeunload.window="dirty && $event.preventDefault()">
        <h2 class="page-title">Write a letter</h2>
        <div role="radiogroup" aria-label="Who is it for?">
            <label class="pick"><input type="radio" wire:model.live="to" value="me"> To myself</label>
            <label class="pick"><input type="radio" wire:model.live="to" value="other"> To someone else</label>
        </div>
        @if ($to === 'other')
            <label for="letter-name">Their name</label>
            <input id="letter-name" type="text" wire:model="recipient_name" maxlength="80" dir="auto" autocomplete="off">
            @error('recipient_name') <p class="error" role="alert">{{ $message }}</p> @enderror
            <label for="letter-email">Their email</label>
            <input id="letter-email" type="email" wire:model="recipient_email" maxlength="255" autocomplete="off">
            @error('recipient_email') <p class="error" role="alert">{{ $message }}</p> @enderror
            <p class="muted">{{ $mailReady ? "They get a private link on the day. They don't need an account." : "This site can't send email yet. On the day, you'll get a link here to send them yourself." }}</p>
        @endif
        <label for="letter-day">Opens on</label>
        <input id="letter-day" type="date" wire:model="opens_on" min="{{ $first }}">
        @error('opens_on') <p class="error" role="alert">{{ $message }}</p> @enderror
        <label for="letter-title">What's written on the envelope</label>
        <input id="letter-title" type="text" wire:model="title" maxlength="200" dir="auto" autocomplete="off" placeholder="For your 18th birthday">
        @error('title') <p class="error" role="alert">{{ $message }}</p> @enderror
        <label for="letter-body">The letter</label>
        <textarea id="letter-body" wire:model="body_md" rows="12" maxlength="100000" dir="auto"></textarea>
        @error('body_md') <p class="error" role="alert">{{ $message }}</p> @enderror
        <p class="muted">Once it's sealed, nobody can read or change it until that day, and that includes you.</p>
        <div class="actions"><button type="submit" class="button go" wire:confirm="Seal this letter? You won't be able to read or change it until its day.">Seal it</button></div>
        <div aria-live="polite">@if ($notice)<p class="notice">{{ $notice }}</p>@endif</div>
    </form>

    @if ($sealed->isNotEmpty())
        <section class="panel">
            <h2 class="entry-title">Sealed</h2>
            <ul class="rows">
                @foreach ($sealed as $letter)
                    <li wire:key="sealed-{{ $letter->id }}">
                        <span><b dir="auto">{{ $letter->title }}</b><br><span class="muted">{{ $letter->toSelf() ? 'To yourself' : 'To '.$letter->recipient_name }}, opens {{ \Carbon\Carbon::parse($letter->opens_on)->format('F j, Y') }}</span></span>
                        <button type="button" class="button" wire:click="delete({{ $letter->id }})" wire:confirm="Throw this letter away for good, unopened?" aria-label="Throw away: {{ $letter->title }}">Throw away</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
