@extends('admin.admin_layout')

@section('title', 'Approvals')

@php
    $recentlyReminded = fn ($entry) => $entry['reminded_at']?->gt(now()->subMinutes(\App\Actions\SendTimesheetReminder::COOLDOWN_MINUTES));
@endphp

@section('main_content')
    @component('admin._page_header', ['eyebrow' => 'Approvals', 'title' => 'Timesheet approvals', 'subtitle' => now($viewerTimezone)->format('l, F j, Y')])
        <a href="{{ route('approvals.timesheets.index') }}" class="btn btn-outline-secondary"><i class="bi bi-card-checklist me-2"></i>All timesheets</a>
    @endcomponent

    <div class="row g-3 mb-4">
        @foreach([
            ['bi-people', 'Staff on the system', $stats['staff'], 'Employees, admins, approvers and HR'],
            ['bi-send-check', 'Submitted this week', $stats['submitted'] . ' of ' . $stats['expected'], 'Each person\'s current week'],
            ['bi-hourglass-split', 'Waiting for approval', $stats['waiting'], 'Submitted, not reviewed yet'],
            ['bi-exclamation-circle', 'Not submitted', $outstanding->count(), 'This week and last week'],
        ] as [$icon, $label, $value, $note])
            <div class="col-xl-3 col-6">
                <div class="card stats-card h-100 mb-0">
                    <div class="card-body">
                        <span class="icon-box"><i class="bi {{ $icon }}"></i></span>
                        <div>
                            <p class="stat-label">{{ $label }}</p>
                            <p class="stat-value">{{ $value }}</p>
                            <p class="stat-note">{{ $note }}</p>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @include('timesheets._notices', ['notices' => $timesheetNotices, 'heading' => 'Your timesheet'])

    <!-- Not submitted -->
    <div class="card">
        <div class="card-header">
            <h5>Not submitted</h5>
            @if($outstanding->isNotEmpty())
                <form method="POST" action="{{ route('approvals.reminders.all') }}"
                      onsubmit="return confirm('Email a reminder to everyone on this list? Anyone reminded in the last hour is skipped.')">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-gst"><i class="bi bi-envelope me-1"></i> Remind all</button>
                </form>
            @endif
        </div>
        @if($outstanding->isEmpty())
            <div class="card-body">
                <div class="notice notice--success">
                    <span class="notice-icon" aria-hidden="true"><i class="bi bi-check2-all"></i></span>
                    <p class="notice-text">Everyone is up to date. All timesheets for this week and last week are in.</p>
                </div>
            </div>
        @else
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Person</th>
                                <th>Week</th>
                                <th>Status</th>
                                <th>Last reminded</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($outstanding as $entry)
                                @php
                                    $person = $entry['user'];
                                    $zone = $person->timesheetTimezone();
                                    [$statusLabel, $tone] = match (true) {
                                        $entry['timesheet']?->status === 'returned' => ['Returned', 'danger'],
                                        $entry['overdue'] => ['Overdue', 'danger'],
                                        $entry['timesheet'] !== null => ['Draft', 'neutral'],
                                        default => ['Not started', 'neutral'],
                                    };
                                @endphp
                                <tr>
                                    <td class="text-nowrap">
                                        <span class="cell-title">{{ $person->name }}</span>
                                        <span class="cell-sub">{{ $person->role?->role_name }} &middot; {{ \App\Support\TimesheetWeek::place($zone) }}, {{ now($zone)->format('D g:i A') }}</span>
                                    </td>
                                    <td class="text-nowrap">
                                        {{ \App\Support\TimesheetWeek::label($entry['week']) }}
                                        <span class="cell-sub">{{ $entry['overdue'] ? 'Was due' : 'Due' }} {{ $entry['due_at']->format('D, M j, g:i A') }}</span>
                                    </td>
                                    <td><span class="status-badge status-badge--{{ $tone }}">{{ $statusLabel }}</span></td>
                                    <td class="text-nowrap">{{ $entry['reminded_at']?->diffForHumans() ?? 'Not yet' }}</td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('approvals.reminders.store') }}">
                                            @csrf
                                            <input type="hidden" name="user" value="{{ $person->id }}">
                                            <input type="hidden" name="week" value="{{ $entry['week']->toDateString() }}">
                                            <button type="submit" class="btn btn-sm btn-light" @disabled($recentlyReminded($entry))
                                                    @if($recentlyReminded($entry)) title="Reminded within the last hour" @endif>
                                                <i class="bi bi-envelope me-1"></i> Remind
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>

    <!-- Waiting for approval -->
    <form method="POST" action="{{ route('approvals.timesheets.approve-many') }}" data-approve-many
          onsubmit="return confirm('Approve every ticked timesheet?')">
        @csrf
        <div class="card">
            <div class="card-header">
                <h5>Waiting for approval</h5>
                @if($waiting->isNotEmpty())
                    <button type="submit" class="btn btn-sm btn-gst"><i class="bi bi-check2-all me-1"></i> Approve selected</button>
                @endif
            </div>
            @if($waiting->isEmpty())
                <div class="empty-state">
                    <span class="empty-state-icon"><i class="bi bi-inbox"></i></span>
                    <h3>Nothing to review</h3>
                    <p>Submitted timesheets show up here, oldest first.</p>
                </div>
            @else
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th class="col-check">
                                        <input type="checkbox" class="form-check-input" data-select-all aria-label="Select all">
                                    </th>
                                    <th>Person</th>
                                    <th>Week</th>
                                    <th>Hours</th>
                                    <th>Submitted</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($waiting as $timesheet)
                                    <tr>
                                        <td class="col-check">
                                            <input type="checkbox" class="form-check-input" name="timesheets[]" value="{{ $timesheet->id }}"
                                                   aria-label="Select {{ $timesheet->user->name }}, {{ \App\Support\TimesheetWeek::label($timesheet->week_start) }}">
                                        </td>
                                        <td class="cell-title text-nowrap">{{ $timesheet->user->name }}</td>
                                        <td class="text-nowrap">{{ \App\Support\TimesheetWeek::label($timesheet->week_start) }}</td>
                                        <td class="text-nowrap">{{ \App\Models\Timesheet::formatHours($timesheet->total_hours) }} hrs</td>
                                        <td class="text-nowrap">{{ $timesheet->submitted_at->setTimezone($viewerTimezone)->format('M j, g:i A') }}</td>
                                        <td class="text-end">
                                            <a href="{{ route('approvals.timesheets.show', $timesheet) }}" class="btn btn-sm btn-outline-secondary">Review</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </form>
@endsection

@section('scripts')
<script>
(function () {
    var form = document.querySelector('[data-approve-many]');
    var all = form.querySelector('[data-select-all]');
    if (!all) return;
    var boxes = form.querySelectorAll('input[name="timesheets[]"]');
    all.addEventListener('change', function () {
        boxes.forEach(function (box) { box.checked = all.checked; });
    });
})();
</script>
@endsection
