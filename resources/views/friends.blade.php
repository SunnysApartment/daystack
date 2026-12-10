@extends('layouts.blog')
@section('title', 'Friends | Daystack')
@section('content')
    <h1 class="page-title">Friends</h1>
    <p class="tagline">Your entries and your friends', newest first.</p>
    <x-journal.days :posts="$posts" empty="Nothing here yet. Write your first entry, or add a friend from their journal." />
@endsection
