<!DOCTYPE html>
{{-- For people without an account: no menu, bigger words. Reached only by private links, so it stays out of search engines. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Daystack')</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/blog.css'])
</head>
<body class="plain-page">
<main id="main">@yield('content')</main>
<footer><a href="{{ route('home') }}">Daystack</a></footer>
</body>
</html>
