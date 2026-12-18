@extends('layouts.admin')

@section('title', 'Biur Tefillah | Site pages | Resources Admin')
@section('page-title', 'Site pages')

@push('head')
    <style>
        .crumbs { color: #b5b5c3; font-weight: 500; margin-bottom: 14px; }
        .crumbs a { color: #7e8299; }
        .meta { color: #b5b5c3; font-size: 12px; font-weight: 500; }
        .fname { font-weight: 600; color: #181c32; }
        .fpath { color: #7e8299; font-size: 12px; word-break: break-all; }
        @include('admin.files._swap_css')
    </style>
@endpush

@section('content')
    <div class="crumbs"><a href="{{ route('admin.pages') }}">Site pages</a> › Biur Tefillah</div>

    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <p class="meta" style="margin:0 0 14px">The Campaign page for Biur Tefillah is not in Site pages yet. These are still the grade PDFs that page opens.</p>

    @include('admin.biur-tefillah._grades', ['grades' => $grades])
    @include('admin._chunked')
@endsection
