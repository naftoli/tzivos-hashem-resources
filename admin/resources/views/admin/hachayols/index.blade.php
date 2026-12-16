@extends('layouts.admin')

@section('title', 'Mass Upload | Resources Admin')
@section('page-title', 'Mass Upload')

@section('content')
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-head"><h2>Mass Upload</h2></div>
        <div class="card-body">
            @include('admin.hachayols._picker')
        </div>
    </div>

    @include('admin.hachayols._files')
@endsection
