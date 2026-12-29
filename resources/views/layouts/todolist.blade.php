@extends('layouts.app', ['blankPageTemplate' => true, 'useFullStyles' => true])

@push('styles')
    @vite('resources/css/todo-vendor.css')
@endpush

@section('content')
    <div class="mx-auto w-full max-w-2xl">
        <h1 class="mb-4 text-2xl font-semibold tracking-tight text-gray-900">Free Todo List App</h1>
        @yield('todo_content')
    </div>
@endsection
