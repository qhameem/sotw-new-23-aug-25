@extends('layouts.admin')

@section('header-title')
    <div class="flex gap-4 justify-between items-center">
        <h1 class="text-xl font-semibold text-gray-700 py-[1px]">
            Edit Product: {{ $product->name }}
        </h1>
    </div>
@endsection


@section('content')
    <div class="relative flex-1 flex flex-col h-full">
        <div class="w-full flex-1 flex flex-col h-full">
            @if(isset($product) && $product->approved && $product->has_pending_edits)
                <div class="mb-4 p-3 rounded-md bg-yellow-50 border border-yellow-400 text-yellow-800 text-sm">
                    <strong>Pending Review:</strong> You have submitted edits for this product that are currently awaiting
                    administrator approval. The changes you make below will update your pending proposal. The live product
                    will not change until an admin approves your edits.
                </div>
            @endif

            @if($errors->any())
                <div class="bg-red-100 text-red-800 p-2 rounded mb-4">
                    <ul>
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($product->approved)
                <form id="edit-use-case-{{ $product->id }}" action="{{ route('admin.products.use-case.update', $product) }}" method="POST" class="mb-4 flex flex-wrap items-end gap-3">
                    @csrf
                    @method('PATCH')
                    @include('admin.products._use_case', ['formId' => 'edit-use-case-'.$product->id])
                    @if($product->useCases()->isNotEmpty())
                    <button type="submit" class="rounded bg-slate-800 px-3 py-2 text-sm text-white">Save primary use case</button>
                    @endif
                </form>
            @endif

            <!-- Simplified Container: Direct flex child, full height/width -->
            <div id="product-submit-app" class="w-full flex-1 flex flex-col h-full" x-ignore
                data-display-data="{{ json_encode($displayData ?? []) }}"
                data-curated-submission="{{ $curatedSubmission ? 'true' : 'false' }}"
                data-regular-categories="{{ json_encode($regularCategories ?? []) }}"
                data-use-case-categories="{{ json_encode($useCaseCategories ?? []) }}"
                data-best-for-categories="{{ json_encode($bestForCategories ?? []) }}"
                data-pricing-categories="{{ json_encode($pricingCategories ?? []) }}"
                data-platform-categories="{{ json_encode($platformCategories ?? []) }}"
                data-all-tech-stacks-data="{{ json_encode($allTechStacksData ?? []) }}"
                data-product="{{ json_encode($product ?? null) }}"
                data-selected-best-for-categories="{{ json_encode($selectedBestForCategories ?? []) }}"
                data-is-admin="true">
            </div>
        </div>
    </div>
@endsection
