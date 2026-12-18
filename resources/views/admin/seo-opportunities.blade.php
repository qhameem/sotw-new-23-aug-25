@extends('layouts.admin')
@section('title', 'SEO opportunities')
@section('header-title', 'SEO opportunities')

@section('content')
@php
    $tabs = [
        'all' => ['Site queries', $stats->terms],
        'zero' => ['Zero results', $stats->zero_terms],
        'empty' => ['No matches now', $stats->empty_terms],
        'missing' => ['Possible missing products', $stats->missing],
        'google' => ['Search Console', $snapshot?->query_count],
    ];
@endphp
<div class="space-y-5 text-sm">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p>Review unmet searches before adding products or improving existing listings.</p>
        <a class="font-medium underline" href="{{ route('admin.search-history.index') }}">Search history</a>
    </div>
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach([
            ['all','Site searches',$stats->searches,number_format($stats->terms).' distinct queries'],
            ['zero','Zero-result searches',$stats->zero_events,number_format($stats->measured ?? 0).' searches with known counts'],
            ['empty','No matches now',$stats->empty_terms,number_format($stats->checked).' queries checked'],
            ['missing','Possible missing products',$stats->missing,'Review before listing'],
        ] as [$key,$label,$count,$hint])
            <a href="{{ request()->fullUrlWithQuery(['tab'=>$key,'page'=>null,'q'=>null,'sort'=>null]) }}" class="block rounded-xl border border-gray-200 bg-white p-4 hover:border-gray-500">
                <span class="text-gray-600">{{ $label }}</span>
                <strong class="my-2 block text-3xl tabular-nums">{{ (in_array($key, ['empty','missing']) && !$stats->checked) || ($key === 'zero' && !$stats->measured) ? '—' : number_format($count ?? 0) }}</strong>
                <span class="text-xs text-gray-500">{{ $hint }}</span>
            </a>
        @endforeach
    </div>
    <details class="rounded-xl bg-white p-4" @if($errors->any()) open @endif>
        <summary class="cursor-pointer font-medium">
            Google Search Console · {{ $snapshot ? number_format($snapshot->query_count).' queries · '.$snapshot->start_date.' – '.$snapshot->end_date.' · '.$snapshot->source : 'No data imported' }}
            <span class="ml-2 underline">Import CSV</span>
        </summary>
        <p class="mt-3 text-gray-600">
            @if(config('services.search_console.credentials'))
                Daily sync configured. The next successful sync replaces CSV data.
            @else
                Manual imports only. Set GSC_CREDENTIALS_PATH to enable daily sync.
            @endif
        </p>
        <p class="mt-2 text-gray-600">Export Search results → Queries from Search Console for {{ config('services.search_console.property') }}. Upload the English Queries.csv and select its date range. Up to 25,000 rows. A successful import replaces the current report.</p>
        <form method="POST" action="{{ route('admin.seo-opportunities.import') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <label class="min-w-0">Queries.csv<input class="mt-1 block w-full max-w-full" type="file" name="csv" accept=".csv" required></label>
            <label>From<input type="date" class="mt-1 block" name="start" value="{{ old('start') }}" required></label>
            <label>Through<input type="date" class="mt-1 block" name="end" value="{{ old('end') }}" required></label>
            <button class="rounded-lg bg-gray-900 px-4 py-2 text-white">Import queries</button>
        </form>
        @if($errors->any())<p role="alert" class="mt-3 text-red-700">{{ $errors->first() }}</p>@endif
    </details>
    @if(session('imported'))<p role="status">{{ number_format(session('imported')) }} queries imported.</p>@endif
    <section class="overflow-hidden rounded-xl bg-white">
        <nav aria-label="Opportunity filters" class="flex flex-wrap gap-x-5 gap-y-2 border-b border-gray-200 px-5 pt-4">
            @foreach($tabs as $key => [$label,$total])
                <a href="{{ request()->fullUrlWithQuery(['tab'=>$key,'page'=>null,'sort'=>null]) }}"
                   @if($key === $tab) aria-current="page" @endif
                   class="border-b-2 pb-3 {{ $key === $tab ? 'border-gray-900 font-semibold' : 'border-transparent text-gray-500' }}">
                    {{ $label }} <span class="ml-1 text-xs">{{ $key === 'google' && !$snapshot ? '—' : number_format($total ?? 0) }}</span>
                </a>
            @endforeach
        </nav>
        <form class="flex flex-wrap items-end gap-3 p-5" method="GET">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="min-w-[10rem] flex-1">Query<input name="q" maxlength="100" class="mt-1 block w-full" placeholder="Filter queries" value="{{ request('q') }}"></label>
            <label>Site history<select name="days" class="mt-1 block">
                @foreach([28,90,365] as $period)<option value="{{ $period }}" @selected($days === $period)>Last {{ $period }} days</option>@endforeach
            </select></label>
            <label>Sort by<select name="sort" class="mt-1 block">
                @foreach(['searches'=>'Most searches','zeros'=>'Most zero results','recent'=>'Latest search','impressions'=>'Most impressions','clicks'=>'Most clicks'] as $key=>$label)
                    <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                @endforeach
            </select></label>
            <button class="rounded-lg bg-gray-900 px-5 py-2 text-white">Apply</button>
        </form>
        <p class="px-5 pb-4 text-xs text-gray-600">
            Zero results count completed searches with no products or categories. Catalog checks run daily and cannot reconstruct past results.
            @if($tab === 'missing') Candidates are unlisted domains or unmatched single words. Verify the product name and domain. @endif
            Google metrics use the imported dates and exact normalized queries. Google may omit queries. A dash means unknown.
        </p>
        <div class="overflow-x-auto">
            <table class="w-full whitespace-nowrap text-left tabular-nums">
                <thead class="bg-gray-50 text-xs text-gray-600"><tr>
                    <th class="px-5 py-3 text-left">Query / last search</th>
                    @foreach(['Searches','Zero results','Catalog check','Impressions','Clicks','Avg. position','Review'] as $heading)
                        <th class="px-3 py-3">{{ $heading }}</th>
                    @endforeach
                </tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $row)
                        <tr>
                            <td class="max-w-xs whitespace-normal break-words px-5 py-4 text-left font-medium">
                                {{ $row->term }}
                                <span class="block text-xs font-normal text-gray-500">{{ $row->recent ? substr($row->recent,0,10) : 'Google only' }}</span>
                            </td>
                            <td class="px-3">{{ number_format($row->searches ?? 0) }}</td>
                            <td class="px-3">{{ $row->measured ? number_format($row->zeros).' / '.number_format($row->measured) : '—' }}</td>
                            <td class="px-3">
                                @if($row->checked_at)
                                    <span class="{{ $row->has_results ? 'text-green-800' : 'text-amber-800' }}">{{ $row->has_results ? 'Has matches' : 'No matches' }}</span>
                                    <span class="block text-xs text-gray-500">{{ substr($row->checked_at,0,10) }}</span>
                                @else {{ $row->searches ? 'Pending' : '—' }} @endif
                            </td>
                            @foreach(['impressions','clicks','position'] as $metric)
                                <td class="px-3">{{ $row->$metric === null ? '—' : number_format($row->$metric, $metric === 'position' ? 1 : 0) }}</td>
                            @endforeach
                            <td class="px-3"><a class="underline" href="{{ route('admin.products.index',['q'=>$row->term]) }}">{{ $row->missing_product ? 'Verify product' : 'Find listings' }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="p-8 text-center text-gray-500">{{ $tab === 'google' && !$snapshot ? 'Import a Search Console report to see Google queries.' : 'No queries match these filters.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($rows->hasPages())<div class="p-5">{{ $rows->links() }}</div>@endif
    </section>
</div>
@endsection
