@extends('layouts.blog')
@section('title', $letter->title.' | Daystack')
@section('content')
    @include('letters.letter')
    @if ($link)
        <section class="panel">
            <h2 class="entry-title">{{ $letter->recipient_name }}'s link</h2>
            <p>{{ $letter->delivered_at ? 'We emailed this on '.$letter->delivered_at->format('F j, Y').'.' : 'This has not been emailed yet.' }} You can also send it yourself:</p>
            <x-copy-link :url="$link" label="Letter link" />
        </section>
    @endif
    <p><a href="{{ route('letters') }}">All your letters</a></p>
@endsection
