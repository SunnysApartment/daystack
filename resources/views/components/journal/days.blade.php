@props(['posts', 'empty' => 'Nothing here yet.'])
{{-- Entries grouped under day headers in each writer's own timezone, with newer/older links. --}}
@forelse ($posts->groupBy(fn ($p) => $p->published_at->copy()->timezone($p->author->timezone)->toDateString()) as $date => $group)
    <section class="day">
        <h2 class="date">{{ \Carbon\Carbon::parse($date)->format('l, F j, Y') }}</h2>
        @foreach ($group as $post)
            <x-journal.entry :post="$post" />
        @endforeach
    </section>
@empty
    <p class="empty">{{ $empty }}</p>
@endforelse
<nav class="pager" aria-label="Pages">
    @if ($posts->previousPageUrl())<a class="button" href="{{ $posts->previousPageUrl() }}" rel="prev">&larr; Newer</a>@endif
    @if ($posts->nextPageUrl())<a class="button" href="{{ $posts->nextPageUrl() }}" rel="next">Older &rarr;</a>@endif
</nav>
