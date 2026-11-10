{{-- Pass $timesheet (activities loaded) and $timezone, the viewer's zone for the times. --}}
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
