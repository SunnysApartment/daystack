<div>
    @if (! $ready)
        <p class="notice">This isn't switched on for the site yet.</p>
    @elseif (! $enabled)
        <section class="panel">
            <h2 class="entry-title">Before you turn this on</h2>
            <p>To answer a question, Daystack sends your journal entries, private ones included, to Claude, an AI made by Anthropic. It happens only when you ask something.</p>
            <ul>
                <li>Only entries you posted are sent. Your drafts, your sealed letters, your shared journals and your friends' entries are not.</li>
                <li>Daystack doesn't keep your questions or the answers.</li>
                <li>It can be wrong. Every answer links to the entries it used, so you can check.</li>
            </ul>
            <p class="cta"><button type="button" class="button go" wire:click="enable">Turn it on for my journal</button></p>
        </section>
    @else
        <form wire:submit="ask" class="entry-editor short">
            <label for="ask-question">Your question</label>
            <textarea id="ask-question" wire:model="question" rows="3" maxlength="500" dir="auto" placeholder="When was I last this tired, and what helped?"></textarea>
            @error('question') <p class="error" role="alert">{{ $message }}</p> @enderror
            <div class="actions">
                <button type="submit" class="button go" wire:loading.attr="disabled" wire:target="ask">Ask</button>
                <span class="saved-note" role="status" wire:loading wire:target="ask">Reading your journal…</span>
            </div>
            @if ($problem) <p class="error" role="alert">{{ $problem }}</p> @endif
        </form>

        <div aria-live="polite">
            @if ($linked)
                <article class="entry">
                    <div class="entry-box">
                        <h2 class="entry-title" dir="auto">{{ $asked }}</h2>
                        <div class="told" dir="auto">{{ $linked }}</div>
                        <footer class="entry-foot">{{ $scope }} Written by AI, so check the entries it links to.</footer>
                    </div>
                </article>
            @endif
        </div>
        <p><button type="button" class="linkish" wire:click="disable">Turn this off for my journal</button></p>
    @endif
</div>
