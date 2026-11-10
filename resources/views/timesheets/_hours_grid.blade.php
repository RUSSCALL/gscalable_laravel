{{-- Pass $days (Monday to Sunday), $hours (date => hours), $editable and $today (Y-m-d, or null to mark no day). --}}
<div class="card">
    <div class="card-header">
        <h5>Hours worked</h5>
        @if($editable)
            <span class="text-muted small">Quarter-hour steps, up to 24 a day</span>
        @endif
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
