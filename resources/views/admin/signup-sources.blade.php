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
    <div id="source-editor">
    <details class="rounded-lg bg-white p-5 shadow" @if ($errors->any() || session('status')) open @endif>
        <summary class="cursor-pointer font-semibold">Manage options</summary>
        <p class="my-3 text-gray-600">Lower numbers appear first. The free-text option always appears last. Hiding an option keeps its responses. Leave the domain blank for automatic icons.</p>
        @foreach ($sources->concat([null]) as $source)
            <form data-option="{{ $source?->id ?? 'new' }}" data-other="{{ (int) $source?->is_other }}" class="flex flex-wrap items-end gap-3 border-t py-3" method="post" action="{{ $source ? route('admin.signup-sources.update', $source->id) : route('admin.signup-sources.store') }}">
                @csrf
                @if ($source) @method('PATCH') @endif
                <label class="min-w-0 flex-1">{{ $source ? ($source->is_other ? 'Free-text option' : 'Option') : 'New option' }}
                    <input required class="block w-full rounded border-gray-300 text-sm" name="label" maxlength="60" value="{{ $source?->label }}">
                </label>
                @unless ($source?->is_other)
                    <label class="min-w-0 flex-1">Icon domain
                        <input class="block w-full rounded border-gray-300 text-sm" name="domain" maxlength="253" placeholder="Automatic" value="{{ $source?->domain }}" autocapitalize="none" spellcheck="false">
                    </label>
                @endunless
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
    <section id="survey-preview" hidden aria-label="Signup form preview">
        <h2 class="text-lg font-semibold">Live preview</h2>
        <p class="mb-4 text-gray-600">Only visible options appear. Skip and Continue reset the preview without saving a response.</p>
        <p id="survey-empty" hidden role="status">No visible options. New users won’t see the survey.</p>
        @include('partials.signup-survey', ['surveyOptions' => $sources, 'surveyPreview' => true])
    </section>
    </div>
    <style>
        #source-editor{display:grid;grid-template-columns:minmax(0,1fr);gap:24px;align-items:start;container-type:inline-size}
        #source-editor form[data-option] label:first-of-type{flex-basis:150px}
        #survey-preview{min-width:0;container-type:inline-size}
        #survey-preview #signup-survey{position:static;width:100%;max-width:600px;max-height:none;box-sizing:border-box}
        #survey-preview #signup-survey[hidden]{display:none}
        #source-editor form[data-option] label:has(input[name=domain]){flex-basis:135px}
        @media(min-width:1200px){
            #source-editor{grid-template-columns:minmax(0,1fr) minmax(0,48%)}
            #survey-preview{position:sticky;top:90px}
        }
    </style>
    <script>
    (() => {
        const editor = document.querySelector('#source-editor details');
        const dialog = document.querySelector('#survey-preview dialog');
        const choices = dialog.querySelector('.sources');
        const empty = document.getElementById('survey-empty');
        const rows = Array.from(editor.querySelectorAll('form[data-option]'), row => {
            const id = row.dataset.option;
            const label = id === 'new' ? choices.firstElementChild.cloneNode(true)
                : choices.querySelector('input[value="' + id + '"]').parentElement;
            label.classList.toggle('other', row.dataset.other === '1');
            label.querySelector('input').value = id;
            return {fields: row.elements, label, id: Number(id) || Infinity, other: Number(row.dataset.other)};
        });

        function refresh() {
            const visible = rows.filter(({fields, label}) => {
                const text = fields.namedItem('label').value.trim();
                label.querySelector('span').textContent = text;
                label.dataset.domain = fields.namedItem('domain')?.value.trim() || '';
                if (text && fields.active.value === '1') return true;
                label.querySelector('input').checked = false;
                return false;
            });
            visible.sort((a, b) => a.other - b.other || a.fields.position.value - b.fields.position.value || a.id - b.id);
            choices.replaceChildren(...visible.map(row => row.label));
            dialog.dispatchEvent(new Event('sources-updated'));
            dialog.hidden = visible.length === 0;
            empty.hidden = !dialog.hidden;
            dialog.querySelector('form').dispatchEvent(new Event('change'));
        }

        editor.addEventListener('input', refresh);
        editor.addEventListener('change', refresh);
        refresh();
        document.getElementById('survey-preview').hidden = false;
    })();
    </script>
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
