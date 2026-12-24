@php($cases = $product->useCases())
@if($cases->isNotEmpty())
    <div class="flex flex-col gap-1 text-sm">
        <label for="primary-use-case-{{ $product->id }}" class="font-medium">Primary use case</label>
        <select id="primary-use-case-{{ $product->id }}" name="primary_use_case_id" form="{{ $formId }}" class="rounded border-slate-300 text-sm">
            @foreach($cases as $case)
                <option value="{{ $case->id }}" @selected($product->primary_use_case_id === $case->id)>{{ $case->name }}</option>
            @endforeach
        </select>
    </div>
@else
    <p class="text-sm text-slate-500">Add a use case to enable automatic alternatives.</p>
@endif
