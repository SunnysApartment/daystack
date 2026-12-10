<form wire:submit="submit" class="comment-form">
    <label for="comment-body">{{ $label }}</label>
    <textarea id="comment-body" wire:model="body" rows="4" maxlength="10000" required></textarea>
    @error('body') <p class="error" role="alert">{{ $message }}</p> @enderror
    <div class="actions">
        <button type="submit" class="button">Post comment</button>
        @if ($replyTo !== null)
            <button type="button" class="button" wire:click="cancelReply">Cancel</button>
        @endif
    </div>
</form>
