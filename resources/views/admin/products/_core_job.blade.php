@php
    $suggestion = $product->core_job_suggestion;
    $suggestedJob = $coreJobs->firstWhere('slug', $suggestion['slug'] ?? null);
    $selectedJobId = $product->primary_core_job_id ?? ($useSuggestion ? $suggestedJob?->id : null);
@endphp
<div class="text-sm">
    <label for="primary-core-job-{{ $product->id }}" class="block font-medium">Primary core job</label>
    <select id="primary-core-job-{{ $product->id }}" name="primary_core_job_id" form="{{ $formId }}" class="rounded border-slate-300 text-sm">
        <option value="">No primary core job</option>
        @foreach($coreJobs as $job)
            <option value="{{ $job->id }}" title="{{ $job->definition }}" @selected($job->id === $selectedJobId)>{{ $job->name }}</option>
        @endforeach
    </select>
    @if($suggestedJob)
        <p class="mt-1 text-slate-600">AI suggestion ({{ $suggestedJob->name }}) supported by “{{ $suggestion['excerpt'] }}”</p>
    @endif
</div>
