@extends('layouts.blog')
@section('title', $user->name.' | Daystack')
@section('content')
    <h1 class="page-title">{{ $user->name }}'s journal</h1>
    <p class="tagline">&#64;{{ $user->username }}</p>
    <nav class="tabs" aria-label="Journal">
        <a href="{{ route('profile', $user->username) }}" @unless ($activity) aria-current="page" @endunless>Entries</a>
        <a href="{{ route('profile', ['username' => $user->username, 'tab' => 'activity']) }}" @if ($activity) aria-current="page" @endif>Comments</a>
    </nav>
    @if ($day || $month)
        <p class="filter">Showing {{ ($day ?? $month)->format($day ? 'F j, Y' : 'F Y') }} &middot; <a href="{{ route('profile', $user->username) }}">show all</a></p>
    @endif
    @if ($activity)
        @forelse ($items as $comment)
            <article class="entry">
                <div class="entry-box">
                    <div class="entry-body">{{ \Illuminate\Support\Str::limit($comment->body_md, 240) }}</div>
                    <div class="entry-foot">
                        <span>on <a href="{{ route('post.show', [$comment->post->author->username, $comment->post->slug]) }}">{{ $comment->post->displayTitle() }}</a></span>
                        <span>{{ $comment->created_at->copy()->timezone($user->timezone)->format('F j, Y g:i A') }}</span>
                    </div>
                </div>
            </article>
        @empty
            <p class="empty">No recent comments.</p>
        @endforelse
        <nav class="pager" aria-label="Pages">
            @if ($items->previousPageUrl())<a class="button" href="{{ $items->previousPageUrl() }}" rel="prev">&larr; Newer</a>@endif
            @if ($items->nextPageUrl())<a class="button" href="{{ $items->nextPageUrl() }}" rel="next">Older &rarr;</a>@endif
        </nav>
    @else
        <x-journal.days :posts="$items" :empty="$owner ? 'No entries yet. Your first one is a click away: Write, in the bar above.' : 'Nothing here yet.'" />
    @endif
@endsection
@section('sidebar')
    @php($links = collect($user->links ?? [])->map(fn ($l) => is_array($l) ? ['label' => $l['label'] ?? $l['url'] ?? '', 'url' => $l['url'] ?? ''] : ['label' => $l, 'url' => $l])
        ->filter(fn ($l) => preg_match('#^https?://#i', $l['url'])))
    <div class="side-block">
        <h2 class="sh">About</h2>
        <div class="me">
            @if ($user->avatar_path)
                <img class="pic" src="{{ asset('storage/'.$user->avatar_path) }}" alt="" width="54" height="54">
            @else
                <span class="pic" style="--hue: {{ ($user->id * 47) % 360 }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
            @endif
            <div><b>{{ $user->name }}</b><br><span class="muted">&#64;{{ $user->username }}</span></div>
        </div>
        @if (($user->bio ?? '') !== '')<p class="bio">{{ $user->bio }}</p>@endif
        @if ($links->isNotEmpty())
            <ul class="plain">@foreach ($links as $l)<li><a href="{{ $l['url'] }}" rel="nofollow noopener" target="_blank">{{ $l['label'] }}</a></li>@endforeach</ul>
        @endif
        @auth
            @unless ($owner)
                <livewire:friend-button :user-id="$user->id" :key="'friend-'.$user->id" />
            @endunless
        @endauth
    </div>
    @if ($owner)
        @if ($drafts->isNotEmpty())
            <div class="side-block">
                <h2 class="sh">Drafts</h2>
                <ul class="plain">
                    @foreach ($drafts as $draft)
                        <li>
                            <a href="{{ route('write.edit', $draft) }}">{{ $draft->displayTitle() }}</a>
                            @if ($draft->status === \App\Enums\PostStatus::Published && $draft->published_at?->isFuture())
                                <br><span class="muted">posts {{ $draft->published_at->copy()->timezone($user->timezone)->format('M j, g:i A') }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="side-block">
            <h2 class="sh">My friends</h2>
            @forelse ($friends as $friend)
                @if ($loop->first)<ul class="plain">@endif
                <li><a href="{{ route('profile', $friend->username) }}">{{ $friend->name }}</a></li>
                @if ($loop->last)</ul>@endif
            @empty
                <p class="muted">No friends yet. Add someone from their journal.</p>
            @endforelse
        </div>
    @endif
    @if ($archives->isNotEmpty())
        <div class="side-block">
            <h2 class="sh">Calendar</h2>
            <x-journal.calendar :user="$user" :month="$calendarMonth" :post-days="$postDays" :day="$day" />
        </div>
        <div class="side-block">
            <h2 class="sh">Archives</h2>
            <ul class="plain">
                @foreach ($archives as $ym => $count)
                    <li><a href="{{ route('profile', ['username' => $user->username, 'month' => $ym]) }}">{{ \Carbon\Carbon::createFromFormat('!Y-m', $ym)->format('F Y') }}</a> ({{ $count }})</li>
                @endforeach
            </ul>
        </div>
    @endif
@endsection
