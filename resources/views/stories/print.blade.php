@extends('layouts.plain')
@section('title', $book->teller_name."'s stories")
@section('content')
    <p class="cta screen-only">
        <button type="button" class="button go" onclick="print()">Print or save as PDF</button>
        <a class="button" href="{{ route('stories.show', $book) }}">Back</a>
    </p>
    <div class="book">
        <header class="cover">
            <h1>{{ $book->teller_name }}'s stories</h1>
            <p>Collected by {{ auth()->user()->name }}</p>
            @if ($stories->isNotEmpty())
                <p>{{ collect([$stories->first(), $stories->last()])->map(fn ($s) => $s->answered_at->format('F Y'))->unique()->join(' to ') }}</p>
            @endif
        </header>
        @foreach ($stories as $story)
            <section>
                <h2 dir="auto">{{ $story->question }}</h2>
                <div class="told" dir="auto">{{ $story->body_md }}</div>
            </section>
        @endforeach
    </div>
@endsection
