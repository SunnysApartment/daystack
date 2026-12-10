@extends('layouts.blog')
@section('title', 'Daystack')
@section('content')
    <section class="welcome">
        <h1 class="page-title">Daystack</h1>
        <p class="lead">Write about your day. Keep it to yourself, or share it with friends.</p>
        <p class="muted">Every entry starts private. Add a mood and the song you had on, and come back tomorrow.</p>
        <p class="cta">
            <a class="button go" href="{{ route('filament.member.auth.register') }}">Sign up</a>
            <a class="button" href="{{ route('sign-in') }}">Sign in</a>
        </p>
    </section>
    <h2 class="date">Lately, in public</h2>
    @forelse ($posts as $post)
        <x-journal.entry :post="$post" />
    @empty
        <p class="empty">No public entries yet.</p>
    @endforelse
@endsection
