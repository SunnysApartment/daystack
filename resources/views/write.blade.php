@extends('layouts.blog')
@section('title', 'Write | Daystack')
@section('content')
    <livewire:entry-editor :post-id="$post?->id" />
@endsection
@section('sidebar')
    <livewire:task-list />
@endsection
