<!-- Todo List Section -->
<div id="todo-app-container" class="w-full min-w-0" data-lists="{{ json_encode($lists ?? []) }}" data-store-url="{{ route('todolists.store', ['toolSlug' => request()->route('toolSlug')]) }}" data-base-url="{{ $toolBaseUrl }}" data-csrf-token="{{ csrf_token() }}">
    <todo-list 
        :initial-lists="{{ json_encode($lists ?? []) }}"
        :store-url="'{{ route('todolists.store', ['toolSlug' => request()->route('toolSlug')]) }}'"
        :base-url="'{{ $toolBaseUrl }}'"
        :csrf-token="'{{ csrf_token() }}'"
    ></todo-list>
</div>
