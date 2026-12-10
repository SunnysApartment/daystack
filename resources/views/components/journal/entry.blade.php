@props(['post', 'single' => false])
{{-- One entry in the classic journal box. $single is the entry's own page: the title (or date) becomes the h1. --}}
@php
    $author = $post->author;
    $url = route('post.show', [$author->username, $post->slug]);
    $at = $post->published_at?->copy()->timezone($author->timezone); // null for the writer's own draft
    $lock = match ($post->visibility) {
        \App\Enums\Visibility::Private => '🔒 Private',
        \App\Enums\Visibility::Friends => '👥 Friends',
        default => null,
    };
@endphp
<article class="entry">
    <header class="entry-head">
        <a href="{{ route('profile', $author->username) }}">{{ $author->name }}</a>
        @if ($at)
            <a href="{{ $url }}"><time datetime="{{ $post->published_at->toIso8601String() }}">{{ $at->format('F j, Y, g:i A') }}</time></a>
        @else
            <span>Draft — not published</span>
        @endif
    </header>
    <div class="entry-box">
        @if ($author->avatar_path)
            <img class="pic" src="{{ $author->avatarUrl() }}" alt="" width="54" height="54">
        @else
            <span class="pic" style="--hue: {{ ($author->id * 47) % 360 }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($author->name, 0, 1)) }}</span>
        @endif
        @if ($single)
            <h1 class="entry-title">{{ $post->displayTitle() }}</h1>
        @elseif (filled($post->title))
            <h3 class="entry-title"><a href="{{ $url }}">{{ $post->title }}</a></h3>
        @endif
        <div class="entry-body prose">{!! \App\Support\Markdown::toHtml($post->body_md) !!}</div>
        @if ($post->mood || $post->music)
            <p class="entry-meta">
                @if ($post->mood)<span>Current mood: <b>{{ $post->mood }}</b></span>@endif
                @if ($post->music)<span>Current music: <b>{{ $post->music }}</b></span>@endif
            </p>
        @endif
        <footer class="entry-foot">
            @if ($lock)<span class="lock">{{ $lock }}</span>@endif
            @unless ($single)
                <a href="{{ $url }}#comments">{{ $post->comment_count }} {{ \Illuminate\Support\Str::plural('comment', $post->comment_count) }}</a>
                @if (auth()->id() === $post->author_id)<a href="{{ route('write.edit', $post) }}">Edit</a>@endif
            @endunless
            {{ $slot }}
        </footer>
    </div>
</article>
