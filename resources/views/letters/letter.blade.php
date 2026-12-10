<article class="entry">
    <header class="entry-head"><span>{{ $letter->author->name }}{{ $letter->toSelf() ? '' : ', to '.$letter->recipient_name }}</span><span>{{ $letter->created_at->copy()->timezone($letter->author->timezone)->format('F j, Y') }}</span></header>
    <div class="entry-box">
        <h1 class="entry-title" dir="auto">{{ $letter->title }}</h1>
        <div class="entry-body prose" dir="auto">{!! \App\Support\Markdown::toHtml($letter->body_md) !!}</div>
        <footer class="entry-foot">Sealed until {{ \Carbon\Carbon::parse($letter->opens_on)->format('F j, Y') }}</footer>
    </div>
</article>
