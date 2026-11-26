@extends('layout')
@section('title', $wallboard ? 'Office wallboard' : ($directory ? 'Jobs' : 'Overview'))
@section('mode', $wallboard ? 'wallboard' : 'app-shell')

@section('content')
    <livewire:job-board :$directory :$wallboard />
@endsection
