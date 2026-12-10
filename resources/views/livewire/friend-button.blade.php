<div class="friend">
    @unless ($self)
        <button type="button" wire:click="toggle" class="button" aria-pressed="{{ $friend ? 'true' : 'false' }}">{{ $friend ? 'Remove friend' : 'Add friend' }}</button>
    @endunless
</div>
