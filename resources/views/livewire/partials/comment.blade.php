<div class="comment" id="comment-{{ $comment->id }}" wire:key="comment-{{ $comment->id }}">
    @if ($comment->removed_at)
        <p class="muted"><em>comment removed</em></p>
    @else
        <div class="comment-body prose">{!! \App\Support\Markdown::toHtml($comment->body_md) !!}</div>
        <div class="entry-foot">
            <a href="{{ route('profile', $comment->author->username) }}">{{ $comment->author->name }}</a>
            at {{ $comment->created_at->copy()->timezone($comment->author->timezone)->format('F j, Y g:i A') }}
            @if ($canComment && $depth < \App\Livewire\CommentThread::MAX_DEPTH)
                &nbsp;|&nbsp; <button type="button" class="linkish" wire:click="startReply({{ $comment->id }})">Reply</button>
            @endif
            @if ($moderates || auth()->id() === $comment->author_id)
                &nbsp;|&nbsp; <button type="button" class="linkish" wire:click="remove({{ $comment->id }})" wire:confirm="Remove this comment?">Remove</button>
            @endif
        </div>
    @endif

    @if ($replyTo === $comment->id && $canComment)
        @include('livewire.partials.comment-form', ['label' => 'Reply to '.($comment->removed_at ? 'this comment' : $comment->author->name)])
    @endif

    @if ($byParent->has($comment->id))
        <div class="replies">
            @foreach ($byParent->get($comment->id) as $child)
                @include('livewire.partials.comment', ['comment' => $child, 'depth' => $depth + 1])
            @endforeach
        </div>
    @endif
</div>
