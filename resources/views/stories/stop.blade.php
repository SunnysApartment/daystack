@extends('layouts.plain')
@section('title', 'Stop these emails')
@section('content')
    <section class="panel">
        @if ($book->teller_email)
            <h1 class="page-title">Stop the weekly questions?</h1>
            <p>You won't get any more of these questions from {{ $book->owner->name }} by email. The stories you've already told are kept.</p>
            <form method="POST" action="{{ \App\Support\Outbox::link('story.stop', $book) }}"><button class="button go">Stop them</button></form>
        @else
            <h1 class="page-title">The emails have stopped</h1>
            <p>You won't get any more questions by email.</p>
        @endif
    </section>
@endsection
