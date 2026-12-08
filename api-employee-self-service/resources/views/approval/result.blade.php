@extends('approval.layout')
@section('title', $title)
@section('content')
    <h1 class="{{ $ok === true ? 'ok' : ($ok === false ? 'bad' : '') }}">{{ $title }}</h1>
    <p>{{ $message }}</p>
@endsection
