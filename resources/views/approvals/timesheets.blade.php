@extends('admin.admin_layout')

@section('title', 'All timesheets')

@section('main_content')
    @component('admin._page_header', [
        'eyebrow' => 'Approvals',
        'title' => 'All timesheets',
        'subtitle' => 'Every saved or submitted week, newest first. People who have not started a week are on the dashboard.',
    ])
    @endcomponent

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <form action="{{ route('approvals.timesheets.index') }}" method="GET" class="row g-3">
                <div class="col-md-3">
                    <label for="week" class="form-label">Week containing</label>
                    <input type="date" class="form-control" id="week" name="week" value="{{ $filters['week'] }}">
                </div>
                <div class="col-md-3">
                    <label for="person" class="form-label">Person</label>
                    <select class="form-select" id="person" name="person">
                        <option value="">Everyone</option>
                        @foreach($staff as $member)
                            <option value="{{ $member->id }}" @selected((string) $filters['person'] === (string) $member->id)>{{ $member->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">Any</option>
                        @foreach(\App\Models\Timesheet::STATUSES as $value => [$name])
                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-gst me-2"><i class="bi bi-search me-1"></i> Filter</button>
                    <a href="{{ route('approvals.timesheets.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        @if($timesheets->isEmpty())
            <div class="empty-state">
                <span class="empty-state-icon"><i class="bi bi-card-checklist"></i></span>
                <h3>No timesheets match</h3>
                <p>Try a different week, person or status.</p>
            </div>
        @else
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Person</th>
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
                                <tr>
                                    <td class="cell-title text-nowrap">{{ $timesheet->user->name ?? 'Deleted user' }}</td>
                                    <td class="text-nowrap">{{ \App\Support\TimesheetWeek::label($timesheet->week_start) }}</td>
                                    <td class="text-nowrap">{{ \App\Models\Timesheet::formatHours($timesheet->total_hours) }} hrs</td>
                                    <td><span class="status-badge status-badge--{{ $timesheet->status_tone }}">{{ $timesheet->status_label }}</span></td>
                                    <td class="text-nowrap">{{ $timesheet->submitted_at?->setTimezone($viewerTimezone)->format('M j, g:i A') ?? '—' }}</td>
                                    <td>
                                        @if($timesheet->reviewed_at)
                                            {{ $timesheet->reviewer->name ?? 'Deleted user' }}
                                            <span class="cell-sub">{{ $timesheet->reviewed_at->setTimezone($viewerTimezone)->format('M j, Y') }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('approvals.timesheets.show', $timesheet) }}" class="btn btn-sm btn-outline-secondary">
                                            {{ $timesheet->status === 'submitted' ? 'Review' : 'View' }}
                                        </a>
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
