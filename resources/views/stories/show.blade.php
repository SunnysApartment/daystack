@extends('layouts.blog')
@section('title', 'Family stories | Daystack')
@section('content')
    <livewire:storybook-page :book-id="$book" />
@endsection
