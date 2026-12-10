{{-- The x-data holds no server values, so a re-render never resets it. The backup lives in this browser only, keyed by member
     and entry; it is dropped after a save, a publish or a delete. --}}
<form wire:submit.prevent class="entry-editor"
    x-data="{
        saved: '',
        restore: null,
        key(id) { return 'daystack-entry-{{ auth()->id() }}-' + (id ?? this.$wire.postId ?? 'new') },
        keep(text) { try { text === this.saved ? localStorage.removeItem(this.key()) : localStorage.setItem(this.key(), text) } catch (e) {} },
        forget() { try { localStorage.removeItem(this.key('new')); localStorage.removeItem(this.key()) } catch (e) {} },
        text() { return document.getElementById('entry-body')?.value ?? this.saved }, // gone after an in-place page change
        init() {
            // init runs before the textarea is set up, so the server copy comes from $wire, not the DOM.
            this.saved = this.$wire.body_md;
            try { const copy = localStorage.getItem(this.key()); if (copy !== null && copy !== this.saved) this.restore = copy } catch (e) {}
            window.addEventListener('beforeunload', (e) => { if (this.text() !== this.saved) { e.preventDefault(); e.returnValue = '' } });
            this.$wire.$interceptRequest(({ onRedirect }) => onRedirect(() => { this.forget(); this.saved = this.text() }));
        },
        afterSave() {
            this.forget();
            this.saved = this.text();
            // A new entry now has an address: a reload or an expired page comes back to it, not to a blank page.
            if (location.pathname === '{{ route('write', [], false) }}') history.replaceState(null, '', '{{ url('/write') }}/' + this.$wire.postId);
        },
    }"
    x-on:entry-saved.window="afterSave()">
    <h1 class="page-title">{{ $postId ? 'Edit entry' : 'Write' }}</h1>

    <p class="notice" role="status" x-show="restore !== null" x-cloak>
        This browser kept text you had not saved.
        <button type="button" class="linkish" x-on:click="$wire.body_md = restore; restore = null">Bring it back</button>
        &middot; <button type="button" class="linkish" x-on:click="restore = null; forget()">Throw it away</button>
    </p>

    <label for="entry-body">What happened today?</label>
    <textarea id="entry-body" name="body_md" wire:model="body_md" rows="16" maxlength="100000" autofocus @readonly($tidied !== null)
        wire:loading.attr="readonly" wire:target="tidy" x-on:input="keep($event.target.value)"
        x-on:focus-body.window="document.getElementById('entry-body').focus()"></textarea>
    @error('body_md') <p class="error" role="alert">{{ $message }}</p> @enderror

    @if ($canTidy)
        <div class="tidy">
            <button type="button" class="button" wire:click="tidy" wire:loading.attr="disabled" wire:target="tidy">✨ Tidy it up</button>
            <span wire:loading wire:target="tidy" role="status">Tidying…</span>
            <p class="tidy-note">Your text is sent to Claude to tidy it. It is not shown to anyone.</p>
        </div>
        <div aria-live="polite" class="tidy-live">
            @if ($tidyMessage)
                <p class="error" role="alert">{{ $tidyMessage }}</p>
            @endif
            @if ($tidied !== null)
                <div class="tidy-result" tabindex="-1" role="group" aria-label="Tidied version for review"
                    x-data x-init="$nextTick(() => $el.focus())">
                    <div class="tidy-pane">
                        <h2 id="tidy-yours">Yours</h2>
                        <div class="tidy-text" role="region" aria-labelledby="tidy-yours" tabindex="0">{{ $body_md }}</div>
                    </div>
                    <div class="tidy-pane">
                        <h2 id="tidy-tidied">Tidied</h2>
                        <div class="tidy-text" role="region" aria-labelledby="tidy-tidied" tabindex="0">{{ $tidied }}</div>
                    </div>
                    <p class="tidy-note" style="grid-column: 1 / -1">Choose one to keep editing.</p>
                    <div class="actions">
                        <button type="button" class="button go" wire:click="useTidied">Use this</button>
                        <button type="button" class="button" wire:click="keepMine">Keep mine</button>
                    </div>
                </div>
            @endif
        </div>
    @endif

    <label for="entry-picture">Add a picture</label>
    <input id="entry-picture" type="file" wire:model="picture" accept="image/png,image/jpeg,image/gif,image/webp">
    @error('picture') <p class="error" role="alert">{{ $message }}</p> @enderror

    <label for="entry-mood">Current mood</label>
    <input id="entry-mood" name="mood" type="text" wire:model="mood" list="moods" maxlength="40" autocomplete="off">
    <datalist id="moods">
        @foreach ($moods as $mood)
            <option value="{{ $mood }}"></option>
        @endforeach
    </datalist>
    @error('mood') <p class="error" role="alert">{{ $message }}</p> @enderror

    <label for="entry-music">Current music</label>
    <input id="entry-music" name="music" type="text" wire:model="music" maxlength="120">
    @error('music') <p class="error" role="alert">{{ $message }}</p> @enderror

    <label for="entry-visibility">Who can read this</label>
    <select id="entry-visibility" name="visibility" wire:model="visibility">
        <option value="private">🔒 Private</option>
        <option value="friends">👥 Friends</option>
        <option value="public">🌐 Public</option>
    </select>
    @error('visibility') <p class="error" role="alert">{{ $message }}</p> @enderror

    <label for="entry-title">Title (optional)</label>
    <input id="entry-title" name="title" type="text" wire:model="title" maxlength="200">
    @error('title') <p class="error" role="alert">{{ $message }}</p> @enderror

    <div x-data="{ later: @js(filled($publishAt)) }">
        <p><a href="#" x-show="! later" x-on:click.prevent="later = true">Post later</a></p>
        <div x-show="later" x-cloak>
            <label for="entry-publish-at">Post on (your time zone)</label>
            <input id="entry-publish-at" name="publishAt" type="datetime-local" wire:model="publishAt">
            @error('publishAt') <p class="error" role="alert">{{ $message }}</p> @enderror
        </div>
    </div>

    <div class="actions">
        <button type="button" class="button go" wire:click="save('publish')">Post to journal</button>
        <button type="button" class="button" wire:click="save('draft')">{{ $isLive ? 'Move to drafts' : 'Save draft' }}</button>
        @if ($postId)
            <button type="button" class="button" wire:click="delete" wire:confirm="Delete this entry for good?">Delete</button>
        @endif
    </div>
    @if ($notice)
        <p class="notice" role="status">{{ $notice }}</p>
    @endif
</form>
