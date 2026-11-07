@extends('admin.admin_layout')

@php
    $label = \App\Support\TimesheetWeek::label($weekStart);
    $place = \App\Support\TimesheetWeek::place($timezone);
    $week = $weekStart->toDateString();
    $editable = $timesheet->isEditable();
    $reviewer = $timesheet->reviewer?->name;
@endphp

@section('title', 'Week of ' . $label)

@section('crumb_parent')
    <a href="{{ route('timesheets.index') }}">My timesheets</a>
@endsection

@section('main_content')
    @component('admin._page_header', [
        'eyebrow' => $isCurrentWeek ? 'This week' : 'Timesheet',
        'title' => $label,
        'subtitle' => 'Due ' . $dueAt->format('l, M j \a\t g:i A') . ' ' . $place . ' time',
    ])
        @slot('meta')
            <span class="status-badge status-badge--{{ $timesheet->exists ? $timesheet->status_tone : 'neutral' }}">{{ $timesheet->exists ? $timesheet->status_label : 'Not started' }}</span>
        @endslot
        <a href="{{ route('timesheets.week', $previousWeek) }}" class="btn btn-outline-secondary" aria-label="Previous week" title="Previous week"><i class="bi bi-chevron-left"></i></a>
        @if($nextWeek)
            <a href="{{ route('timesheets.week', $nextWeek) }}" class="btn btn-outline-secondary" aria-label="Next week" title="Next week"><i class="bi bi-chevron-right"></i></a>
        @endif
        @unless($isCurrentWeek)
            <a href="{{ route('timesheets.current') }}" class="btn btn-outline-secondary">This week</a>
        @endunless
    @endcomponent

    @if($timesheet->status === 'returned')
        <div class="alert alert-danger">
            <strong>Returned{{ $reviewer ? ' by ' . $reviewer : '' }}.</strong>
            {{ $timesheet->review_note }} Make your changes and submit it again.
        </div>
    @elseif($timesheet->status === 'submitted')
        <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span>Submitted {{ $timesheet->submitted_at->setTimezone($timezone)->format('M j \a\t g:i A') }} and waiting for approval. Withdraw it if you need to make changes.</span>
            <form method="POST" action="{{ route('timesheets.withdraw', $week) }}"
                  onsubmit="return confirm('Withdraw this timesheet? You will need to submit it again.')">
                @csrf
                <button type="submit" class="btn btn-sm btn-light"><i class="bi bi-arrow-counterclockwise me-1"></i> Withdraw</button>
            </form>
        </div>
    @elseif($timesheet->status === 'approved')
        <div class="alert alert-success">
            Approved{{ $reviewer ? ' by ' . $reviewer : '' }}{{ $timesheet->reviewed_at ? ' on ' . $timesheet->reviewed_at->setTimezone($timezone)->format('M j, Y') : '' }}. Approved timesheets are locked.
        </div>
    @endif

    <form method="POST" action="{{ route('timesheets.update', $week) }}" data-timesheet-form>
        @csrf
        @method('PUT')

        <div class="card">
            <div class="card-header">
                <h5>Hours worked</h5>
                <span class="text-muted small">Quarter-hour steps, up to 24 a day</span>
            </div>
            <div class="card-body">
                <div class="timesheet-grid">
                    @foreach($days as $offset => $day)
                        @php
                            $date = $day->toDateString();
                            $value = old("hours.$offset", isset($hours[$date]) ? \App\Models\Timesheet::formatHours($hours[$date]) : '');
                        @endphp
                        <div @class(['timesheet-day', 'is-weekend' => $day->isWeekend(), 'is-today' => $date === $today])>
                            <label for="hours-{{ $offset }}" class="timesheet-day-label">
                                <span class="timesheet-day-name">{{ $day->format('D') }}</span>
                                <span class="timesheet-day-date">{{ $day->format('M j') }}</span>
                            </label>
                            <input type="number" @class(['form-control', 'is-invalid' => $errors->has("hours.$offset")]) id="hours-{{ $offset }}"
                                   name="hours[{{ $offset }}]" value="{{ $value }}" min="0" max="24" step="0.25" inputmode="decimal" placeholder="0"
                                   @disabled(! $editable)>
                        </div>
                    @endforeach
                </div>
                <p class="timesheet-total">Week total <strong data-timesheet-total>{{ \App\Models\Timesheet::formatHours(array_sum($hours)) }}</strong> hrs</p>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-body">
                        <label for="employee_note" class="form-label">Note <span class="text-muted fw-normal">(optional)</span></label>
                        <textarea class="form-control @error('employee_note') is-invalid @enderror" id="employee_note" name="employee_note"
                                  rows="3" maxlength="1000" @disabled(! $editable)>{{ old('employee_note', $timesheet->employee_note) }}</textarea>
                        <div class="form-text">For example time off or a public holiday. Needed if you submit a week with no hours.</div>

                        @if($editable)
                            <div class="form-check mt-4">
                                <input class="form-check-input @error('certify') is-invalid @enderror" type="checkbox" id="certify" name="certify" value="1" data-certify>
                                <label class="form-check-label" for="certify">I certify these hours are accurate and complete.</label>
                            </div>
                            <div class="d-flex flex-wrap gap-2 mt-3">
                                {{-- First in the form, so pressing Enter in an hours box saves rather than submits. --}}
                                <button type="submit" name="action" value="save" class="btn btn-outline-secondary" data-save>Save draft</button>
                                <button type="submit" name="action" value="submit" class="btn btn-gst" data-submit><i class="bi bi-send me-2"></i>Submit timesheet</button>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            @if($timesheet->activities->isNotEmpty())
                <div class="col-lg-5">
                    <div class="card">
                        <div class="card-header"><h5>History</h5></div>
                        <ul class="list-group list-group-flush">
                            @foreach($timesheet->activities as $activity)
                                <li class="list-group-item d-flex justify-content-between gap-3">
                                    <span>
                                        <strong>{{ $activity->user->name ?? 'System' }}</strong> {{ $activity->action_label }}
                                        @if($activity->note)<span class="text-muted">&middot; {{ $activity->note }}</span>@endif
                                    </span>
                                    <small class="text-muted text-nowrap">{{ $activity->created_at->setTimezone($timezone)->format('M j, g:i A') }}</small>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif
        </div>
    </form>
@endsection

@section('scripts')
<script>
(function () {
    var form = document.querySelector('[data-timesheet-form]');
    var total = form.querySelector('[data-timesheet-total]');
    var inputs = form.querySelectorAll('input[name^="hours"]');

    function updateTotal() {
        var sum = 0;
        inputs.forEach(function (input) {
            var value = parseFloat(input.value);
            if (value > 0) sum += value;
        });
        total.textContent = String(Math.round(sum * 100) / 100);
    }
    inputs.forEach(function (input) { input.addEventListener('input', updateTotal); });
    // Old input after a failed save can differ from the stored total.
    updateTotal();

    // Certifying is only required to submit, not to save a draft.
    var certify = form.querySelector('[data-certify]');
    if (certify) {
        form.querySelector('[data-submit]').addEventListener('click', function () { certify.required = true; });
        form.querySelector('[data-save]').addEventListener('click', function () { certify.required = false; });
    }
})();
</script>
@endsection
