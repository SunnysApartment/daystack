@extends('layouts.blog')
@section('title', 'Daystack, a private diary you can share on purpose')
@push('head')
    <meta name="description" content="Write about your day. Every entry starts private; share it with the friends you add, or publish it for anyone. Free.">
    <meta property="og:title" content="Daystack">
    <meta property="og:description" content="A private diary you can share on purpose. Every entry starts private.">
    <meta property="og:image" content="{{ asset('apple-touch-icon.png') }}">
    <meta property="og:url" content="{{ url('/') }}">
@endpush
@section('content')
    <section class="welcome">
        <img class="welcome-mark" src="{{ asset('favicon.svg') }}" alt="" width="64" height="64">
        <h1 class="page-title">Daystack</h1>
        <p class="lead">Write about your day. Keep it to yourself, or share it with friends.</p>
        <p class="muted">Every entry starts private. Add a mood and the song you had on, and come back tomorrow.</p>
        <p class="cta">
            <a class="button go" href="{{ route('filament.member.auth.register') }}">Sign up, it's free</a>
            <a class="button" href="{{ route('sign-in') }}">Sign in</a>
        </p>
    </section>

    <article class="entry">
        <header class="entry-head"><span>Pinned</span><span>What you get</span></header>
        <div class="entry-box tour">
            <h2 class="entry-title">A journal, the way it used to feel</h2>
            <dl>
                <dt>One page a day</dt>
                <dd>Write as much or as little as you like. Add a title, a mood, the song you had on, and pictures.</dd>
                <dt>Your calendar and archives</dt>
                <dd>Every day you wrote is on your journal's calendar, so you can read back a week or a year.</dd>
                <dt>Friends, not followers</dt>
                <dd>Add the people you want to read. No likes, no counts, no feed picked for you.</dd>
                <dt>Shared days</dt>
                <dd>Keep one journal with your partner, family or old friends. Everyone writes their own version of the day, and you read theirs once you've written yours.</dd>
                <dt>Sealed letters</dt>
                <dd>Write to yourself or someone you love, and pick the day it opens. Until then nobody can read it, not even you.</dd>
                <dt>Family stories</dt>
                <dd>Send a parent or grandparent one question a week. They answer from a private link, and the answers become a book.</dd>
                @if (filled(config('services.anthropic.key')))
                <dt>Ask your journal</dt>
                <dd>Ask when you last felt like this, and get an answer from your own entries. It stays off until you turn it on.</dd>
                @endif
                <dt>Drafts and scheduled entries</dt>
                <dd>Save a draft and finish it later, or pick when an entry appears.</dd>
                <dt>A small task list</dt>
                <dd>Keep the day's to-dos next to the day's page. Only you see it.</dd>
            </dl>
        </div>
    </article>

    <h2 class="date">Lately, in public</h2>
    @forelse ($posts as $post)
        <x-journal.entry :post="$post" />
    @empty
        <p class="empty">No public entries yet.</p>
    @endforelse
@endsection
@section('sidebar')
    <div class="side-block">
        <h2 class="sh">Who reads what</h2>
        <ul class="plain">
            <li><b>🔒 Private</b><br>Only you. Every new entry starts here.</li>
            <li><b>👥 Friends</b><br>The people you added, and nobody else.</li>
            <li><b>Public</b><br>Anyone, including search engines.</li>
        </ul>
        <p class="muted">You choose for each entry, and you can change it later.</p>
    </div>
@endsection
