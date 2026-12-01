<div @if($wallboard && ! $public) wire:poll.60s.keep-alive @endif>
    <div class="page-heading">
        <div>
            @if($wallboard)
                <div class="wallboard-brand">@include('partials.wordmark') <span class="live-label"><i></i> Live</span></div>
            @endif
            <h1>{{ $wallboard ? 'Office wallboard' : ($directory ? 'Jobs' : 'Operations overview') }}</h1>
            <p>{{ $wallboard ? now(\App\Models\Organisation::timezone())->format('l, j F · g:i a T') : ($directory ? 'Find and manage jobs across their full lifecycle.' : 'Track job progress, budgets and the latest project updates.') }}</p>
        </div>
        <div class="actions">
            @if($wallboard)
                <button class="button subdued" type="button" x-data x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()" x-show="document.fullscreenEnabled">⛶ <span>Full screen</span></button>
                @unless($public)<a class="button subdued" href="{{ route('dashboard') }}">← Overview</a>@endunless
            @else
                @unless($directory)<a class="button subdued" href="{{ route('wallboard') }}">▣ <span>Wallboard</span></a>@endunless
                @if(auth()->user()->canManageJobs())<a class="button primary" href="{{ route('jobs.create') }}">＋ <span>New job</span></a>@endif
            @endif
        </div>
    </div>

    @unless($directory)
        <section class="metrics" aria-label="Job summary">
            @foreach($metrics as $label => $count)
                <article class="metric">
                    <span class="metric-icon {{ ['blue', 'amber', 'green', 'rose'][$loop->index] }}" aria-hidden="true">{{ ['▤', '◷', '✓', '↗'][$loop->index] }}</span>
                    <div><span>{{ $label }}</span><strong>{{ $count }}</strong></div>
                </article>
            @endforeach
        </section>
    @endunless

    <section class="panel" aria-labelledby="job-list-title">
        <div class="panel-heading">
            <div>
                <h2 id="job-list-title">{{ $directory ? 'All jobs' : 'Live jobs' }}</h2>
                <p>{{ $wallboard ? $jobs->count() : $jobs->total() }} {{ Str::plural('job', $wallboard ? $jobs->count() : $jobs->total()) }}</p>
            </div>
            @unless($wallboard)
                <div class="filters">
                    <label><span class="sr-only">Search jobs</span><input type="search" placeholder="Search jobs…" wire:model.live.debounce.250ms="search"></label>
                    <label><span class="sr-only">Filter by status</span><select wire:model.live="filter">
                        <option value="">All statuses</option>
                        @foreach($statuses as $label => $colour)<option>{{ $label }}</option>@endforeach
                    </select></label>
                </div>
            @endunless
        </div>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Jobs table">
            <table>
                <thead><tr><th scope="col">Job</th><th scope="col">Client</th><th scope="col">Location</th><th scope="col">Lead</th><th scope="col">Hours budget</th><th scope="col">Current status</th>@unless($wallboard)<th scope="col"><span class="sr-only">Details</span></th>@endunless</tr></thead>
                <tbody>
                    @forelse($jobs as $job)
                        @php($status = $job->latestUpdate)
                        @php($percent = $job->budgetPercent())
                        @php($overBudget = $percent !== null && $job->budgetHoursUsed() > (float) $job->budget_hours)
                        <tr wire:key="job-{{ $job->id }}">
                            <td><span class="job-number">{{ $job->job_number }}</span><strong>{{ $job->name }}</strong></td>
                            <td>{{ $job->client->name }}</td>
                            <td>{{ $job->location ?: '—' }}</td>
                            <td>@if($job->manager)<span class="person"><span class="avatar">{{ mb_substr($job->manager->name, 0, 1) }}</span>{{ $job->manager->name }}</span>@else — @endif</td>
                            <td>
                                @if($percent !== null)
                                    <div class="budget-values"><span>{{ rtrim(rtrim(number_format($job->budgetHoursUsed(), 2), '0'), '.') }} / {{ rtrim(rtrim(number_format($job->budget_hours, 2), '0'), '.') }} h</span><b @class(['over' => $overBudget])>{{ $percent }}%</b></div>
                                    <progress @class(['over' => $overBudget]) max="100" value="{{ min($percent, 100) }}" aria-label="Hours budget used"></progress>
                                @else <span class="muted">No hours budget</span> @endif
                            </td>
                            <td>
                                <div x-data>
                                    <button type="button" class="status-trigger" @click="$refs.history.showModal()" aria-label="Status history for {{ $job->job_number }}">
                                        <span class="badge {{ $statuses[$status?->status_label] ?? 'neutral' }}"><i></i>{{ $status?->status_label ?? ($status ? 'Update posted' : 'No updates') }}</span>
                                        @if($status)
                                            <span class="status-note">{{ Str::limit($status->note, 60) }}</span>
                                            <time datetime="{{ $status->created_at->toIso8601String() }}">{{ $status->created_at->timezone(\App\Models\Organisation::timezone())->format('j M · g:i a') }}</time>
                                        @endif
                                    </button>
                                    <dialog x-ref="history" class="status-dialog" aria-labelledby="status-title-{{ $job->id }}">
                                        <div class="dialog-head"><div><span class="job-number">{{ $job->job_number }}</span><h2 id="status-title-{{ $job->id }}">{{ $job->name }}</h2></div><form method="dialog"><button class="button subdued" aria-label="Close status update">×</button></form></div>
                                        @if($status)<p class="latest-note">{{ $status->note }}</p>@endif
                                        @if(!$wallboard && auth()->user()->is_active)
                                            @include('partials.status-form')
                                        @endif
                                        <a class="text-link" href="{{ route('jobs.show', $job) }}#history">View full history →</a>
                                    </dialog>
                                </div>
                            </td>
                            @unless($wallboard)<td><a class="row-link" href="{{ route('jobs.show', $job) }}" aria-label="Open {{ $job->job_number }}">→</a></td>@endunless
                        </tr>
                    @empty
                        <tr><td colspan="{{ $wallboard ? 6 : 7 }}"><div class="empty"><strong>{{ trim($search) !== '' || $filter !== '' ? 'No matching jobs' : 'No jobs to display' }}</strong>
                            @if(trim($search) !== '' || $filter !== '')<p>Try a different search or status.</p>
                            @elseif(!$wallboard && auth()->user()->canManageJobs())<a class="text-link" href="{{ route('jobs.create') }}">Create a job →</a>@endif
                        </div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @unless($wallboard)@if($jobs->hasPages())<div class="pagination">{{ $jobs->links('pagination', ['live' => true]) }}</div>@endif @endunless
    </section>
</div>
