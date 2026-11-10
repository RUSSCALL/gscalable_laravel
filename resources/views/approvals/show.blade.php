@extends('admin.admin_layout')

@php
    $person = $timesheet->user;
    $label = \App\Support\TimesheetWeek::label($timesheet->week_start);
    $reviewer = $timesheet->reviewer?->name;
@endphp

@section('title', $person->name . ', ' . $label)

@section('crumb_parent')
    <a href="{{ route('approvals.timesheets.index') }}">All timesheets</a>
@endsection

@section('main_content')
    @component('admin._page_header', ['eyebrow' => 'Review timesheet', 'title' => $person->name])
        @slot('subtitle')
            Week of {{ $label }} &middot; {{ \App\Models\Timesheet::formatHours($timesheet->total_hours) }} hrs
            &middot; works on {{ \App\Support\TimesheetWeek::place($timesheet->timezone) }} time
            @if($timesheet->submitted_at)
                &middot; submitted {{ $timesheet->submitted_at->setTimezone($viewerTimezone)->format('M j, g:i A') }}
            @endif
        @endslot
        @slot('meta')
            <span class="status-badge status-badge--{{ $timesheet->status_tone }}">{{ $timesheet->status_label }}</span>
        @endslot
        <a href="{{ route('approvals.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-2"></i>Back to approvals</a>
    @endcomponent

    @if($timesheet->status === 'approved')
        <div class="alert alert-success">
            Approved{{ $reviewer ? ' by ' . $reviewer : '' }} on {{ $timesheet->reviewed_at->setTimezone($viewerTimezone)->format('M j, Y') }}.
        </div>
    @elseif($timesheet->status === 'returned')
        <div class="alert alert-danger">
            <strong>Returned{{ $reviewer ? ' by ' . $reviewer : '' }}.</strong> {{ $timesheet->review_note }}
            Waiting for {{ $person->name }} to fix it and submit again.
        </div>
    @elseif($timesheet->status === 'draft')
        <div class="alert alert-info">Still a draft. {{ $person->name }} has not submitted this week yet.</div>
    @endif

    @include('timesheets._hours_grid', ['editable' => false, 'today' => null])

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h5>Note from {{ $person->name }}</h5></div>
                <div class="card-body">
                    @if($timesheet->employee_note)
                        <p class="mb-0 text-pre-line">{{ $timesheet->employee_note }}</p>
                    @else
                        <p class="text-muted mb-0">No note.</p>
                    @endif
                </div>
            </div>

            @if($timesheet->status === 'submitted')
                <div class="card">
                    <div class="card-header"><h5>Decision</h5></div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('approvals.timesheets.approve', $timesheet) }}">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="btn btn-gst"><i class="bi bi-check2-circle me-2"></i>Approve</button>
                        </form>

                        <hr class="my-4">

                        <form method="POST" action="{{ route('approvals.timesheets.return', $timesheet) }}">
                            @csrf
                            @method('PUT')
                            <label for="reason" class="form-label">Or return it with a reason</label>
                            <textarea class="form-control @error('reason') is-invalid @enderror" id="reason" name="reason" rows="3" maxlength="1000" required
                                      placeholder="For example: Friday's hours are missing.">{{ old('reason') }}</textarea>
                            @error('reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">{{ $person->name }} sees this reason and gets an email.</div>
                            <button type="submit" class="btn btn-outline-danger mt-3"><i class="bi bi-arrow-counterclockwise me-2"></i>Return</button>
                        </form>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            @if($timesheet->activities->isNotEmpty())
                @include('timesheets._history', ['timezone' => $viewerTimezone])
            @endif
        </div>
    </div>
@endsection
