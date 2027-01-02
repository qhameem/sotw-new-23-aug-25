@extends('layouts.admin')
@section('title', 'Signup sources')
@section('header-title', 'Signup sources')

@section('content')
<div class="space-y-6 px-4 py-8 text-sm text-gray-900 sm:px-6 lg:px-8">
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<p role="alert" class="text-red-700">{{ $errors->first() }}</p>@endif
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach (['Shown' => $shown, 'Answered' => $answered, 'Skipped' => $skipped, 'Response rate' => $shown ? round(100 * $answered / $shown, 1).'%' : '—'] as $title => $value)
            <div class="rounded-lg bg-white p-5 shadow">
                <p class="text-gray-600">{{ $title }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ $value }}</p>
            </div>
        @endforeach
    </div>
    <section class="rounded-lg bg-white p-5 shadow">
        <h2 class="text-lg font-semibold">Share of answers</h2>
        <p class="mb-4 text-gray-600">All time · {{ max(0, $shown - $answered - $skipped) }} unanswered</p>
        @foreach ($sources->sortByDesc(fn ($item) => $counts->get($item->id, 0)) as $source)
            @php
                $count = $counts->get($source->id, 0);
                $share = $answered ? round(100 * $count / $answered, 1) : 0;
            @endphp
            <div class="my-2 grid items-center gap-2 sm:grid-cols-3">
                <a class="break-words hover:underline" href="{{ route('admin.signup-sources.index', ['source' => $source->id]) }}#responses">{{ $source->label }}{{ $source->active ? '' : ' (hidden)' }}</a>
                <div class="h-2 rounded bg-gray-100"><div class="h-full rounded bg-gray-900" style="width:{{ $share }}%"></div></div>
                <span class="tabular-nums sm:text-right">{{ $count }} ({{ $share }}%)</span>
            </div>
        @endforeach
    </section>
    <details class="rounded-lg bg-white p-5 shadow" @if ($errors->any() || session('status')) open @endif>
        <summary class="cursor-pointer font-semibold">Manage options</summary>
        <p class="my-3 text-gray-600">Lower numbers appear first. The free-text option always appears last. Hiding an option keeps its responses.</p>
        @foreach ($sources->concat([null]) as $source)
            <form class="flex flex-wrap items-end gap-3 border-t py-3" method="post" action="{{ $source ? route('admin.signup-sources.update', $source->id) : route('admin.signup-sources.store') }}">
                @csrf
                @if ($source) @method('PATCH') @endif
                <label class="min-w-0 flex-1">{{ $source ? ($source->is_other ? 'Free-text option' : 'Option') : 'New option' }}
                    <input required class="block w-full rounded border-gray-300 text-sm" name="label" maxlength="60" value="{{ $source?->label }}">
                </label>
                <label>Order
                    <input required class="block w-24 rounded border-gray-300 text-sm" type="number" min="0" max="99999" name="position" value="{{ $source?->position ?? min(99999, $sources->where('is_other', false)->max('position') + 10) }}">
                </label>
                <label>Visibility
                    <select class="block rounded border-gray-300 text-sm" name="active">
                        <option value="1">Visible</option>
                        <option value="0" @selected($source && !$source->active)>Hidden</option>
                    </select>
                </label>
                <button class="rounded bg-gray-900 px-4 py-2 text-white">{{ $source ? 'Save' : 'Add' }}</button>
            </form>
        @endforeach
    </details>
    <section id="responses" class="rounded-lg bg-white p-5 shadow">
        <h2 class="text-lg font-semibold">Responses ({{ $responses->total() }})</h2>
        <form class="my-4 flex flex-wrap gap-2">
            <select aria-label="Filter responses" class="max-w-full rounded border-gray-300 text-sm" name="source">
                <option value="">All responses</option>
                <option value="skipped" @selected(request('source') === 'skipped')>Skipped</option>
                @foreach ($sources as $source)
                    <option value="{{ $source->id }}" @selected(request('source') == $source->id)>{{ $source->label }}</option>
                @endforeach
            </select>
            <button class="rounded bg-gray-900 px-4 py-2 text-white">Filter</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead><tr><th>User</th><th>Answer at signup</th><th>First visit</th><th>Submitted ({{ config('app.timezone') }})</th></tr></thead>
                <tbody>
                @forelse ($responses as $response)
                    <tr class="border-t align-top">
                        <td class="py-3 pr-4"><a class="underline" href="{{ route('admin.users.show', $response->user_id) }}">{{ $response->name }}</a><br>{{ $response->email }}</td>
                        <td class="max-w-xs break-words py-3 pr-4">{{ $response->source_label ?? 'Skipped' }}<br>{{ $response->detail }}</td>
                        <td class="max-w-xs break-words py-3 pr-4">
                            @forelse (json_decode($response->attribution ?? '[]', true) as $key => $value)
                                <div>{{ $key }}: {{ $value }}</div>
                            @empty
                                —
                            @endforelse
                        </td>
                        <td class="py-3">{{ $response->completed_at }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="py-5">No responses yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $responses->fragment('responses')->links() }}
    </section>
</div>
@endsection
