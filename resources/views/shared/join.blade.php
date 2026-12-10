@extends('layouts.blog')
@section('title', 'An invitation | Daystack')
@push('head')<meta name="robots" content="noindex, nofollow">@endpush
@section('content')
    <section class="panel">
        <h1 class="page-title">{{ $invite->inviter->name }} wants to keep a journal with you</h1>
        <p class="lead">It's called <b>{{ $invite->circle->name }}</b>.</p>
        <p>Each of you writes a few lines about your day. Once you've written yours, you can read everyone else's. The others will see your name and the pages you write there. Your own journal stays private.</p>
        @error('join') <p class="error" role="alert">{{ $message }}</p> @enderror
        @auth
            <form method="POST" action="{{ route('shared.join', $token) }}" class="cta">
                @csrf
                <button class="button go">Join as {{ auth()->user()->name }}</button>
            </form>
        @else
            <p class="cta">
                <a class="button go" href="{{ route('filament.member.auth.register') }}">Sign up and join</a>
                <a class="button" href="{{ route('filament.member.auth.login') }}">I have an account</a>
            </p>
        @endauth
    </section>
@endsection
