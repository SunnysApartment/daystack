<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Daystack')</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @stack('head')
    @vite(['resources/css/blog.css', 'resources/js/sounds.js'])
    @livewireStyles
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="topbar">
    <a class="brand" href="{{ route('home') }}"><img src="{{ asset('favicon.svg') }}" alt="" width="22" height="22">Daystack</a>
    <nav aria-label="Main">
        <ul>
            @auth
                <li><a href="{{ route('write') }}" @if (request()->routeIs('write', 'write.edit')) aria-current="page" @endif>Write</a></li>
                <li><a href="{{ route('profile', auth()->user()->username) }}" @if (request()->is('u/'.auth()->user()->username)) aria-current="page" @endif>My journal</a></li>
                <li><a href="{{ route('friends') }}" @if (request()->routeIs('friends', 'home')) aria-current="page" @endif>Friends</a></li>
                <li><a href="{{ route('shared') }}" @if (request()->routeIs('shared', 'shared.show')) aria-current="page" @endif>Shared days</a></li>
                <li>
                    <details class="more">
                        <summary>More</summary>
                        <ul>
                            @foreach (array_filter(['letters' => 'Sealed letters', 'stories' => 'Family stories', 'ask' => filled(config('services.anthropic.key')) ? 'Ask your journal' : null, 'tasks' => 'Tasks']) as $name => $label)
                                <li><a href="{{ route($name) }}" @if (request()->routeIs($name, $name.'.*')) aria-current="page" @endif>{{ $label }}</a></li>
                            @endforeach
                        </ul>
                    </details>
                </li>
                <li><a href="{{ route('filament.member.auth.profile') }}">Settings</a></li>
                @if (($unread = auth()->user()->unreadNotifications()->count()) > 0)
                    <li><a href="{{ url('/dashboard') }}">{{ $unread }} unread</a></li>
                @endif
                <li>
                    <form method="POST" action="{{ route('filament.member.auth.logout') }}">
                        @csrf
                        <button type="submit">Sign out</button>
                    </form>
                </li>
            @else
                <li><a href="{{ route('sign-in') }}">Sign in</a></li>
                <li><a href="{{ route('filament.member.auth.register') }}">Sign up</a></li>
            @endauth
        </ul>
    </nav>
</header>
<div class="page">
    <main id="main" class="main">@yield('content')</main>
    <aside class="side" aria-label="Sidebar">
        @yield('sidebar')
        <div class="side-block side-sound">
            <button type="button" class="button sound-switch" data-sound-toggle aria-pressed="false">Sounds off</button>
        </div>
    </aside>
</div>
@livewireScripts
</body>
</html>
