@extends('layouts.plain')
@section('title', 'A question for you')
@section('content')
    <form method="POST" action="{{ $story->link() }}" class="entry-editor short" id="answer">
        <p class="muted">{{ $book->owner->name }} asks {{ $book->teller_name }}:</p>
        <h1 class="page-title" id="question" dir="auto">{{ $story->question }}</h1>
        @if (session('told'))
            <p class="notice" role="status">Thank you. {{ $book->owner->name }} can read it now. Come back to this page any time to add more.</p>
        @endif
        <textarea name="body_md" rows="14" maxlength="100000" aria-labelledby="question" dir="auto" required>{{ old('body_md', $story->body_md) }}</textarea>
        @error('body_md') <p class="error" role="alert">{{ $message }}</p> @enderror
        <p class="muted">Write the way you talk. A few lines are plenty.</p>
        <div class="actions"><button class="button go">{{ $story->answered_at ? 'Save' : 'Send it to '.$book->owner->name }}</button></div>
    </form>
    @if ($book->teller_email)
        <p class="muted"><a href="{{ $stop }}">Stop these emails</a></p>
    @endif
    <script>
        // An afternoon's writing should not vanish with a closed tab.
        let dirty = false;
        const form = document.getElementById('answer');
        form.addEventListener('input', () => { dirty = true; });
        form.addEventListener('submit', () => { dirty = false; });
        addEventListener('beforeunload', (e) => { if (dirty) e.preventDefault(); });
    </script>
@endsection
