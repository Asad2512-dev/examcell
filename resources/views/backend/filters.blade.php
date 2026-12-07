<form class="filter-bar" method="GET">
    @foreach (['tab', 'view', 'exam', 'course_id'] as $filterContext)
        @if (is_scalar(request($filterContext)) && request()->filled($filterContext))
            <input type="hidden" name="{{ $filterContext }}" value="{{ request($filterContext) }}">
        @endif
    @endforeach
    <div class="filter-controls">
        @if ($module === 'academic')
            <input type="hidden" name="resource" value="{{ $resource }}">
        @endif
        <input name="q" placeholder="{{ ui_text('admin.copy.search_records') }}" value="{{ request('q') }}"
            aria-label="{{ ui_text('admin.copy.search_records') }}">
        <select name="status" aria-label="{{ ui_text('admin.copy.status') }}">
            <option value="">{{ ui_text('admin.copy.all_statuses') }}</option>
            @foreach (['draft', 'submitted', 'returned', 'under_review', 'approved', 'published', 'pending', 'assigned', 'unavailable', 'replaced'] as $s)
                <option value="{{ $s }}" @selected(request('status') === $s)>
                    {{ ucwords(str_replace('_', ' ', $s)) }}
                </option>
            @endforeach
        </select><select name="sort" aria-label="{{ ui_text('admin.copy.sort_records_by') }}">
            <option value="id">{{ ui_text('admin.copy.record_number') }}</option>
            <option value="name" @selected(request('sort') === 'name')>{{ ui_text('admin.copy.name') }}</option>
            <option value="created_at" @selected(request('sort') === 'created_at')>{{ ui_text('admin.copy.created') }}</option>
        </select><select name="direction" aria-label="{{ ui_text('admin.copy.sort_direction') }}">
            <option value="desc">{{ ui_text('admin.copy.descending') }}</option>
            <option value="asc" @selected(request('direction') === 'asc')>{{ ui_text('admin.copy.ascending') }}</option>
        </select><x-button variant="secondary" class=""
            type="submit">{{ ui_text('admin.copy.apply_filters') }}</x-button>
    </div>
</form>
