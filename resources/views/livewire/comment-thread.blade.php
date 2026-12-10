<div class="thread">
    <h2 class="date">{{ $post->comment_count }} {{ \Illuminate\Support\Str::plural('comment', $post->comment_count) }}</h2>
    @forelse ($byParent->get(0, collect()) as $comment)
        @include('livewire.partials.comment', ['comment' => $comment, 'depth' => 1])
    @empty
        <p class="empty">No comments yet.</p>
    @endforelse

    @if ($replyTo === null)
        @if ($canComment)
            @include('livewire.partials.comment-form', ['label' => 'Leave a comment'])
        @else
            @guest
                <p><a href="{{ route('sign-in') }}">Sign in to comment</a></p>
            @else
                <p class="muted">{{ auth()->user()->blocked_at ? "You can't do that with this account." : 'Verify your email to comment.' }}</p>
            @endguest
        @endif
    @endif
</div>
