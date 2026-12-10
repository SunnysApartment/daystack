@extends('layouts.blog')
@section('title', 'Shared days | Daystack')
@section('content')
    <livewire:shared-day :circle-id="$circle" :day="$day" />
@endsection
