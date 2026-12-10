@extends('layouts.blog')
@php
    $author = $post->author;
    $url = route('post.show', [$author->username, $post->slug]);
@endphp
@section('title', $post->displayTitle().' | Daystack')
@push('head')
    @if ($noindex)<meta name="robots" content="noindex, nofollow">@endif
    <meta name="description" content="{{ $post->excerpt }}">
    <link rel="canonical" href="{{ $url }}">
    <meta property="og:site_name" content="Daystack">
    <meta property="og:type" content="article">
    <meta property="og:title" content="{{ $post->displayTitle() }}">
    <meta property="og:description" content="{{ $post->excerpt }}">
    <meta property="og:url" content="{{ $url }}">
    @if ($post->published_at)
    <meta property="article:published_time" content="{{ $post->published_at->toIso8601String() }}">
    <meta property="article:modified_time" content="{{ ($post->edited_at ?? $post->published_at)->toIso8601String() }}">
    @endif
    <meta property="article:author" content="{{ route('profile', $author->username) }}">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="{{ $post->displayTitle() }}">
    <meta name="twitter:description" content="{{ $post->excerpt }}">
@endpush
@section('content')
    <x-journal.entry :post="$post" :single="true">
        <span>{{ $post->reading_minutes }} min read</span>
        @if ($post->edited_at)<span>edited {{ $post->edited_at->copy()->timezone($author->timezone)->format('F j, Y') }}</span>@endif
        @if (auth()->id() === $post->author_id)<a href="{{ route('write.edit', $post) }}">Edit</a>@endif
    </x-journal.entry>

    <section id="comments" aria-label="Comments">
        <livewire:comment-thread :post-id="$post->id" :key="'comments-'.$post->id" />
    </section>
@endsection
