<x-app-layout role="admin" :page="['title' => 'Automation', 'slug' => 'automation', 'module' => 'Administration', 'kind' => 'table']" :user-name="auth()->user()->name" initials="AD" :notifications="auth()->user()->notifications()->latest()->limit(10)->get()" :unread-count="auth()->user()->unreadNotifications()->count()">
    <div class="automation-center">
    @php($statusLabels = ['awaiting_approval' => 'Awaiting approval', 'queued' => 'Queued', 'running' => 'Running', 'retrying' => 'Retrying', 'waiting_batch' => 'Generating cards', 'completed' => 'Completed', 'failed' => 'Failed', 'cancelled' => 'Cancelled'])
    <x-page-header title="Automation" description="Prepare examination work, review approvals and track execution." />
    @if(session('status'))<div class="callout callout-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="callout callout-danger" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="GET" class="filter-bar automation-selector">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label for="automation-exam">Examination</label><div class="automation-selector-controls">
        <select name="exam" id="automation-exam">@foreach($exams as $item)<option value="{{ $item->id }}" @selected($exam?->id === $item->id)>{{ $item->name }}</option>@endforeach</select>
        <x-button type="submit">Show examination</x-button></div>
    </form>
    <nav class="tabs" aria-label="Automation sections">@foreach(['overview' => 'Overview', 'rules' => 'Rules', 'history' => 'History'] as $key => $label)<a class="{{ $tab === $key ? 'active' : '' }}" @if($tab === $key) aria-current="page" @endif href="?exam={{ $exam?->id }}&tab={{ $key }}">{{ $label }}</a>@endforeach</nav>
    @if(!$exam)<x-card><p>Create an examination to configure automation.</p><a href="/admin/exams/new">Create examination</a></x-card>
    @elseif($tab === 'overview')
        <div class="automation-stats" aria-label="Automation totals">
            @foreach(['Active Rules' => $rules->where('enabled', true)->count(), 'Pending Tasks' => collect($counts)->only(['queued','retrying','running','waiting_batch','awaiting_approval'])->sum(), 'Completed Tasks' => $counts['completed'] ?? 0, 'Failed Tasks' => $counts['failed'] ?? 0] as $label => $value)
                <article class="card automation-stat"><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></article>
            @endforeach
        </div>
        <div class="automation-overview-grid">
            <x-card title="Current examination progress" class="automation-progress-card">
                <x-slot:actions><span class="automation-percent">{{ $readiness['percent'] }}% ready</span></x-slot:actions>
                <div class="card-body">
                    <p class="automation-description">{{ $readiness['done'] }} of {{ $readiness['total'] }} applicable requirements complete</p>
                    <progress class="automation-progress" value="{{ $readiness['done'] }}" max="{{ $readiness['total'] }}" aria-label="Examination readiness">{{ $readiness['percent'] }}%</progress>
                    <dl class="automation-metrics">
                        @foreach(['Upcoming papers' => $summary['upcoming_papers'], 'Completed papers' => $summary['completed_papers'], 'Marks submissions' => $summary['submitted_papers'], 'Missing component marks' => $summary['missing_mark_count']] as $label => $value)
                            <div><dt>{{ $label }}</dt><dd>{{ number_format($value) }}</dd></div>
                        @endforeach
                    </dl>
                    <details class="automation-requirements"><summary>Missing requirements <span>{{ $readiness['total'] - $readiness['done'] }}</span></summary><ul>
                        @forelse(collect($readiness['requirements'])->where('done', false) as $requirement)<li><a href="{{ $requirement['url'] }}">{{ $requirement['label'] }}<x-icon name="arrow" :size="14" /></a></li>@empty<li>All applicable requirements complete.</li>@endforelse
                    </ul></details>
                </div>
            </x-card>
            <x-card title="Pending administrator approvals" class="automation-approvals">
                <x-slot:actions><span class="automation-count">{{ $pending->count() }}</span></x-slot:actions>
                <div class="card-body">
                    <p class="automation-description">Review prepared work before it runs. Academic approvals remain required.</p>
                    @forelse($pending as $run)
                        <article class="automation-approval">
                            <div class="automation-item-heading"><strong>{{ config('automation.rules.'.$run->rule->key.'.name') }}</strong><x-badge status="Awaiting approval" /></div>
                            <time datetime="{{ $run->created_at->toIso8601String() }}">Requested {{ $run->created_at->format('d M Y · H:i') }}</time>
                            <form method="POST" action="/admin/automation/runs/{{ $run->id }}/approve" x-data @submit="if (!confirm($event.submitter?.getAttribute('formaction') ? 'Reject this automation request?' : 'Approve this task to run with the current examination data?')) $event.preventDefault()">
                                @csrf<label class="automation-field" for="decision-{{ $run->id }}"><span>Decision reason</span><textarea id="decision-{{ $run->id }}" name="reason" rows="2" required minlength="5" maxlength="1000" placeholder="Add a brief reason for your decision"></textarea></label>
                                <div class="automation-actions"><x-button type="submit">Approve task</x-button><button class="btn btn-secondary" type="submit" formaction="/admin/automation/runs/{{ $run->id }}/reject">Reject</button></div>
                            </form>
                        </article>
                    @empty<div class="automation-empty"><x-icon name="check" :size="22" /><strong>No tasks awaiting approval</strong><p>New requests will appear here when work is ready.</p></div>@endforelse
                    <div class="automation-review-links">
                        @if($exam->status === 'draft')<a href="/admin/exams?exam={{ $exam->id }}&tab=datesheet">Review draft date sheet <x-icon name="arrow" :size="14" /></a>@endif
                        @if($exam->batch && in_array($exam->batch->status, ['draft','submitted','under_review']))<a href="/admin/marks?tab=processing">Review result batch <x-icon name="arrow" :size="14" /></a>@endif
                        <a href="/admin/duty-replacements">Review duty replacement proposals <x-icon name="arrow" :size="14" /></a>
                    </div>
                    @if($exam->batch?->status === 'approved')<form class="automation-publication" method="POST" action="/admin/automation/results/{{ $exam->batch->id }}/schedule">@csrf<label class="automation-field"><span>Publish approved results at ({{ config('app.timezone') }})</span><input type="datetime-local" name="publish_at" value="{{ $exam->batch->publish_at?->format('Y-m-d\TH:i') }}"></label><x-button type="submit">Save publication time</x-button><p class="automation-description">Leave blank to cancel. The publication rule must be enabled.</p></form>@endif
                </div>
            </x-card>
        </div>
        <x-card title="Recent automation activity" description="The latest executions for the selected examination.">
            <x-slot:actions><a class="card-link" href="?exam={{ $exam->id }}&tab=history">View history <x-icon name="arrow" :size="14" /></a></x-slot:actions>
            <div class="table-scroll"><table class="data-table automation-activity"><thead><tr><th scope="col">Automation</th><th scope="col">Status</th><th scope="col">Requested</th></tr></thead><tbody>
                @forelse($recent as $run)<tr><td>{{ config('automation.rules.'.$run->rule->key.'.name') }}</td><td><x-badge :status="$statusLabels[$run->status] ?? ucfirst($run->status)" /></td><td><time datetime="{{ $run->created_at->toIso8601String() }}">{{ $run->created_at->format('d M Y · H:i') }}</time></td></tr>@empty<tr><td colspan="3" class="automation-table-empty">No activity yet. Add rules to prepare your first task.</td></tr>@endforelse
            </tbody></table></div>
        </x-card>
        <details class="card automation-deadlines">
            <summary><span><strong>Marks deadlines</strong><small>Manage deadline locking and temporary reopening for each paper.</small></span><span class="automation-count">{{ $papers->count() }} papers</span><x-icon name="chevron" :size="18" /></summary>
            <div class="automation-deadline-list">
                @foreach($papers as $paper)<details class="automation-paper">
                    <summary><span><strong>{{ $paper->course->code }}</strong><small>{{ $paper->section?->name ?? 'Section not assigned' }} · Due {{ $paper->marks_due_at?->format('d M Y · H:i') ?? 'not set' }}</small></span><x-badge :status="$paper->lock_marks_after_deadline ? 'Locked after deadline' : 'Lock disabled'" /><x-icon name="chevron" :size="16" /></summary>
                    <div class="automation-paper-body">
                        <form method="POST" action="/admin/automation/papers/{{ $paper->id }}/lock">@csrf<input type="hidden" name="enabled" value="{{ $paper->lock_marks_after_deadline ? 0 : 1 }}"><x-button variant="secondary" type="submit">{{ $paper->lock_marks_after_deadline ? 'Disable' : 'Enable' }} deadline lock</x-button></form>
                        <form class="automation-reopen" method="POST" action="/admin/automation/papers/{{ $paper->id }}/reopen" x-data @submit="if (!confirm('Reopen ordinary marks entry for this paper?')) $event.preventDefault()">@csrf<label class="automation-field"><span>Reopen until</span><input type="datetime-local" name="until" required></label><label class="automation-field"><span>Reason</span><input name="reason" placeholder="Explain the extension" required minlength="10" maxlength="1000"></label><x-button type="submit">Reopen marks entry</x-button></form>
                    </div>
                </details>@endforeach
            </div>
        </details>
    @elseif($tab === 'rules')
        @if($rules->isEmpty())<x-card><p>Add predefined rules for this examination. The default is Semi-Automatic: tasks wait for your approval.</p><form method="POST" action="/admin/automation/{{ $exam->id }}/install">@csrf<x-button type="submit">Add examination rules</x-button></form></x-card>@endif
        <div class="table-scroll"><table class="data-table"><thead><tr><th>Automation</th><th>Trigger</th><th>Enabled</th><th>Actions</th></tr></thead><tbody>
        @foreach($rules as $rule)<tr><td><strong>{{ config('automation.rules.'.$rule->key.'.name') }}</strong><p>{{ config('automation.rules.'.$rule->key.'.description') }}</p><small>{{ ['manual'=>'Manual','semi'=>'Semi-Automatic','automatic'=>'Automatic'][$rule->mode] }}</small></td><td>{{ config('automation.rules.'.$rule->key.'.trigger') }}</td><td><form method="POST" action="/admin/automation/rules/{{ $rule->id }}">@csrf<input type="hidden" name="action" value="save"><input type="hidden" name="enabled" value="{{ $rule->enabled ? 0 : 1 }}"><button class="btn btn-secondary" type="submit" role="switch" aria-checked="{{ $rule->enabled ? 'true' : 'false' }}" aria-label="Toggle {{ config('automation.rules.'.$rule->key.'.name') }}">{{ $rule->enabled ? 'On' : 'Off' }}</button></form></td>
            <td x-data class="automation-rule-actions"><button class="btn btn-secondary" type="button" @click="$refs.settings.showModal()">Settings</button>
                <dialog x-ref="settings" @click="if ($event.target === $el) $el.close()" aria-labelledby="settings-title-{{ $rule->id }}" class="app-dialog automation-dialog">
                    <h2 id="settings-title-{{ $rule->id }}">{{ config('automation.rules.'.$rule->key.'.name') }}</h2>
                    <form method="POST" action="/admin/automation/rules/{{ $rule->id }}" class="form-grid">@csrf<input type="hidden" name="action" value="save"><input type="hidden" name="enabled" value="{{ (int)$rule->enabled }}">
                        <label>Mode<select name="mode">@foreach(['manual'=>'Manual','semi'=>'Semi-Automatic','automatic'=>'Automatic'] as $value => $label)<option value="{{ $value }}" @selected($rule->mode === $value)>{{ $label }}</option>@endforeach</select></label>
                        @if($rule->key === 'prepare')<label>First examination day<input type="date" name="starts_on" value="{{ $rule->settings['starts_on'] ?? '' }}"></label><label>Days to search<input type="number" name="days" min="1" max="90" value="{{ $rule->settings['days'] ?? 14 }}"></label>@endif
                        @if($rule->key === 'summary')<label>Optional AI explanation<select name="ai_advice"><option value="0" @selected(!($rule->settings['ai_advice'] ?? false))>Disabled</option><option value="1" @selected($rule->settings['ai_advice'] ?? false)>Enabled (aggregate counts only)</option></select></label>@endif
                        @if($rule->key === 'arrange')<label>Reserve invigilator required<select name="reserve_required"><option value="1" @selected($rule->settings['reserve_required'] ?? true)>Yes</option><option value="0" @selected(!($rule->settings['reserve_required'] ?? true))>No</option></select></label>@endif
                        @if($rule->key === 'remind')<fieldset><legend>Marks reminders before deadline</legend>@foreach([7,3,1] as $day)<label><input type="checkbox" name="reminder_days[]" value="{{ $day }}" @checked(in_array($day, $rule->settings['reminder_days'] ?? [7,3,1]))> {{ $day }} days</label>@endforeach</fieldset>@endif
                        <p>Mandatory academic approvals apply in every mode.</p><x-button type="submit">Save settings</x-button><button class="btn btn-secondary" type="button" @click="$refs.settings.close()">Cancel</button>
                    </form>
                </dialog>
                @if($rule->enabled)<form class="inline" method="POST" action="/admin/automation/rules/{{ $rule->id }}" @submit="if (!confirm('Request this automation task? Completed lifecycle tasks cannot run twice.')) $event.preventDefault()">@csrf<input type="hidden" name="action" value="run"><x-button type="submit">Run Now</x-button></form>@endif
            </td></tr>@endforeach
        </tbody></table></div>
    @else
        <form method="GET" class="filter-bar"><input type="hidden" name="tab" value="history"><input type="hidden" name="exam" value="{{ $exam->id }}"><label>Search automation<input name="search" value="{{ request('search') }}"></label><label>Status<select name="status"><option value="">All</option>@foreach(['awaiting_approval','queued','running','retrying','waiting_batch','completed','failed','cancelled'] as $status)<option @selected(request('status') === $status) value="{{ $status }}">{{ str_replace('_',' ',$status) }}</option>@endforeach</select></label><x-button type="submit">Filter</x-button></form>
        <div class="table-scroll"><table class="data-table"><thead><tr><th>Automation</th><th>Execution time</th><th>Examination</th><th>Status</th><th>Details</th><th>Action</th></tr></thead><tbody>
            @forelse($history as $run)<tr><td>{{ config('automation.rules.'.$run->rule->key.'.name') }}</td><td>{{ $run->started_at ?? $run->created_at }}</td><td>{{ $run->examination->name }}</td><td><x-badge :status="$statusLabels[$run->status] ?? ucfirst($run->status)" /></td><td><details><summary>View details</summary><p>{{ $run->error }}</p><ul>@foreach($run->details ?? [] as $key => $value)<li>{{ str_replace('_',' ',$key) }}: {{ is_scalar($value) ? $value : json_encode($value) }}</li>@endforeach</ul><p>Attempts: {{ $run->attempts }}</p></details></td><td>
            @foreach($run->status === 'failed' ? ['retry','cancel'] : (in_array($run->status,['queued','retrying','awaiting_approval','waiting_batch']) ? ['cancel'] : []) as $action)<form method="POST" action="/admin/automation/runs/{{ $run->id }}/{{ $action }}" x-data @submit="if (!confirm('Confirm {{ $action }} for this execution?')) $event.preventDefault()">@csrf<x-button type="submit">{{ ucfirst($action) }}</x-button></form>@endforeach
            </td></tr>@empty<tr><td colspan="6">No executions match these filters.</td></tr>@endforelse
        </tbody></table></div>{{ $history->links() }}
    @endif
    </div>
</x-app-layout>
