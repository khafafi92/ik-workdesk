@php
    $data = $this->getDashboardData();
    $canViewStatistics = $this->canViewStatistics();
    $hour = (int) now()->format('H');
    $greeting = match (true) {
        $hour < 11 => 'Good morning',
        $hour < 15 => 'Good afternoon',
        $hour < 18 => 'Good evening',
        default => 'Good evening',
    };
    $firstName = explode(' ', auth()->user()->name ?? 'User')[0];
    $statusTone = fn (?string $status): string => match ($status) {
        'open', 'cancel', 'rejected' => 'open',
        'in_progress' => 'active',
        'waiting_user', 'hold' => 'waiting',
        'discussion' => 'discussion',
        'resolved', 'closed', 'done' => 'done',
        default => 'neutral',
    };
    $metricTones = ['danger' => 'open', 'warning' => 'active', 'info' => 'waiting', 'success' => 'done', 'default' => 'waiting'];
    $reminderGroups = [
        'today' => ['label' => 'Today', 'items' => $data['todayReminders'], 'empty' => 'No reminders today.', 'action' => 'View today\'s reminders'],
        'upcoming' => ['label' => 'Upcoming', 'items' => $data['upcomingReminders'], 'empty' => 'No upcoming reminders.', 'action' => 'View upcoming reminders'],
        'overdue' => ['label' => 'Overdue', 'items' => $data['overdueReminders'], 'empty' => 'No overdue reminders.', 'action' => 'View overdue reminders'],
    ];
@endphp

<x-filament-panels::page>
    <div class="ik-dashboard ik-dashboard--minimal ik-workspace-dashboard">
        <header class="ik-minimal-hero">
            <div>
                <span>{{ __($greeting) }}, {{ $firstName }}</span>
                <h1>{{ __('Work Summary') }}</h1>
            </div>
            <time datetime="{{ now()->toDateString() }}">{{ now()->locale(app()->getLocale())->isoFormat('dddd, DD MMMM YYYY') }}</time>
        </header>

        @if ($canViewStatistics && in_array('work_overview', $data['visibleSections'], true))
            <div class="ik-overview-grid">
                <section class="ik-overview-card" aria-labelledby="service-desk-summary">
                    <div class="ik-overview-heading">
                        <div><h2 id="service-desk-summary">{{ __('Service Desk') }}</h2><p>{{ __('All time') }}</p></div>
                        @if ($data['ticketsUrl'])
                            <a href="{{ $data['ticketsUrl'] }}">{{ __('View all tickets') }}</a>
                        @endif
                    </div>
                    <dl class="ik-overview-metrics">
                        @foreach ($data['ticketStats'] as $stat)
                            <div @class(['ik-work-metric', 'ik-work-metric--total' => $loop->first, 'ik-list-state' => ! $loop->first && $stat['value'] > 0])
                                data-state="{{ $metricTones[$stat['tone']] }}">
                                <dt>{{ __($stat['label']) }}</dt>
                                <dd>{{ $stat['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                <section class="ik-overview-card" aria-labelledby="work-log-summary">
                    <div class="ik-overview-heading">
                        <div><h2 id="work-log-summary">{{ __('Work Logs') }}</h2><p>{{ __('All time') }}</p></div>
                        @if ($data['workTasksUrl'])
                            <a href="{{ $data['workTasksUrl'] }}">{{ __('View all work logs') }}</a>
                        @endif
                    </div>
                    <dl class="ik-overview-metrics ik-overview-metrics--work-logs">
                        @foreach ($data['workStats'] as $stat)
                            <div @class(['ik-work-metric', 'ik-work-metric--total' => $loop->first, 'ik-list-state' => ! $loop->first && $stat['value'] > 0])
                                data-state="{{ $metricTones[$stat['tone']] }}">
                                <dt>{{ __($stat['label']) }}</dt>
                                <dd>{{ $stat['value'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            </div>
        @endif

        @if ($data['moduleSummaries'] !== [])
            <section class="ik-module-summary" aria-labelledby="module-summary-heading">
                <div class="ik-module-summary-heading">
                    <div>
                        <h2 id="module-summary-heading">{{ __('Module Summary') }}</h2>
                        <p>{{ __('View the modules you have access to.') }}</p>
                    </div>
                </div>

                <div class="ik-module-summary-grid">
                    @foreach ($data['moduleSummaries'] as $module)
                        <section class="ik-module-summary-card">
                            <div class="ik-module-summary-card-heading">
                                <div>
                                    <h3>{{ __($module['title']) }}</h3>
                                    <p>{{ __($module['description']) }}</p>
                                </div>
                                <a href="{{ $module['url'] }}" aria-label="{{ __('Open :module', ['module' => __($module['title'])]) }}">{{ __('Open module') }}</a>
                            </div>

                            <dl class="ik-module-summary-metrics">
                                @foreach ($module['metrics'] as $metric)
                                    <div class="ik-module-summary-metric ik-module-summary-metric--{{ $metric['tone'] }} {{ in_array($metric['value'], [0, '0', '-'], true) ? 'ik-module-summary-metric--empty' : '' }}">
                                        <dt>{{ __($metric['label']) }}</dt>
                                        <dd>{{ $metric['value'] }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </section>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($scmTracking = $data['scmTracking'])
            <section class="ik-panel ik-scm-tracking" id="dashboard-pr-sr" aria-labelledby="dashboard-pr-sr-heading">
                <div class="ik-panel-header">
                    <h2 id="dashboard-pr-sr-heading">PR/SR</h2>
                    @if ($scmTracking['modules'] !== [])
                        <nav aria-label="{{ __('Modul pengadaan') }}">
                            @foreach ($scmTracking['modules'] as $label => $url)
                                <a href="{{ $url }}">{{ __($label) }}</a>
                            @endforeach
                        </nav>
                    @endif
                </div>

                <div class="ik-scm-tracking-filters ik-list-toolbar">
                    <div>
                        <label for="dashboard-pr-sr-need">{{ __('Jenis kebutuhan') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="dashboard-pr-sr-need" wire:model.live="scmNeedType">
                                <option value="">{{ __('Semua jenis') }}</option>
                                <option value="HO">HO</option>
                                <option value="PROJECT">Project</option>
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                    <div>
                        <label for="dashboard-pr-sr-company">{{ __('Perusahaan') }}</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="dashboard-pr-sr-company" wire:model.live="scmCompany">
                                <option value="">{{ __('Semua perusahaan') }}</option>
                                @foreach ($scmTracking['companies'] as $company)
                                    <option value="{{ $company }}">{{ $company }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                    </div>
                </div>

                <p class="ik-scm-tracking-message" role="status" wire:loading.delay wire:target="scmNeedType,scmCompany">{{ __('Memuat pengajuan PR/SR…') }}</p>

                <section class="ik-scm-progress" aria-labelledby="dashboard-pr-sr-progress">
                    <h3 id="dashboard-pr-sr-progress">{{ __('Progres pengadaan') }}</h3>
                    <dl class="scm-summary">
                        @foreach ($scmTracking['statusLabels'] as $status => $label)
                            <div>
                                <dt>{{ __($label) }}</dt>
                                <dd>{{ $scmTracking['statusCounts'][$status] ?? 0 }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>

                @if ($scmTracking['requests']->isEmpty())
                    <p class="ik-scm-tracking-message" role="status">
                        {{ __($scmTracking['filtered'] ? 'Tidak ada pengajuan PR/SR yang cocok dengan filter ini.' : 'Belum ada pengajuan PR/SR yang dapat Anda lihat.') }}
                    </p>
                @else
                    <div class="ik-list-table ik-scm-tracking-table" role="region" aria-label="{{ __('Daftar pengajuan PR/SR') }}" tabindex="0">
                        <table role="table">
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th scope="col" role="columnheader">{{ __('Permintaan') }}</th>
                                    <th scope="col" role="columnheader">{{ __('Posisi saat ini') }}</th>
                                    <th scope="col" role="columnheader">{{ __('Tahap proses') }}</th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                @foreach ($scmTracking['requests'] as $request)
                                    <tr role="row" wire:key="dashboard-pr-sr-{{ $request['id'] }}">
                                        <th scope="row" role="rowheader">
                                            <p class="ik-scm-tracking-context">{{ $request['needType'] }} &middot; {{ $request['company'] }}</p>
                                            <div class="ik-dashboard-record">
                                                <a href="{{ $request['url'] }}" class="ik-record-link"><span class="ik-board-task-no">{{ $request['number'] }}</span></a>
                                                <span>{{ $request['title'] }}</span>
                                            </div>
                                            @if ($request['project'])
                                                <p class="ik-scm-tracking-context">{{ $request['project']->code }} &middot; {{ $request['project']->name }}</p>
                                            @endif
                                        </th>
                                        <td role="cell">
                                            <span class="ik-scm-tracking-label" aria-hidden="true">{{ __('Posisi saat ini') }}</span>
                                            {{ $request['position'] }}
                                        </td>
                                        <x-scm.request-status-cell :status="$request['status']" role="cell">
                                            <span class="ik-scm-tracking-label" aria-hidden="true">{{ __('Tahap proses') }}</span>
                                            {{ $request['stage'] }}
                                        </x-scm.request-status-cell>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($scmTracking['requests']->hasPages())
                    @php($requests = $scmTracking['requests'])
                    <nav class="ik-scm-tracking-pagination" aria-label="{{ __('Halaman daftar PR/SR') }}">
                        <p aria-current="page">{{ __('Halaman :current dari :total', ['current' => $requests->currentPage(), 'total' => $requests->lastPage()]) }}</p>
                        <div class="ik-scm-tracking-page-links">
                            <x-filament::button color="gray" :tag="$requests->onFirstPage() ? 'button' : 'a'"
                                :href="$requests->previousPageUrl()" :disabled="$requests->onFirstPage()" :spa-mode="false" rel="prev">
                                {{ __('Sebelumnya') }}
                            </x-filament::button>
                            <x-filament::button color="gray" :tag="$requests->hasMorePages() ? 'a' : 'button'"
                                :href="$requests->nextPageUrl()" :disabled="! $requests->hasMorePages()" :spa-mode="false" rel="next">
                                {{ __('Berikutnya') }}
                            </x-filament::button>
                        </div>
                    </nav>
                @endif
            </section>
        @endif

        @if ($data['requestSummaries'] !== [])
            <div @class(['ik-panel-grid ik-panel-grid--minimal' => count($data['requestSummaries']) > 1])>
                @foreach ($data['requestSummaries'] as $key => $summary)
                    @include('filament.pages.partials.dashboard-request-summary', ['headingId' => 'dashboard-'.$key.'-heading', 'summary' => $summary])
                @endforeach
            </div>
        @endif

        @if (in_array('reminders', $data['visibleSections'], true))
            <section class="ik-smart-panel ik-reminder-hub">
            <div class="ik-smart-header">
                <div class="ik-smart-heading">
                    <span class="ik-smart-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                        </svg>
                    </span>
                    <div>
                        <h2>{{ __('Reminder') }}</h2>
                        <p>{{ __('Your active reminder schedule.') }}</p>
                    </div>
                </div>

                <div class="ik-smart-actions">
                    <a href="{{ $data['remindersUrl'] }}" class="ik-smart-action--primary">{{ __('Open Reminders') }}</a>
                </div>
            </div>

            <div class="ik-reminder-grid">
                @foreach ($reminderGroups as $schedule => $group)
                    <section class="ik-reminder-lane" aria-labelledby="reminders-{{ $schedule }}">
                        <div class="ik-reminder-lane-head">
                            <h3 id="reminders-{{ $schedule }}">{{ __($group['label']) }}</h3>
                            <strong @class(['ik-list-state' => $data['reminderCounts'][$schedule] > 0])
                                data-state="{{ $schedule === 'overdue' ? 'open' : 'waiting' }}">{{ $data['reminderCounts'][$schedule] }}</strong>
                        </div>
                        <div class="ik-mini-list">
                            @forelse ($group['items'] as $reminder)
                                <div class="ik-mini-item">
                                    @if ($url = $this->getReminderUrl($reminder))
                                        <a href="{{ $url }}" class="ik-record-link">{{ $reminder->title }}</a>
                                    @else
                                        <strong>{{ $reminder->title }}</strong>
                                    @endif
                                    <span>
                                        {{ $schedule === 'today' ? $reminder->reminder_at->format('H:i') : $this->formatDateTime($reminder->reminder_at) }}
                                        &middot; {{ $this->formatReminderType($reminder->reminder_type) }}
                                    </span>
                                </div>
                            @empty
                            <div class="ik-mini-empty">{{ __($group['empty']) }}</div>
                            @endforelse
                        </div>
                        @if ($data['reminderCounts'][$schedule] > 0)
                            <div class="ik-reminder-footer">
                                <p>{{ __('Showing :count of :total reminders', ['count' => $group['items']->count(), 'total' => $data['reminderCounts'][$schedule]]) }}</p>
                                <a href="{{ $data['reminderUrls'][$schedule] }}">{{ __($group['action']) }}</a>
                            </div>
                        @endif
                    </section>
                @endforeach
            </div>
            </section>
        @endif

        @if (in_array('recent_activity', $data['visibleSections'], true))
            <div class="ik-panel-grid ik-panel-grid--minimal">
            <section class="ik-panel">
                <div class="ik-panel-header">
                    <div class="ik-smart-heading">
                        <span class="ik-smart-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z" /></svg>
                        </span>
                        <div><h2 id="dashboard-latest-tickets">{{ __('Latest Service Desk') }}</h2><p>{{ __('Most recent requests you can access.') }}</p></div>
                    </div>
                    @if ($data['ticketsUrl'])
                        <a href="{{ $data['ticketsUrl'] }}">{{ __('View all tickets') }}</a>
                    @endif
                </div>
                <div class="ik-list-table ik-dashboard-table" role="region" aria-labelledby="dashboard-latest-tickets" tabindex="0">
                    <table>
                        <thead><tr><th scope="col">{{ __('Request') }}</th><th scope="col">{{ __('Status') }}</th></tr></thead>
                        <tbody>
                            @foreach ($data['latestTickets'] as $ticket)
                                <tr>
                                    <td>
                                        <div class="ik-dashboard-record">
                                            <span class="ik-board-task-no">{{ $ticket->ticket_no }}</span>
                                            @if ($url = $this->getTicketUrl($ticket))
                                                <a href="{{ $url }}" class="ik-record-link">{{ $ticket->subject }}</a>
                                            @else
                                                {{ $ticket->subject }}
                                            @endif
                                        </div>
                                    </td>
                                    <td class="ik-list-state" data-state="{{ $statusTone($ticket->status) }}">{{ $this->formatStatus($ticket->status) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($data['latestTickets']->isEmpty())
                        <p class="ik-list-empty">{{ __('No Service Desk records yet.') }}</p>
                    @endif
                </div>
            </section>

            <section class="ik-panel">
                <div class="ik-panel-header">
                    <div class="ik-smart-heading">
                        <span class="ik-smart-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z" /></svg>
                        </span>
                        <div><h2 id="dashboard-latest-work-logs">{{ __('Latest Work Logs') }}</h2><p>{{ __('Most recent work activity.') }}</p></div>
                    </div>
                    @if ($data['workTasksUrl'])
                        <a href="{{ $data['workTasksUrl'] }}">{{ __('View all work logs') }}</a>
                    @endif
                </div>
                <div class="ik-list-table ik-dashboard-table" role="region" aria-labelledby="dashboard-latest-work-logs" tabindex="0">
                    <table>
                        <thead><tr><th scope="col">{{ __('Work Log') }}</th><th scope="col">{{ __('Progress') }}</th></tr></thead>
                        <tbody>
                            @foreach ($data['latestWorkTasks'] as $task)
                                <tr>
                                    <td>
                                        <div class="ik-dashboard-record">
                                            <span class="ik-board-task-no">{{ $task->task_no }}</span>
                                            @if ($url = $this->getWorkTaskUrl($task))
                                                <a href="{{ $url }}" class="ik-record-link">{{ $task->title }}</a>
                                            @else
                                                {{ $task->title }}
                                            @endif
                                        </div>
                                    </td>
                                    <td class="ik-dashboard-progress">{{ (int) $task->progress_percent }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($data['latestWorkTasks']->isEmpty())
                        <p class="ik-list-empty">{{ __('No work logs yet.') }}</p>
                    @endif
                </div>
            </section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
