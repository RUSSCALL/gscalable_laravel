@extends('admin.admin_layout')

@section('title', 'My timesheets')

@php
    $place = \App\Support\TimesheetWeek::place($timezone);
    $hoursLabel = fn ($hours) => \App\Models\Timesheet::formatHours($hours) . ' hrs';
@endphp

@section('main_content')
    @component('admin._page_header', ['eyebrow' => 'Timesheets', 'title' => 'My timesheets'])
        @slot('subtitle')
            Weeks run Monday to Sunday on {{ $place }} time. <a href="{{ route('admin.profile') }}">Change time zone</a>
        @endslot
        <a href="{{ route('timesheets.current') }}" class="btn btn-gst"><i class="bi bi-pencil-square me-2"></i>This week's timesheet</a>
    @endcomponent

    <div class="row g-3 mb-4">
        @foreach([
            ['bi-calendar-week', 'This week', $hoursLabel($currentTimesheet->total_hours ?? 0), $currentTimesheet ? $currentTimesheet->status_label : 'Not started'],
            ['bi-alarm', 'Due', $dueAt->format('D g:i A'), $dueAt->format('M j') . ' · ' . $place . ' time'],
            ['bi-hourglass-split', 'Waiting for approval', $awaitingCount, \Illuminate\Support\Str::plural('timesheet', $awaitingCount) . ' submitted'],
        ] as [$icon, $label, $value, $note])
            <div class="col-md-4">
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

    @include('timesheets._notices', ['notices' => $notices, 'heading' => 'Notifications', 'showEmpty' => true])

    <div class="card">
        <div class="card-header"><h5>Past timesheets</h5></div>
        @if($timesheets->isEmpty())
            <div class="empty-state">
                <span class="empty-state-icon"><i class="bi bi-clock-history"></i></span>
                <h3>No timesheets yet</h3>
                <p>Fill in this week's hours and submit them by {{ $dueAt->format('l') }}.</p>
                <a href="{{ route('timesheets.current') }}" class="btn btn-gst">Start this week</a>
            </div>
        @else
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Week</th>
                                <th>Hours</th>
                                <th>Status</th>
                                <th>Submitted</th>
                                <th>Reviewed</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($timesheets as $timesheet)
                                @php $weekUrl = route('timesheets.week', $timesheet->week_start->toDateString()); @endphp
                                <tr>
                                    <td class="text-nowrap"><a href="{{ $weekUrl }}" class="cell-title">{{ \App\Support\TimesheetWeek::label($timesheet->week_start) }}</a></td>
                                    <td class="text-nowrap">{{ $hoursLabel($timesheet->total_hours) }}</td>
                                    <td><span class="status-badge status-badge--{{ $timesheet->status_tone }}">{{ $timesheet->status_label }}</span></td>
                                    <td>{{ $timesheet->submitted_at?->setTimezone($timezone)->format('M j, g:i A') ?? '—' }}</td>
                                    <td>
                                        @if($timesheet->reviewed_at)
                                            {{ $timesheet->reviewer->name ?? 'Deleted user' }}
                                            <span class="cell-sub">{{ $timesheet->reviewed_at->setTimezone($timezone)->format('M j, Y') }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ $weekUrl }}" class="btn btn-sm btn-outline-secondary">{{ $timesheet->isEditable() ? 'Edit' : 'View' }}</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @if($timesheets->hasPages())
                <div class="card-footer">{{ $timesheets->links() }}</div>
            @endif
        @endif
    </div>
@endsection
