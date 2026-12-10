<div>
    <h1 class="page-title">{{ $circle->name }}</h1>
    <p class="tagline">{{ $circle->members->pluck('name')->join(', ', ' and ') }}</p>

    <nav class="day-nav" aria-label="Days">
        @if ($before)<a class="button" href="{{ route('shared.show', [$circle, $before]) }}" aria-label="The day before">&lsaquo;</a>@endif
        <h2 class="date">{{ $date->format('l, F j, Y') }}</h2>
        @if ($after)<a class="button" href="{{ route('shared.show', [$circle, $after]) }}" aria-label="The day after">&rsaquo;</a>@endif
    </nav>

    <form wire:submit="save" class="entry-editor short" x-data="{ dirty: false }" x-on:input="dirty = true"
        x-on:words-saved.window="dirty = false" x-on:beforeunload.window="dirty && $event.preventDefault()">
        <label for="shared-body">{{ $isToday ? 'Your version of today' : 'Your version of this day' }}</label>
        <textarea id="shared-body" wire:model="body_md" rows="6" maxlength="50000" dir="auto"></textarea>
        @error('body_md') <p class="error" role="alert">{{ $message }}</p> @enderror
        <div class="actions">
            <button type="submit" class="button go">{{ isset($wrote[auth()->id()]) ? 'Save changes' : 'Add my page' }}</button>
            <span role="status" x-data="{ saved: false }" x-on:words-saved.window="saved = true" x-on:input.window="saved = false" x-show="saved" x-cloak class="saved-note">Saved</span>
        </div>
    </form>

    <div class="side-by-side">
        @foreach ($circle->members->where('id', '!=', auth()->id()) as $member)
            <article class="entry" wire:key="page-{{ $member->id }}">
                <header class="entry-head"><span>{{ $member->name }}</span></header>
                <div class="entry-box">
                    @if ($page = $pages[$member->id] ?? null)
                        <div class="entry-body prose" dir="auto">{!! \App\Support\Markdown::toHtml($page->body_md) !!}</div>
                    @elseif (isset($wrote[$member->id]))
                        <p class="muted">{{ $member->name }} has written. Add your page to read it.</p>
                    @else
                        <p class="muted">Nothing yet.</p>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
    @if ($circle->members->count() === 1)
        <p class="notice">It's just you so far. Invite someone below.</p>
    @endif

    @if ($days->isNotEmpty())
        <section class="panel">
            <h2 class="entry-title">Days you've kept</h2>
            <ul class="plain">
                @foreach ($days as $d => $n)
                    <li><a href="{{ route('shared.show', [$circle, $d]) }}">{{ \Carbon\Carbon::parse($d)->format('l, F j, Y') }}</a> <span class="muted">{{ $n }} {{ \Illuminate\Support\Str::plural('page', $n) }}</span></li>
                @endforeach
            </ul>
        </section>
    @endif

    <form wire:submit="invite" class="entry-editor">
        <h2 class="page-title">Invite someone</h2>
        <p>They'll see pages from the day they join, not the ones before.</p>
        @if ($mailReady)
            <label for="invite-email">Their email (optional)</label>
            <input id="invite-email" type="email" wire:model="email" maxlength="255" autocomplete="off">
            @error('email') <p class="error" role="alert">{{ $message }}</p> @enderror
        @endif
        <div class="actions"><button type="submit" class="button go">Make an invitation</button></div>
        <div aria-live="polite">
            @if ($inviteNote)
                <p class="notice">{{ $inviteNote }}</p>
            @endif
            @if ($inviteLink)
                <x-copy-link :url="$inviteLink" label="Invitation link" />
            @endif
        </div>
    </form>

    <details class="panel">
        <summary>Leave or manage</summary>
        <p>If you leave, the pages you wrote here move to your own journal as private entries. The others won't be able to read them any more.</p>
        <div class="actions">
            <button type="button" class="button" wire:click="leave" wire:confirm="Leave {{ $circle->name }}? Your pages move to your own journal.">Leave this journal</button>
            @if ($isKeeper)
                @foreach ($circle->members->where('id', '!=', auth()->id()) as $member)
                    <button type="button" class="button" wire:key="remove-{{ $member->id }}" wire:click="remove({{ $member->id }})"
                        wire:confirm="Remove {{ $member->name }}? Their pages move to their own journal.">Remove {{ $member->name }}</button>
                @endforeach
                <button type="button" class="button" wire:click="end" wire:confirm="End {{ $circle->name }} for everyone? Each person's pages move to their own journal.">End it for everyone</button>
            @endif
        </div>
    </details>
</div>
